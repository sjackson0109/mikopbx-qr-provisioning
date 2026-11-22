<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\App\Controllers;

use MikoPBX\AdminCabinet\Controllers\BaseController;
use Modules\ModuleQRProvisioning\App\Labels;
use Modules\ModuleQRProvisioning\Lib\{Options, Provisioning, ProvisioningError};
use Phalcon\Mvc\View;

final class ModuleQRProvisioningController extends BaseController
{
    public function indexAction(): void
    {
        $this->view->submitMode = null;
        $this->view->qrLabels = new Labels($this->language);
        $this->view->qrTokenDefaultMinutes = Options::DEFAULT_TOKEN_MINUTES;
        $this->view->qrTokenMaxMinutes = Options::MAX_TOKEN_MINUTES;
        $this->view->pick('Modules/ModuleQRProvisioning/ModuleQRProvisioning/index');
    }

    public function employeeAction(): void
    {
        $this->view->setRenderLevel(View::LEVEL_ACTION_VIEW);
        try {
            $this->view->qrEmployee = Provisioning::employeeId($this->request->getQuery('employee'));
        } catch (ProvisioningError) {
            $this->response->setStatusCode(404, 'Not Found');
            $this->view->disable();
            return;
        }
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $this->indexAction();
    }
}
