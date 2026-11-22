<?php

declare(strict_types=1);

$root = $argv[2];
require $root . '/App/Labels.php';
require __DIR__ . '/bootstrap.php';

use Modules\ModuleQRProvisioning\Lib\{Options, Profiles, Provisioning, QrPng};
use Phalcon\Mvc\View;
use Phalcon\Mvc\View\Engine\Volt\Compiler;

$WebAdminLanguage = getenv('QRP_TEST_LANG') ?: 'tr';
$assets = [];
foreach (['css/provisioning.css', 'js/provisioning.js', 'js/employee-link.js'] as $name) {
    $folder = dirname($name);
    $stem = pathinfo($name, PATHINFO_FILENAME);
    $extension = pathinfo($name, PATHINFO_EXTENSION);
    $matches = glob("$root/public/assets/$folder/$stem.*.$extension");
    check(count($matches) === 1, 'Packaged fingerprinted asset: ' . $name);
    $file = $matches[0];
    $hashedName = $stem . '.' . substr(hash_file('sha256', $file), 0, 16) . '.' . $extension;
    check(basename($file) === $hashedName, 'Fingerprint matches packaged bytes');
    $registration = $name === 'js/employee-link.js' ? 'Lib/QRProvisioningConf.php' : 'App/Views/ModuleQRProvisioning/index.volt';
    $path = "$folder/cache/ModuleQRProvisioning/$hashedName";
    check(str_contains(file_get_contents("$root/$registration"), $path), 'Fingerprint registered');
    check(hash_file('sha256', "$root/public/assets/$name") === hash_file('sha256', $file), 'Legacy URL resolves to the same file');
    $assets[$name] = [
        'url' => '/admin-cabinet/assets/' . $path, 'file' => $file,
        'legacyUrl' => "/admin-cabinet/assets/$folder/cache/ModuleQRProvisioning/" . basename($name),
        'legacyFile' => "$root/public/assets/$name",
    ];
}

$view = (new Compiler(new View()))->compileString(file_get_contents("$root/App/Views/ModuleQRProvisioning/index.volt"));
$render = static function (string $qrEmployee) use ($view, $WebAdminLanguage): string {
    $qrTokenDefaultMinutes = Options::DEFAULT_TOKEN_MINUTES;
    $qrTokenMaxMinutes = Options::MAX_TOKEN_MINUTES;
    ob_start();
    eval('?>' . $view);
    return ob_get_clean();
};
$origin = getenv('QRP_TEST_HTTP') === '1' ? 'http://pbx.example.test:8080' : 'https://pbx.example.test';
$fixture = [
    'html' => $render(''), 'employeeHtml' => $render('12'), 'assets' => $assets, 'profiles' => Profiles::all(),
    'image' => base64_encode(QrPng::render($origin . Provisioning::API . '/enrollments#' . str_repeat('a', 64))),
];
file_put_contents($argv[1], json_encode($fixture, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
