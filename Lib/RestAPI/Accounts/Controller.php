<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\RestAPI\Accounts;

use MikoPBX\PBXCoreREST\Attributes\{ApiOperation, ApiResource, ApiResponse, HttpMapping, ResourceSecurity, SecurityType};
use Modules\ModuleQRProvisioning\Lib\{Accounts, Provisioning};
use Modules\ModuleQRProvisioning\Lib\RestAPI\Inline;

#[ApiResource(path: Provisioning::API . '/accounts', tags: ['QR Provisioning Accounts'])]
#[HttpMapping(mapping: ['GET' => ['getList']], collectionLevelMethods: ['getList'])]
#[ResourceSecurity('module-qr-provisioning-accounts', requirements: [SecurityType::BEARER_TOKEN])]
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

    #[ApiOperation(summary: 'qr_api_accounts', description: 'qr_api_accounts', operationId: 'qrListAccounts')]
    #[ApiResponse(200, 'qr_api_accounts')]
    public function getList(): void
    {
        $this->user();
        [, $host] = $this->origin();
        $accounts = new Accounts();
        $employee = $this->request->getQuery('employee');
        $list = $employee === null
            ? $accounts->list($host)
            : [$accounts->one(Provisioning::employeeId($employee), $host)];
        if ($employee !== null) {
            $list[0]['email'] = $accounts->contact($list[0]['id'])['email'];
        }
        foreach ($list as &$account) {
            unset($account['binding']);
        }
        unset($account);
        $this->result($list);
    }
}
