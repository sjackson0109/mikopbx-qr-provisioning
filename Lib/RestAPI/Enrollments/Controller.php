<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\RestAPI\Enrollments;

use MikoPBX\PBXCoreREST\Attributes\{ApiDataSchema, ApiOperation, ApiParameterRef, ApiResource, ApiResponse, HttpMapping, ResourceSecurity, SecurityType};
use Modules\ModuleQRProvisioning\Lib\Provisioning;
use Modules\ModuleQRProvisioning\Lib\RestAPI\Inline;

#[ApiResource(path: Provisioning::API . '/enrollments', tags: ['QR Provisioning Enrollments'], security: [])]
#[HttpMapping(mapping: ['POST' => ['create'], 'GET' => ['linphone']], collectionLevelMethods: ['create'], customMethods: ['linphone'])]
#[ResourceSecurity('module-qr-provisioning-enrollments', requirements: [SecurityType::PUBLIC])]
final class Controller extends Inline
{
    public function handleCRUDRequest(?string $id = null): void
    {
        $this->dispatch(function () use ($id): void {
            if ($id !== null || $this->request->getMethod() !== 'POST') {
                $this->unsupported();
            }
            $this->create();
        });
    }

    public function handleCustomRequest(?string $idOrMethod = null, ?string $customMethod = null): void
    {
        $this->dispatch(function () use ($idOrMethod, $customMethod): void {
            if ($idOrMethod !== 'linphone' || $customMethod !== null || $this->request->getMethod() !== 'GET') {
                $this->unsupported();
            }
            $this->linphone();
        });
    }

    #[ApiOperation(summary: 'qr_api_enroll', description: 'qr_api_enroll', operationId: 'qrRedeemCustom')]
    #[ApiDataSchema(schemaClass: DataStructure::class, type: 'detail', schemaName: 'QRProvisioningEnrollment')]
    #[ApiParameterRef('token', DataStructure::class)]
    #[ApiResponse(200, 'qr_api_enroll')]
    #[ApiResponse(404, 'qr_api_unavailable')]
    #[ApiResponse(429, 'qr_api_limit')]
    public function create(): void
    {
        [, $host] = $this->origin();
        $body = $this->service()->redeem($this->input()['token'] ?? null, 'custom', $_SERVER['REMOTE_ADDR'] ?? '', $host);
        $this->raw($body, 'application/json');
    }

    #[ApiOperation(summary: 'qr_api_linphone', description: 'qr_api_linphone', operationId: 'qrRedeemLinphone')]
    #[ApiResponse(200, 'qr_api_linphone', content: ['application/xml' => ['schema' => ['type' => 'string']]])]
    #[ApiResponse(404, 'qr_api_unavailable')]
    #[ApiResponse(429, 'qr_api_limit')]
    public function linphone(): void
    {
        [, $host] = $this->origin();
        $body = $this->service()->redeem($_SERVER['QRP_LINPHONE_TOKEN'] ?? null, 'linphone', $_SERVER['REMOTE_ADDR'] ?? '', $host);
        $this->raw($body, 'application/xml');
    }
}
