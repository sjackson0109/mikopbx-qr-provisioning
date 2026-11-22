<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\Profiles;

use Modules\ModuleQRProvisioning\Lib\Options;

final class Groundwire implements Profile
{
    public function capabilities(): array
    {
        return ['label' => 'groundwire', 'modes' => ['manual'], 'credential' => true,
            'caller_id' => true, 'caller_id_default' => 'p_asserted_identity'];
    }

    public function serialize(array $account, array $options, ?string $password): string
    {
        return json_encode([
            'title' => $options['display_name'],
            'username' => $account['username'],
            'auth_username' => $options['auth_username'],
            'password' => $password,
            'domain' => Options::hostLiteral($options['domain']) . ':' . $options['port'],
            'transport' => $options['transport'] === 'tls' ? 'tls (sip)' : $options['transport'],
            'caller_id_method' => $options['caller_id_method'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
