<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\Profiles;

use Modules\ModuleQRProvisioning\Lib\Options;

final class Vital implements Profile
{
    public function capabilities(): array
    {
        return ['label' => 'vital', 'modes' => ['direct'], 'credential' => true, 'voicemail' => true];
    }

    public function serialize(array $account, array $options, ?string $password): string
    {
        return 'scloc: ' . json_encode(['sipaccounts' => [[
            'sipusername' => $account['username'],
            'sippassword' => $password,
            'subdomain' => Options::hostLiteral($options['domain']) . ':' . $options['port'],
            'authusername' => $options['auth_username'],
            'transport' => strtoupper($options['transport']),
            'displayname' => $options['display_name'],
            'voicemail' => $options['voicemail_number'],
        ]]], JSON_THROW_ON_ERROR);
    }
}
