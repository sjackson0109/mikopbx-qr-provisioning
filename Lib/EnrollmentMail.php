<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

use MikoPBX\Common\Models\PbxSettings;
use MikoPBX\Core\System\Notifications;
use Modules\ModuleQRProvisioning\App\Labels;

final class EnrollmentMail
{
    public static function send(array $contact, string $extension, int $expires, #[\SensitiveParameter] string $png): void
    {
        $host = PbxSettings::getValueByKey(PbxSettings::MAIL_SMTP_HOST);
        if (PbxSettings::getValueByKey(PbxSettings::MAIL_ENABLE_NOTIFICATIONS) !== '1'
            || $host === '' || $host === PbxSettings::UNKNOWN_KEY_VALUE) {
            throw new ProvisioningError('mail_disabled', 409);
        }

        $labels = new Labels($contact['language']);
        $from = PbxSettings::getValueByKey(PbxSettings::MAIL_SMTP_SENDER_ADDRESS);
        if ($from === '' || $from === PbxSettings::UNKNOWN_KEY_VALUE) {
            $from = PbxSettings::getValueByKey(PbxSettings::MAIL_SMTP_USERNAME);
        }
        $name = PbxSettings::getValueByKey(PbxSettings::MAIL_SMTP_FROM_USERNAME);
        if ($name === '' || $name === PbxSettings::UNKNOWN_KEY_VALUE) {
            $name = 'MikoPBX notification';
        }
        try {
            $mail = (new Notifications())->getMailSender();
            $mail->isHTML(false);
            $mail->Subject = $labels->plain('qr_mail_subject');
            $mail->Body = sprintf($labels->plain('qr_mail_body'), $extension, gmdate('Y-m-d H:i', $expires));
            $sent = $mail->setFrom($from, $name)
                && $mail->addAddress($contact['email'])
                && $mail->addStringAttachment($png, 'provisioning.png', 'base64', 'image/png')
                && $mail->send();
        } catch (\Throwable) {
            $sent = false;
        }
        if (!$sent) {
            throw new ProvisioningError('mail_send', 502);
        }
    }
}
