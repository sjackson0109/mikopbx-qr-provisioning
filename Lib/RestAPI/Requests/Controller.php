<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\RestAPI\Requests;

use MikoPBX\PBXCoreREST\Attributes\{ApiDataSchema, ApiOperation, ApiParameterRef, ApiResource, ApiResponse, HttpMapping, ParameterLocation, ResourceSecurity, SecurityType};
use Modules\ModuleQRProvisioning\Lib\Provisioning;
use Modules\ModuleQRProvisioning\Lib\RestAPI\Inline;

#[ApiResource(path: Provisioning::API . '/requests', tags: ['QR Provisioning Requests'])]
#[HttpMapping(
    mapping: ['GET' => ['getList', 'getRecord'], 'POST' => ['create', 'qr', 'email'], 'DELETE' => ['delete']],
    collectionLevelMethods: ['getList', 'create'],
    resourceLevelMethods: ['getRecord', 'delete', 'qr', 'email'],
    customMethods: ['qr', 'email'],
    idPattern: '[a-f0-9]{32}',
)]
#[ResourceSecurity('module-qr-provisioning-requests', requirements: [SecurityType::BEARER_TOKEN])]
final class Controller extends Inline
{
    public function handleCRUDRequest(?string $id = null): void
    {
        $this->dispatch(function () use ($id): void {
            match ([$this->request->getMethod(), $id === null]) {
                ['GET', true] => $this->getList(),
                ['GET', false] => $this->getRecord($id),
                ['POST', true] => $this->create(),
                ['DELETE', false] => $this->delete($id),
                default => $this->unsupported(),
            };
        });
    }

    public function handleResourceCustomRequest(string $id, string $customMethod): void
    {
        $this->dispatch(function () use ($id, $customMethod): void {
            if ($this->request->getMethod() !== 'POST') {
                $this->unsupported();
            }
            match ($customMethod) {
                'qr' => $this->qr($id),
                'email' => $this->email($id),
                default => $this->unsupported(),
            };
        });
    }

    #[ApiOperation(summary: 'qr_api_active', description: 'qr_api_active', operationId: 'qrListActive')]
    #[ApiParameterRef('employee', DataStructure::class, required: true)]
    #[ApiResponse(200, 'qr_api_active')]
    public function getList(): void
    {
        $owner = $this->user();
        $id = Provisioning::employeeId($this->request->getQuery('employee'));
        $this->result($this->service()->active($id, $owner));
    }

    #[ApiOperation(summary: 'qr_api_status', description: 'qr_api_status', operationId: 'qrGetStatus')]
    #[ApiParameterRef('id', DataStructure::class, in: ParameterLocation::PATH, required: true)]
    #[ApiResponse(200, 'qr_api_status')]
    public function getRecord(string $id): void
    {
        $owner = $this->user();
        $this->result($this->service()->status($id, $owner));
    }

    #[ApiOperation(summary: 'qr_api_create', description: 'qr_api_create', operationId: 'qrCreate')]
    #[ApiDataSchema(schemaClass: DataStructure::class, type: 'detail', schemaName: 'QRProvisioningRequest')]
    #[ApiParameterRef('employee', DataStructure::class)]
    #[ApiParameterRef('profile', DataStructure::class)]
    #[ApiParameterRef('mode', DataStructure::class)]
    #[ApiParameterRef('server', DataStructure::class)]
    #[ApiParameterRef('port', DataStructure::class)]
    #[ApiParameterRef('transport', DataStructure::class)]
    #[ApiParameterRef('display_name', DataStructure::class)]
    #[ApiParameterRef('auth_username', DataStructure::class)]
    #[ApiParameterRef('caller_id_method', DataStructure::class)]
    #[ApiParameterRef('voicemail_number', DataStructure::class)]
    #[ApiParameterRef('expires_in', DataStructure::class)]
    #[ApiParameterRef('allow_sensitive', DataStructure::class)]
    #[ApiParameterRef('copy', DataStructure::class)]
    #[ApiParameterRef('employee_tab', DataStructure::class)]
    #[ApiParameterRef('refresh', DataStructure::class)]
    #[ApiResponse(201, 'qr_api_create')]
    public function create(): void
    {
        $owner = $this->user();
        [$origin, $host] = $this->origin();
        $this->result($this->service()->create($this->input(), $owner, $origin, $host), 201);
    }

    #[ApiOperation(summary: 'qr_api_revoke', description: 'qr_api_revoke', operationId: 'qrRevoke')]
    #[ApiParameterRef('id', DataStructure::class, in: ParameterLocation::PATH, required: true)]
    #[ApiResponse(200, 'qr_api_revoke')]
    public function delete(string $id): void
    {
        $owner = $this->user();
        $this->result($this->service()->revoke($id, $owner));
    }

    #[ApiParameterRef('token', DataStructure::class)]
    #[ApiParameterRef('allow_sensitive', DataStructure::class)]
    #[ApiParameterRef('id', DataStructure::class, in: ParameterLocation::PATH, required: true)]
    #[ApiOperation(summary: 'qr_api_image', description: 'qr_api_image', operationId: 'qrGetImage')]
    #[ApiResponse(200, 'qr_api_image', content: ['image/png' => ['schema' => ['type' => 'string', 'format' => 'binary']]])]
    public function qr(string $id): void
    {
        $owner = $this->user();
        [$origin, $host] = $this->origin();
        $body = $this->service()->png($id, $owner, $this->input(), $origin, $host);
        $this->response->setHeader('Content-Disposition', 'attachment; filename="provisioning.png"');
        $this->raw($body, 'image/png');
    }

    #[ApiOperation(summary: 'qr_email_send', description: 'qr_email_send', operationId: 'qrEmail')]
    #[ApiParameterRef('id', DataStructure::class, in: ParameterLocation::PATH, required: true)]
    #[ApiParameterRef('recipient', DataStructure::class, required: true)]
    #[ApiResponse(200, 'qr_email_sent')]
    public function email(string $id): void
    {
        $owner = $this->user();
        [$origin, $host] = $this->origin();
        $this->service()->email($id, $owner, $this->input()['recipient'] ?? null, $origin, $host);
        $this->result(['sent' => true]);
    }
}
