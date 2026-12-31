<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

use MikoPBX\Common\Models\{Extensions, PbxSettings, Sip, Users};
use Phalcon\Di\Di;

final class Accounts
{
    public function contact(string $id): array
    {
        $user = Di::getDefault()->getShared('modelsManager')->createBuilder()
            ->from(['u' => Users::class])
            ->columns('u.email, u.language')
            ->where('u.id = :id:', ['id' => $id])
            ->getQuery()->execute()->getFirst();
        return [
            'email' => self::validEmail($user->email ?? ''),
            'language' => (string) ($user->language ?? ''),
        ];
    }

    public function list(string $fallbackHost): array
    {
        $connection = $this->connectionDefaults($fallbackHost);
        $result = [];
        foreach ($this->query(null, false) as $row) {
            $result[$row->employee_id] ??= $this->map($row, $connection);
        }
        return array_values($result);
    }

    public function one(string $id, string $fallbackHost, bool $withPassword = false): array
    {
        $row = $this->query($id, $withPassword)->getFirst();
        if (!$row) {
            throw new ProvisioningError('account', 404);
        }
        $account = $this->map($row, $this->connectionDefaults($fallbackHost));
        if ($account['status'] !== 'enabled') {
            throw new ProvisioningError('disabled_account', 409);
        }

        if ($withPassword) {
            $password = preg_split('/\r\n|\n|\r/', (string) $row->secret, 2)[0];
            if ($password === '' || !preg_match('/^[^\p{C}]+$/uD', $password)) {
                throw new ProvisioningError('credential', 409);
            }
            $account['password'] = $password;
        }
        return $account;
    }

    private static function validEmail(mixed $value): string
    {
        $email = trim((string) $value);
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    private function query(?string $id, bool $withPassword): iterable
    {
        $columns = 'u.id as employee_id, u.username as display_name, u.email, e.number, e.id as extension_id, '
            . 's.id as peer_id, s.uniqid, s.disabled, s.transport';
        if ($withPassword) {
            $columns .= ', s.secret';
        }

        $builder = Di::getDefault()->getShared('modelsManager')->createBuilder()
            ->columns($columns)
            ->from(['u' => Users::class])
            ->join(Extensions::class, 'e.userid = u.id AND e.is_general_user_number = :primary: AND e.type = :sip:', 'e')
            ->join(Sip::class, 's.extension = e.number AND s.type = :peer:', 's')
            ->where('e.number <> :empty:', ['primary' => '1', 'sip' => Extensions::TYPE_SIP, 'peer' => 'peer', 'empty' => ''])
            ->orderBy('u.username, u.id, e.id, s.disabled, s.id');

        if ($id !== null) {
            $builder->andWhere('u.id = :employee:', ['employee' => $id]);
        }
        return $builder->getQuery()->execute();
    }

    private function map(object $row, array $connection): array
    {
        $transport = in_array($row->transport, Options::TRANSPORTS, true) ? $row->transport : 'udp';
        $extension = (string) $row->number;
        return [
            'id' => (string) $row->employee_id,
            'extension' => $extension,
            'username' => $extension,
            'auth_username' => $extension . $connection['auth_suffix'],
            'display_name' => (string) $row->display_name ?: $extension,
            'email' => self::validEmail($row->email),
            'server' => $connection['server'],
            'port' => $connection['ports'][$transport],
            'ports' => $connection['ports'],
            'transport' => $transport,
            'status' => (string) $row->disabled === '1' ? 'disabled' : 'enabled',
            'binding' => json_encode([(int) $row->extension_id, (int) $row->peer_id, (string) $row->uniqid, $extension], JSON_THROW_ON_ERROR),
        ];
    }

    public function connectionDefaults(string $fallbackHost): array
    {
        $externalHost = $this->optionalSetting(PbxSettings::EXTERNAL_SIP_HOST_NAME);
        $externalIp = $this->optionalSetting(PbxSettings::EXTERNAL_SIP_IP_ADDR);
        $server = $externalHost ?: ($externalIp ?: $fallbackHost);

        $sip = (int) PbxSettings::getValueByKey(PbxSettings::SIP_PORT);
        $tls = (int) PbxSettings::getValueByKey(PbxSettings::TLS_PORT);
        if ($externalHost !== '' || $externalIp !== '') {
            $sip = (int) PbxSettings::getValueByKey(PbxSettings::EXTERNAL_SIP_PORT) ?: $sip;
            $tls = (int) PbxSettings::getValueByKey(PbxSettings::EXTERNAL_TLS_PORT) ?: $tls;
        }
        return [
            'server' => $server,
            'ports' => ['udp' => $sip ?: 5060, 'tcp' => $sip ?: 5060, 'tls' => $tls ?: 5061],
            'auth_suffix' => $this->optionalSetting(PbxSettings::SIP_AUTH_PREFIX),
        ];
    }

    private function optionalSetting(string $key): string
    {
        $value = trim(PbxSettings::getValueByKey($key));
        return $value === PbxSettings::UNKNOWN_KEY_VALUE ? '' : $value;
    }
}
