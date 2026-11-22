<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\RestAPI\Requests;

use MikoPBX\PBXCoreREST\Lib\Common\AbstractDataStructure;
use Modules\ModuleQRProvisioning\Lib\Options;

final class DataStructure extends AbstractDataStructure
{
    public static function getParameterDefinitions(): array
    {
        return [
            'request' => [
                'id' => ['type' => 'string', 'description' => 'qr_request_id', 'pattern' => '^[a-f0-9]{32}$'],
                'employee' => ['type' => 'string', 'description' => 'qr_employee', 'required' => true],
                'profile' => ['type' => 'string', 'description' => 'qr_profile', 'required' => true,
                    'enum' => ['custom', 'vital', 'groundwire', 'linphone', 'generic']],
                'mode' => ['type' => 'string', 'description' => 'qr_mode', 'enum' => ['token', 'direct', 'manual']],
                'server' => ['type' => 'string', 'description' => 'qr_server'],
                'port' => ['type' => 'integer', 'description' => 'qr_port', 'minimum' => 1, 'maximum' => 65535],
                'transport' => ['type' => 'string', 'description' => 'qr_transport', 'enum' => Options::TRANSPORTS],
                'display_name' => ['type' => 'string', 'description' => 'qr_display_name'],
                'auth_username' => ['type' => 'string', 'description' => 'qr_auth_username'],
                'caller_id_method' => ['type' => 'string', 'description' => 'qr_caller_id', 'enum' => Options::CALLER_METHODS],
                'voicemail_number' => ['type' => 'string', 'description' => 'qr_voicemail'],
                'expires_in' => ['type' => 'integer', 'description' => 'qr_expiration', 'minimum' => 1,
                    'maximum' => Options::MAX_TOKEN_MINUTES, 'default' => Options::DEFAULT_TOKEN_MINUTES],
                'allow_sensitive' => ['type' => 'boolean', 'description' => 'qr_consent_label'],
                'copy' => ['type' => 'boolean', 'description' => 'qr_copy_option'],
                'employee_tab' => ['type' => 'boolean', 'description' => 'qr_api_employee_tab'],
                'refresh' => ['type' => 'boolean', 'description' => 'qr_api_refresh'],
                'recipient' => ['type' => 'string', 'description' => 'qr_email_send', 'format' => 'email'],
                'token' => ['type' => 'string', 'description' => 'qr_enrollment_token', 'pattern' => '^[0-9a-f]{64}$'],
            ],
            'response' => [
                'id' => ['type' => 'string', 'description' => 'qr_request_id'],
                'qr_png' => ['type' => 'string', 'description' => 'qr_api_image'],
                'copy_data' => ['type' => 'string', 'description' => 'qr_copy_option'],
            ],
        ];
    }
}
