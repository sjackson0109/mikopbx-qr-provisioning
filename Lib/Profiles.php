<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

use Modules\ModuleQRProvisioning\Lib\Profiles\{Custom, GenericSip, Groundwire, Linphone, Profile, Vital};

final class Profiles
{
    private const TYPES = [
        'custom' => Custom::class, 'vital' => Vital::class, 'groundwire' => Groundwire::class,
        'linphone' => Linphone::class, 'generic' => GenericSip::class,
    ];

    public static function get(mixed $name): Profile
    {
        if (!is_string($name) || !isset(self::TYPES[$name])) {
            throw new ProvisioningError('profile');
        }
        return new (self::TYPES[$name])();
    }

    public static function all(): array
    {
        $profiles = [];
        foreach (self::TYPES as $name => $class) {
            $profiles[] = ['id' => $name] + (new $class())->capabilities();
        }
        return $profiles;
    }
}
