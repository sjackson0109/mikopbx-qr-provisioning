<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\RestAPI\Profiles;

use MikoPBX\PBXCoreREST\Attributes\{ApiOperation, ApiResource, ApiResponse, HttpMapping, ResourceSecurity, SecurityType};
use Modules\ModuleQRProvisioning\Lib\{Profiles, Provisioning};
use Modules\ModuleQRProvisioning\Lib\RestAPI\Inline;

#[ApiResource(path: Provisioning::API . '/profiles', tags: ['QR Provisioning Profiles'])]
#[HttpMapping(mapping: ['GET' => ['getList']], collectionLevelMethods: ['getList'])]
#[ResourceSecurity('module-qr-provisioning-profiles', requirements: [SecurityType::BEARER_TOKEN])]
final class Controller extends Inline
{
    public function handleCRUDRequest(?string $id = null): void
    {
        $this->dispatch(function () use ($id): void {
            if ($id !== null || $this->request->getMethod() !== 'GET') {
                $this->unsupported();
            }
            $this->getList();
        });
    }

    #[ApiOperation(summary: 'qr_api_profiles', description: 'qr_api_profiles', operationId: 'qrListProfiles')]
    #[ApiResponse(200, 'qr_api_profiles')]
    public function getList(): void
    {
        $this->user();
        $this->result(Profiles::all());
    }
}
