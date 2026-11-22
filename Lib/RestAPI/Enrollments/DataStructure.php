<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\RestAPI\Enrollments;

use MikoPBX\PBXCoreREST\Lib\Common\AbstractDataStructure;

final class DataStructure extends AbstractDataStructure
{
    public static function getParameterDefinitions(): array
    {
        return [
            'request' => [
                'token' => ['type' => 'string', 'description' => 'qr_enrollment_token', 'required' => true,
                    'pattern' => '^[0-9a-f]{64}$'],
            ],
            'response' => [],
        ];
    }
}
