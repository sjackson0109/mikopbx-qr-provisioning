<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\Profiles;

interface Profile
{
    public function capabilities(): array;

    public function serialize(array $account, array $options, ?string $password): string;
}
