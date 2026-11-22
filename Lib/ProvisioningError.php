<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

final class ProvisioningError extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 400)
    {
        parent::__construct($reason);
    }
}
