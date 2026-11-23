<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

use MikoPBX\AdminCabinet\Providers\AssetProvider;
use MikoPBX\Modules\Config\ConfigClass;
use Phalcon\Assets\Manager;
use Phalcon\Mvc\Dispatcher;

final class QRProvisioningConf extends ConfigClass
{
    public function onAfterAssetsPrepared(Manager $assets, Dispatcher $dispatcher): void
    {
        if (strcasecmp($dispatcher->getControllerName() ?? '', 'extensions') !== 0
            || $dispatcher->getActionName() !== 'modify') {
            return;
        }
        $assets->collection(AssetProvider::FOOTER_JS)
            ->addJs('js/cache/ModuleQRProvisioning/employee-link.js', true);
    }

    public function onAfterModuleEnable(): void
    {
        TicketStore::fromPbx()->prune(time());
    }

    public function onAfterModuleDisable(): void
    {
        TicketStore::fromPbx()->revokeAll();
    }

    public function createNginxLocations(): string
    {
        $route = substr(Provisioning::API, strlen('/pbxcore')) . '/enrollments:linphone';
        $path = Provisioning::LINPHONE_PATH;
        $location = <<<'NGINX'
location ~ "^%s(?<qrp_token>[a-f0-9]{64})$" {
    if ($args != "") { return 400; }
    access_log off;
    error_log /dev/null crit;

    fastcgi_pass unix:/var/run/php-fpm.sock;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /usr/www/sites/pbxcore/index.php;
    fastcgi_param REQUEST_URI /pbxcore%s;
    fastcgi_param QUERY_STRING _url=%s;
    fastcgi_param QRP_LINPHONE_TOKEN $qrp_token;
    fastcgi_pass_request_body off;
    fastcgi_param CONTENT_LENGTH "";
}
NGINX;
        return sprintf($location, $path, $route, $route);
    }
}
