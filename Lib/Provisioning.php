<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

use MikoPBX\Common\Models\PbxSettings;
use MikoPBX\Core\System\SystemMessages;
use Modules\ModuleQRProvisioning\Lib\Profiles\Profile;

final class Provisioning
{
    public const API = '/pbxcore/api/v3/module-qr-provisioning';
    public const LINPHONE_PATH = '/qr-provisioning/linphone/';

    public function __construct(private readonly TicketStore $store, private readonly Accounts $accounts)
    {
    }

    public function create(array $input, string $owner, string $origin, string $host): array
    {
        $employee = self::employeeId($input['employee'] ?? null);
        $profileName = $input['profile'] ?? null;
        $profile = Profiles::get($profileName);
        $capabilities = $profile->capabilities();
        $account = $this->accounts->one($employee, $host);
        $employeeTab = ($input['employee_tab'] ?? false) === true
            && ($input['mode'] ?? $capabilities['modes'][0]) === 'token';
        $options = Options::parse($employeeTab
            ? $this->store->serverDefaults() + array_intersect_key($input, ['caller_id_method' => true]) + ['mode' => 'token']
            : $input, $account, $capabilities);
        $mode = $options['mode'];
        $authorized = ($input['allow_sensitive'] ?? false) === true;
        $copy = ($input['copy'] ?? false) === true;
        if (($mode === 'direct' && $capabilities['credential'] || $copy && $mode === 'manual' && $capabilities['credential']) && !$authorized) {
            throw new ProvisioningError('consent', 403);
        }

        $now = time();
        $id = bin2hex(random_bytes(16));
        $token = $mode === 'token' ? bin2hex(random_bytes(32)) : null;
        if ($employeeTab) {
            $token = self::employeeTabToken($id);
            $options['employee_tab'] = true;
        }
        $binding = $account['binding'];
        if ($mode === 'token') {
            $credentialAccount = $this->accounts->one($employee, $host, true);
            if (!hash_equals($binding, $credentialAccount['binding'])) {
                throw new ProvisioningError('account', 404);
            }
            $binding = self::credentialBinding($credentialAccount);
            unset($credentialAccount);
        }
        $ticket = [
            'id' => $id, 'owner' => $owner, 'employee' => $employee,
            'binding' => $binding, 'profile' => $profileName, 'mode' => $mode,
            'digest' => $token === null ? null : hash('sha256', $token),
            'options' => json_encode($options, JSON_THROW_ON_ERROR),
            'created' => $now, 'expires' => $now + 60 * $options['expires_in'],
        ];
        if (!$employeeTab) {
            return $this->issue($ticket, $profile, $options, $token, $origin, $host, $copy);
        }

        $refresh = ($input['refresh'] ?? false) === true;
        return $this->store->withEmployeeTabTicket($ticket, function (?array $previous) use (
            $ticket, $profile, $options, $token, $origin, $host, $copy, $refresh, $now
        ): array {
            if ($previous !== null && !$refresh && $previous['owner'] === $ticket['owner']
                && $previous['profile'] === $ticket['profile'] && $previous['mode'] === 'token'
                && hash_equals($previous['binding'], $ticket['binding'])) {
                $previousToken = self::employeeTabToken($previous['id']);
                $savedOptions = json_decode($previous['options'], true, flags: JSON_THROW_ON_ERROR);
                if ($savedOptions === $options && hash_equals($previous['digest'], hash('sha256', $previousToken))) {
                    return self::metadata($previous, $now)
                        + $this->image($previous, $profile, $savedOptions, $previousToken, $origin, $host, $copy);
                }
            }
            return $this->issue($ticket, $profile, $options, $token, $origin, $host, $copy);
        });
    }

    private function issue(array $ticket, Profile $profile, array $options, #[\SensitiveParameter] ?string $token,
        string $origin, string $host, bool $copy): array
    {
        $result = $this->image($ticket, $profile, $options, $token, $origin, $host, $copy);
        // A manual guide has no ticket lifetime. Its values are released only in this response.
        if ($ticket['mode'] === 'manual') {
            self::audit('manual', $ticket['id'], $ticket['employee'], $ticket['profile']);
            return $result;
        }

        $this->store->create($ticket);
        self::audit('create', $ticket['id'], $ticket['employee'], $ticket['profile']);
        return self::metadata($ticket + ['redeemed' => null, 'revoked' => null], $ticket['created']) + $result;
    }

    private static function employeeTabToken(string $id): string
    {
        return hash_hmac('sha256', 'ModuleQRProvisioning:employee-tab:' . $id, self::key());
    }

    private static function credentialBinding(#[\SensitiveParameter] array $account): string
    {
        return hash_hmac('sha256', 'ModuleQRProvisioning:sip-binding:' . $account['binding'] . "\0" . $account['password'], self::key());
    }

    private static function key(): string
    {
        $key = PbxSettings::getValueByKey(PbxSettings::WWW_ENCRYPTION_KEY);
        if ($key === '' || $key === PbxSettings::UNKNOWN_KEY_VALUE) {
            throw new ProvisioningError('internal', 500);
        }
        return $key;
    }

    public function png(string $id, string $owner, array $input, string $origin, string $host): string
    {
        $ticket = $this->store->owned($id, $owner);
        $profile = Profiles::get($ticket['profile']);
        if (TicketStore::state($ticket, time()) !== 'active') {
            throw new ProvisioningError('request', 404);
        }

        $token = Options::tokenString($input['token'] ?? null);
        if ($ticket['mode'] === 'token' && ($token === null || !hash_equals($ticket['digest'], hash('sha256', $token)))) {
            throw new ProvisioningError('request', 404);
        }
        if ($ticket['mode'] === 'direct' && $profile->capabilities()['credential'] && ($input['allow_sensitive'] ?? false) !== true) {
            throw new ProvisioningError('consent', 403);
        }

        $options = json_decode($ticket['options'], true, flags: JSON_THROW_ON_ERROR);
        $this->boundAccount($ticket, $host, false);
        $result = $this->image($ticket, $profile, $options, $token, $origin, $host, false);
        self::audit('image', $id, $ticket['employee'], $ticket['profile']);
        return base64_decode($result['qr_png'], true);
    }

    public function email(string $id, string $owner, mixed $recipient, string $origin, string $host): void
    {
        $ticket = $this->store->owned($id, $owner);
        $options = json_decode($ticket['options'], true, flags: JSON_THROW_ON_ERROR);
        if ($ticket['mode'] !== 'token' || ($options['employee_tab'] ?? false) !== true
            || TicketStore::state($ticket, time()) !== 'active') {
            throw new ProvisioningError('request', 404);
        }
        $account = $this->boundAccount($ticket, $host, false);
        $contact = $this->accounts->contact($ticket['employee']);
        if ($contact['email'] === '' || $recipient !== $contact['email']) {
            throw new ProvisioningError('mail_recipient', 409);
        }
        $png = $this->png($id, $owner, ['token' => self::employeeTabToken($id)], $origin, $host);
        EnrollmentMail::send($contact, $account['extension'], (int) $ticket['expires'], $png);
        self::audit('email', $id, $ticket['employee'], $ticket['profile']);
    }

    public function status(string $id, string $owner): array
    {
        return self::metadata($this->store->owned($id, $owner), time());
    }

    public function active(string $employee, string $owner): array
    {
        $now = time();
        return array_map(static fn (array $ticket): array => self::metadata($ticket, $now),
            $this->store->recent(self::employeeId($employee), $owner, $now));
    }

    public function revoke(string $id, string $owner): array
    {
        $ticket = $this->store->owned($id, $owner);
        if ($ticket['mode'] !== 'token') {
            throw new ProvisioningError('mode', 409);
        }
        $now = time();
        if (!$this->store->revoke($id, $owner, $now)) {
            return $this->status($id, $owner);
        }
        $ticket['revoked'] = $now;
        self::audit('revoke', $id, $ticket['employee'], $ticket['profile']);
        return self::metadata($ticket, $now);
    }

    public function redeem(#[\SensitiveParameter] mixed $value, string $profileName, string $address, string $host): string
    {
        if (!$this->store->allow($address, time())) {
            throw new ProvisioningError('rate', 429);
        }

        $token = Options::tokenString($value);
        if ($token === null) {
            throw new ProvisioningError('enrollment', 404);
        }
        $used = null;
        $body = $this->store->redeem($token, $profileName, null, function (array $ticket) use ($host, &$used): string {
            $used = $ticket;
            $account = $this->boundAccount($ticket, $host, true, true);
            if (!$this->store->allowAccepted(time())) {
                throw new ProvisioningError('rate', 429);
            }
            return Profiles::get($ticket['profile'])->serialize(
                $account,
                json_decode($ticket['options'], true, flags: JSON_THROW_ON_ERROR),
                $account['password'],
            );
        });
        self::audit('redeem', $used['id'], $used['employee'], $profileName);
        return $body;
    }

    private function image(array $ticket, Profile $profile, array $options, #[\SensitiveParameter] ?string $token,
        string $origin, string $host, bool $copy): array
    {
        if ($token !== null) {
            $payload = $origin . ($ticket['profile'] === 'linphone'
                ? self::LINPHONE_PATH . $token
                : self::API . '/enrollments#' . $token);
        } else {
            $withPassword = $profile->capabilities()['credential'] && ($ticket['mode'] === 'direct' || ($ticket['mode'] === 'manual' && $copy));
            $account = $this->boundAccount($ticket, $host, $withPassword);
            $payload = $profile->serialize($account, $options, $account['password'] ?? null);
        }

        if ($ticket['mode'] === 'manual') {
            $fields = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
            unset($fields['password']);
            return ['manual' => $fields] + ($copy ? ['copy_data' => $payload] : []);
        }

        return ['qr_png' => base64_encode(QrPng::render($payload))] + ($copy ? ['copy_data' => $payload] : []);
    }

    private function boundAccount(array $ticket, string $host, bool $withPassword, bool $enrollment = false): array
    {
        try {
            $tokenMode = $ticket['mode'] === 'token';
            $account = $this->accounts->one($ticket['employee'], $host, $withPassword || $tokenMode);
            $binding = $tokenMode ? self::credentialBinding($account) : $account['binding'];
            if (!hash_equals($ticket['binding'], $binding)) {
                throw new ProvisioningError('account', 404);
            }
            if (!$withPassword) {
                unset($account['password']);
            }
            return $account;
        } catch (ProvisioningError $error) {
            if ($enrollment) {
                throw new ProvisioningError('enrollment', 404);
            }
            throw $error;
        }
    }

    private static function metadata(array $ticket, int $now): array
    {
        return [
            'id' => $ticket['id'], 'employee' => $ticket['employee'], 'profile' => $ticket['profile'],
            'mode' => $ticket['mode'], 'state' => TicketStore::state($ticket, $now),
            'created_at' => (int) $ticket['created'], 'expires_at' => (int) $ticket['expires'],
        ];
    }

    public static function employeeId(mixed $value): string
    {
        $id = is_string($value) || is_int($value) ? (string) $value : '';
        if (!preg_match('/^[1-9][0-9]{0,18}$/D', $id)) {
            throw new ProvisioningError('account');
        }
        return $id;
    }

    private static function audit(string $event, string $id, string $employee, string $profile): void
    {
        $message = "$event request=$id employee=$employee profile=$profile";
        try {
            SystemMessages::sysLogMsg('ModuleQRProvisioning', $message, LOG_INFO);
        } catch (\Throwable) {
            error_log('ModuleQRProvisioning: ' . $message);
        }
    }
}
