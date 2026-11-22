<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib\Profiles;

use DOMDocument;
use Modules\ModuleQRProvisioning\Lib\Options;

final class Linphone implements Profile
{
    public function capabilities(): array
    {
        return ['label' => 'linphone', 'modes' => ['token'], 'credential' => true];
    }

    public function serialize(array $account, array $options, ?string $password): string
    {
        $host = Options::hostLiteral($options['domain']);
        $display = addcslashes($options['display_name'], "\\\"");
        $values = [
            'sip' => ['default_proxy' => '0'],
            'misc' => ['transient_provisioning' => '1'],
            'auth_info_0' => [
                'username' => $account['username'],
                'userid' => $options['auth_username'],
                'passwd' => $password,
                'domain' => $options['domain'],
            ],
            'proxy_0' => [
                'reg_proxy' => '<sip:' . $host . ':' . $options['port'] . ';transport=' . $options['transport'] . '>',
                'reg_identity' => '"' . $display . '" <sip:' . $account['username'] . '@' . $host . '>',
                'reg_sendregister' => '1',
            ],
        ];

        $xml = new DOMDocument('1.0', 'UTF-8');
        $config = $xml->createElementNS('http://www.linphone.org/xsds/lpconfig.xsd', 'config');
        $xml->appendChild($config);
        foreach ($values as $name => $entries) {
            $section = $config->appendChild($xml->createElement('section'));
            $section->setAttribute('name', $name);
            foreach ($entries as $key => $value) {
                $entry = $section->appendChild($xml->createElement('entry'));
                $entry->setAttribute('name', $key);
                $entry->setAttribute('overwrite', 'true');
                $entry->appendChild($xml->createTextNode($value ?? ''));
            }
        }
        return $xml->saveXML();
    }
}
