<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

use chillerlan\QRCode\{QRCode, QROptions};

final class QrPng
{
    public static function render(#[\SensitiveParameter] string $payload): string
    {
        require_once dirname(__DIR__) . '/vendor/autoload.php';

        try {
            $encoder = new QRCode(new QROptions(['eccLevel' => 'M', 'quietzoneSize' => 4]));
            if (preg_match('/[^\x00-\x7f]/', $payload)) {
                $encoder->addEciSegment(26, $payload); // UTF-8
            } else {
                $encoder->addByteSegment($payload);
            }
            $matrix = $encoder->getQRMatrix();
        } catch (\chillerlan\QRCode\QRCodeException) {
            throw new ProvisioningError('qr_size', 422);
        }

        $modules = $matrix->moduleCount;
        $scale = 4;
        $width = $modules * $scale;
        $pixels = '';
        for ($y = 0; $y < $modules; $y++) {
            $line = "\0";
            for ($x = 0; $x < $modules; $x++) {
                $line .= str_repeat($matrix->check($x, $y) ? "\0" : "\xff", $scale);
            }
            $pixels .= str_repeat($line, $scale);
        }

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('N2C5', $width, $width, 8, 0, 0, 0, 0))
            . self::chunk('IDAT', gzcompress($pixels))
            . self::chunk('IEND', '');
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
