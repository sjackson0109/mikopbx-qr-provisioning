<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\RestAPI;

use MikoPBX\Core\System\SystemMessages;
use MikoPBX\Modules\PbxExtensionUtils;
use MikoPBX\PBXCoreREST\Controllers\BaseRestController;
use Modules\ModuleQRProvisioning\Lib\{Accounts, Options, Provisioning, ProvisioningError, TicketStore};

abstract class Inline extends BaseRestController
{
    public function handleCustomRequest(?string $idOrMethod = null, ?string $customMethod = null): void
    {
        $this->dispatch(fn () => $this->unsupported());
    }

    protected function dispatch(callable $run): void
    {
        $this->response->setHeader('Cache-Control', 'no-store, private, max-age=0');
        $this->response->setHeader('Pragma', 'no-cache');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');

        try {
            if (!PbxExtensionUtils::isEnabled('ModuleQRProvisioning')) {
                throw new ProvisioningError('route', 404);
            }
            $run();
        } catch (ProvisioningError $error) {
            if ($error->status === 429) {
                $this->response->setHeader('Retry-After', '60');
            }
            $this->response->setPayloadError($error->reason, $error->status);
        } catch (\Throwable) {
            SystemMessages::sysLogMsg('ModuleQRProvisioning', 'Provisioning request failed internally', LOG_ERR);
            $this->response->setPayloadError('internal', 500);
        }

        // Keep credentials and QR artifacts out of the worker queue and the Core response hash.
        $this->response->sendRaw();
    }

    protected function user(): string
    {
        $jwt = $this->request->getJwtPayload();
        $owner = $jwt['userId'] ?? null;
        if (($jwt['role'] ?? null) !== 'admins' || (!is_string($owner) && !is_int($owner)) || (string) $owner === '') {
            throw new ProvisioningError('administrator', 403);
        }
        return (string) $owner;
    }

    protected function service(): Provisioning
    {
        return new Provisioning(TicketStore::fromPbx(), new Accounts());
    }

    protected function input(): array
    {
        $raw = $this->request->getRawBody();
        if (strlen($raw) > 4096 || !str_starts_with(strtolower((string) $this->request->getContentType()), 'application/json')) {
            throw new ProvisioningError('json', 400);
        }
        try {
            $object = json_decode($raw, flags: JSON_THROW_ON_ERROR, depth: 8);
        } catch (\JsonException) {
            throw new ProvisioningError('json', 400);
        }
        if (!$object instanceof \stdClass) {
            throw new ProvisioningError('json', 400);
        }
        return (array) $object;
    }

    protected function origin(): array
    {
        $authority = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (!preg_match('/^(\[[0-9a-f:]+\]|[a-z0-9.-]+)(?::([1-9][0-9]{0,4}))?$/iD', $authority, $parts)
            || (isset($parts[2]) && (int) $parts[2] > 65535)) {
            throw new ProvisioningError('server', 400);
        }
        $host = Options::host($parts[1]);
        $scheme = ($_SERVER['HTTPS'] ?? '') === 'on' ? 'https' : 'http';
        return [$scheme . '://' . Options::hostLiteral($host) . (isset($parts[2]) ? ':' . $parts[2] : ''), $host];
    }

    protected function result(array $data, int $status = 200): void
    {
        $this->response->setPayloadSuccess(['result' => true, 'data' => $data, 'messages' => []], $status);
    }

    protected function raw(string $body, string $mime): void
    {
        $this->response->setContentType($mime);
        $this->response->setContent($body);
    }

    protected function unsupported(): never
    {
        throw new ProvisioningError('route', 404);
    }
}
