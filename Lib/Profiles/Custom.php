<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\Profiles;

final class Custom implements Profile
{
    public function capabilities(): array
    {
        return [
            'label' => 'custom', 'modes' => ['token', 'direct'], 'credential' => true,
            'caller_id' => true, 'caller_id_default' => 'p_preferred_identity', 'voicemail' => true,
        ];
    }

    public function serialize(array $account, array $options, ?string $password): string
    {
        return json_encode([
            'schema_version' => '1.0',
            'account' => [
                'display_name' => $options['display_name'],
                'extension' => $account['extension'],
                'username' => $account['username'],
                'auth_username' => $options['auth_username'],
                'password' => $password,
                'domain' => $options['domain'],
                'port' => $options['port'],
                'transport' => $options['transport'],
                'outbound_proxy' => null,
            ],
            'sip_identity' => [
                'caller_id_method' => $options['caller_id_method'],
                'caller_id_number' => $account['extension'],
                'display_name' => $options['display_name'],
            ],
            'services' => ['voicemail_number' => $options['voicemail_number']],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
