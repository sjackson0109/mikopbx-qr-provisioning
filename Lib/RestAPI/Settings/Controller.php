<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\RestAPI\Settings;

use MikoPBX\PBXCoreREST\Attributes\{ApiResource, HttpMapping, ResourceSecurity, SecurityType};
use Modules\ModuleQRProvisioning\Lib\{Accounts, Options, Provisioning, TicketStore};
use Modules\ModuleQRProvisioning\Lib\RestAPI\Inline;

#[ApiResource(path: Provisioning::API . '/settings', tags: ['QR Provisioning Settings'])]
#[HttpMapping(mapping: ['GET' => ['getList'], 'POST' => ['create']], collectionLevelMethods: ['getList', 'create'])]
#[ResourceSecurity('module-qr-provisioning-settings', requirements: [SecurityType::BEARER_TOKEN])]
final class Controller extends Inline
{
    public function handleCRUDRequest(?string $id = null): void
    {
        $this->dispatch(function () use ($id): void {
            if ($id !== null) {
                $this->unsupported();
            }
            match ($this->request->getMethod()) {
                'GET' => $this->getList(),
                'POST' => $this->create(),
                default => $this->unsupported(),
            };
        });
    }

    public function getList(): void
    {
        $this->user();
        $this->result(Options::serverDefaults(TicketStore::fromPbx()->serverDefaults()) + $this->pbxDefaults());
    }

    public function create(): void
    {
        $this->user();
        $settings = Options::serverDefaults($this->input());
        $pbx = $this->pbxDefaults();
        TicketStore::fromPbx()->saveServerDefaults($settings);
        $this->result($settings + $pbx);
    }

    private function pbxDefaults(): array
    {
        [, $host] = $this->origin();
        $connection = (new Accounts())->connectionDefaults($host);
        return ['pbx' => array_intersect_key($connection, ['server' => true, 'ports' => true])];
    }
}
