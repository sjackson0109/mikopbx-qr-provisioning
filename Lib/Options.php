<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

final class Options
{
    public const TRANSPORTS = ['udp', 'tcp', 'tls'];
    public const CALLER_METHODS = ['from_username', 'p_preferred_identity', 'p_asserted_identity', 'remote_party_id'];
    public const DEFAULT_TOKEN_MINUTES = 1440;
    public const MAX_TOKEN_MINUTES = 1440;

    public static function serverDefaults(array $input): array
    {
        $defaults = [
            'voicemail_number' => self::voicemail($input),
            'expires_in' => self::integer($input, 'expires_in', self::DEFAULT_TOKEN_MINUTES, 1, self::MAX_TOKEN_MINUTES),
        ];
        $server = self::text($input, 'server', '');
        if ($server !== '') {
            $defaults['server'] = self::host($server);
        }
        $transport = self::transport($input, '');
        if ($transport !== '') {
            $defaults['transport'] = $transport;
        }
        if (isset($input['port'])) {
            $defaults['port'] = self::integer($input, 'port', 0, 1, 65535);
        }
        return $defaults;
    }

    public static function parse(array $input, array $account, array $profile): array
    {
        $mode = $input['mode'] ?? $profile['modes'][0];
        if (!in_array($mode, $profile['modes'], true)) {
            throw new ProvisioningError('mode');
        }

        $transport = self::transport($input, $account['transport']);

        $server = self::host(self::text($input, 'server', $account['server']));
        $port = self::integer($input, 'port', $account['ports'][$transport], 1, 65535);
        $display = self::text($input, 'display_name', $account['display_name']);
        if ($display === '' || strlen($display) > 160 || !preg_match('/^[^\p{C}]+$/uD', $display)) {
            throw new ProvisioningError('display_name');
        }

        $auth = self::text($input, 'auth_username', $account['auth_username']);
        if (!preg_match('/^[a-zA-Z0-9_.@+!-]{1,96}$/D', $auth)) {
            throw new ProvisioningError('auth_username');
        }

        $method = self::text($input, 'caller_id_method', $profile['caller_id_default'] ?? 'from_username');
        if (!in_array($method, self::CALLER_METHODS, true)) {
            throw new ProvisioningError('caller_id_method');
        }

        return [
            'mode' => $mode,
            'domain' => $server,
            'port' => $port,
            'transport' => $transport,
            'display_name' => $display,
            'auth_username' => $auth,
            'caller_id_method' => $method,
            'voicemail_number' => self::voicemail($input),
            'expires_in' => $mode === 'token'
                ? self::integer($input, 'expires_in', self::DEFAULT_TOKEN_MINUTES, 1, self::MAX_TOKEN_MINUTES)
                : self::integer($input, 'expires_in', 10, 1, 60),
        ];
    }

    private static function voicemail(array $input): string
    {
        $voicemail = self::text($input, 'voicemail_number', '');
        if (!preg_match('/^[*#0-9+]{0,32}$/D', $voicemail)) {
            throw new ProvisioningError('voicemail_number');
        }
        return $voicemail;
    }

    private static function transport(array $input, string $default): string
    {
        $transport = self::text($input, 'transport', $default);
        if (!in_array($transport, self::TRANSPORTS, true) && !($transport === '' && $default === '')) {
            throw new ProvisioningError('transport');
        }
        return $transport;
    }

    public static function host(string $host): string
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return strtolower($host);
        }
        if (strlen($host) > 253 || preg_match('/^[0-9.]+$/D', $host) || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/iD', $host)) {
            throw new ProvisioningError('server');
        }

        return strtolower($host);
    }

    public static function hostLiteral(string $host): string
    {
        return str_contains($host, ':') ? '[' . $host . ']' : $host;
    }

    public static function tokenString(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9a-f]{64}$/D', $value) ? $value : null;
    }

    private static function text(array $input, string $field, string $default): string
    {
        if (!array_key_exists($field, $input)) {
            return $default;
        }
        if (!is_string($input[$field])) {
            throw new ProvisioningError($field);
        }

        return trim($input[$field]);
    }

    private static function integer(array $input, string $field, int $default, int $min, int $max): int
    {
        $value = $input[$field] ?? $default;
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new ProvisioningError($field);
        }

        return $value;
    }
}
