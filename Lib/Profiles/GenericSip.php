<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\Profiles;

use Modules\ModuleQRProvisioning\Lib\Options;

final class GenericSip implements Profile
{
    public function capabilities(): array
    {
        return ['label' => 'generic', 'modes' => ['direct'], 'credential' => false];
    }

    public function serialize(array $account, array $options, ?string $password): string
    {
        $secure = $options['transport'] === 'tls';
        return ($secure ? 'sips:' : 'sip:') . rawurlencode($account['username']) . '@'
            . Options::hostLiteral($options['domain']) . ':' . $options['port']
            . ($secure ? '' : ';transport=' . $options['transport']);
    }
}
