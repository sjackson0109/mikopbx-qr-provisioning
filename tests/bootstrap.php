<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Modules\\ModuleQRProvisioning\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

function check(bool $condition, string $explanation): void
{
    if (!$condition) {
        throw new RuntimeException($explanation);
    }
}

function rejects(callable $action, string $reason, int $httpCode = 400): void
{
    try {
        $action();
    } catch (\Modules\ModuleQRProvisioning\Lib\ProvisioningError $error) {
        check($error->reason === $reason && $error->status === $httpCode, 'Incorrect error for ' . $reason);
        return;
    }

    throw new RuntimeException('Expected error: ' . $reason);
}
