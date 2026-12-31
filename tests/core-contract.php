<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use MikoPBX\Common\Models\PbxSettings;
use MikoPBX\Common\Providers\ManagedCacheProvider;
use MikoPBX\Core\System\Upgrade\UpdateDatabase;
use MikoPBX\PBXCoreREST\Attributes\ApiResource;
use MikoPBX\PBXCoreREST\Http\{Request, TrustedRouteResolver};
use MikoPBX\PBXCoreREST\Providers\RouterProvider;
use MikoPBX\PBXCoreREST\Services\{ApiMetadataRegistry, PublicEndpointsRegistry};
use Modules\ModuleQRProvisioning\Lib\{Accounts, Options, Provisioning, QRProvisioningConf, TicketStore};
use Modules\ModuleQRProvisioning\Lib\RestAPI\Inline;
use Modules\ModuleQRProvisioning\Models\{ProvisioningRate, ProvisioningSettings, ProvisioningTickets};
use Phalcon\Annotations\Adapter\Memory as Annotations;
use Phalcon\Db\Adapter\Pdo\Sqlite;
use Phalcon\Di\FactoryDefault;
use Phalcon\Mvc\Micro;
use Phalcon\Mvc\Model\MetaData\Memory;
use Phalcon\Mvc\Model\MetaData\Strategy\Annotations as AnnotationsStrategy;
use Phalcon\Mvc\View;
use Phalcon\Mvc\View\Engine\Volt\Compiler;
use Phalcon\Support\HelperFactory;

$core = $argv[1] ?? '';
check(is_file($core . '/src/PBXCoreREST/Providers/RouterProvider.php'), 'Pass the MikoPBX Core checkout as the first argument');
spl_autoload_register(static function (string $class) use ($core): void {
    if (str_starts_with($class, 'MikoPBX\\')) {
        $file = $core . '/src/' . str_replace('\\', '/', substr($class, 8)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

$moduleRoot = dirname(__DIR__);
$helper = new HelperFactory();
$slug = $helper->uncamelize('ModuleQRProvisioning', '-');
check($helper->camelize($slug) === 'ModuleQRProvisioning', 'Module namespace and controller round trip');
check(str_contains(file_get_contents("$moduleRoot/public/assets/js/employee-link.js"), "$slug/$slug/employee"), 'Employee tab uses the module route');
$php = (new Compiler(new View()))->compileString(file_get_contents("$moduleRoot/App/Views/ModuleQRProvisioning/index.volt"));
check(str_contains($php, 'qrp-form') && str_contains($php, 'qr_open'), 'Core-compatible Volt syntax');
echo "PASS Phalcon Volt compilation and employee route naming\n";

$registry = new PublicEndpointsRegistry();
$provider = new RouterProvider();
$micro = new Micro();
$makeRoutes = new ReflectionMethod(RouterProvider::class, 'generateUniversalRoutes');
$mount = new ReflectionMethod(RouterProvider::class, 'mountRoutes');
$routes = [];
$classes = [];
foreach (['Accounts', 'Profiles', 'Requests', 'Enrollments', 'Settings'] as $resource) {
    $class = 'Modules\\ModuleQRProvisioning\\Lib\\RestAPI\\' . $resource . '\\Controller';
    $classes[] = $class;
    $reflection = new ReflectionClass($class);
    $path = $reflection->getAttributes(ApiResource::class)[0]->newInstance()->path;
    array_push($routes, ...$makeRoutes->invoke($provider, $class, $path));
    $registry->registerFromController($class, $path);
    foreach ($reflection->getMethods() as $method) {
        foreach ($method->getAttributes() as $attribute) {
            $attribute->newInstance();
        }
    }
}
$mount->invoke($provider, $micro, $routes);
$base = Provisioning::API;
$id = str_repeat('a', 32);
$router = $micro->getRouter();
foreach ([
    ['GET', "$base/accounts/"], ['GET', "$base/profiles/"], ['GET', "$base/requests/"],
    ['GET', "$base/settings/"], ['POST', "$base/settings/"],
    ['GET', "$base/requests/$id"], ['DELETE', "$base/requests/$id"], ['POST', "$base/requests/"],
    ['POST', "$base/requests/$id:qr"], ['POST', "$base/requests/$id:email"], ['POST', "$base/enrollments/"], ['POST', "$base/enrollments"],
    ['GET', "$base/enrollments:linphone"],
] as [$verb, $url]) {
    $_SERVER['REQUEST_METHOD'] = $verb;
    $router->handle($url);
    check($router->wasMatched(), "Core generated $verb $url");
}
foreach (['accounts/', 'profiles/', 'requests/', 'settings/', "requests/$id:qr", "requests/$id:email"] as $route) {
    check(!$registry->isPublicEndpoint("$base/$route"), 'Administrative resource is private: ' . $route);
}
check($registry->isPublicEndpoint("$base/enrollments/"), 'Custom enrollment registered as public bearer endpoint');
check($registry->isPublicEndpoint("$base/enrollments:linphone"), 'Linphone enrollment registered as public bearer endpoint');
check(!$registry->isPublicEndpoint("$base/enrollments-extra"), 'Public route is bounded');
$nginx = (new ReflectionClass(QRProvisioningConf::class))->newInstanceWithoutConstructor()->createNginxLocations();
check(str_contains($nginx, 'access_log off;') && str_contains($nginx, 'fastcgi_param QRP_LINPHONE_TOKEN $qrp_token;'), 'Linphone token transport');
check(!str_contains($nginx, '$https'), 'Linphone location accepts both HTTP and HTTPS');
check(preg_match('/QUERY_STRING ([^;]+);/', $nginx, $query) === 1
    && TrustedRouteResolver::resolve($query[1], []) === "$base/enrollments:linphone", 'Nginx to REST routing');
echo "PASS Core v3 route generation, public boundaries and Linphone routing\n";

$di = new FactoryDefault();
\Phalcon\Di\Di::setDefault($di);
$request = new Request();
$di->setShared('request', $request);
$controller = new class extends Inline {
    public function owner(): string
    {
        return $this->user();
    }

    public function detectedOrigin(): array
    {
        return $this->origin();
    }
};
$controller->setDI($di);
rejects(static fn () => $controller->owner(), 'administrator', 403);
$request->setJwtPayload(['userId' => 'restricted', 'role' => 'users']);
rejects(static fn () => $controller->owner(), 'administrator', 403);
$request->setJwtPayload(['userId' => 'admin', 'role' => 'admins']);
check($controller->owner() === 'admin', 'Verified native JWT administrator identity');
echo "PASS Anonymous and non-admin authorization checks\n";

$server = $_SERVER;
$_SERVER['HTTP_HOST'] = '10.20.30.40:8080';
unset($_SERVER['HTTPS']);
[$httpOrigin, $vpnHost] = $controller->detectedOrigin();
check($httpOrigin === 'http://10.20.30.40:8080' && $vpnHost === '10.20.30.40', 'VPN HTTP origin and port');
$_SERVER['HTTPS'] = 'on';
check($controller->detectedOrigin() === ['https://10.20.30.40:8080', $vpnHost], 'HTTPS origin');
$_SERVER = $server;
echo "PASS HTTP and HTTPS provisioning origins\n";

if (extension_loaded('redis')) {
    fwrite(STDERR, "Run the source-level DB fixture with ext-redis disabled.\n");
    exit(1);
}

// The fixture supplies cached settings without requiring a running PBX Redis daemon.
if (!class_exists('Redis', false)) {
class Redis
{
    private const VALUES = [
        PbxSettings::DISABLE_ALL_MODULES => '1',
        PbxSettings::EXTERNAL_SIP_HOST_NAME => 'pbx.example.test',
        PbxSettings::EXTERNAL_SIP_IP_ADDR => '',
        PbxSettings::EXTERNAL_SIP_PORT => '25060',
        PbxSettings::EXTERNAL_TLS_PORT => '25061',
        PbxSettings::SIP_PORT => '5060',
        PbxSettings::TLS_PORT => '5061',
        PbxSettings::SIP_AUTH_PREFIX => '-pbx',
        PbxSettings::WWW_ENCRYPTION_KEY => 'test-fixture-key-only',
        PbxSettings::MAIL_ENABLE_NOTIFICATIONS => '1',
        PbxSettings::MAIL_SMTP_HOST => 'smtp.example.test',
        PbxSettings::MAIL_SMTP_SENDER_ADDRESS => 'pbx@example.test',
        PbxSettings::MAIL_SMTP_FROM_USERNAME => 'PBX',
    ];

    public function select(int $index): void {}
    public function hexists(string $hash, string $key): bool { return isset(self::VALUES[$key]); }
    public function hget(string $hash, string $key): string { return self::VALUES[$key]; }
    public function hset(string $hash, string $key, string $value): void {}
}
}
$di->setShared(ManagedCacheProvider::SERVICE_NAME, new class {
    public function getAdapter(): Redis { return new Redis(); }
});
$di->setShared('config', new \Phalcon\Config\Config(['core' => ['tempDir' => sys_get_temp_dir()]]));
$log = new class {
    public array $messages = [];
    public function log(int $level, string $message): void { $this->messages[] = $message; }
};
$di->setShared(\MikoPBX\Common\Providers\LoggerProvider::SERVICE_NAME, $log);
$di->setShared('annotations', new Annotations());
$metadata = new Memory();
$metadata->setStrategy(new AnnotationsStrategy());
$di->setShared('modelsMetadata', $metadata);

$db = new Sqlite(['dbname' => ':memory:']);
$di->setShared('db', $db);
$di->setShared('ModuleQRProvisioning_module_db', $db);

$updater = new UpdateDatabase();
$updater->setDI($di);
foreach ([ProvisioningTickets::class, ProvisioningRate::class, ProvisioningSettings::class] as $model) {
    check($updater->createUpdateDbTableByAnnotations($model), 'Core installer generated module SQLite schema');
}
$store = TicketStore::fromPbx();
check($store->allow('192.0.2.20', 1000) && $store->allow('192.0.2.20', 1000), 'Rate UPSERT uses installer-created unique index');
$db->execute("create table m_Users (id integer primary key, username text, email text, language text)");
$db->execute("create table m_Extensions (id integer primary key, userid integer, number text, type text, is_general_user_number text)");
$db->execute("create table m_Sip (id integer primary key, uniqid text, extension text, type text, disabled text, transport text, secret text)");
$db->execute("insert into m_Users values (12, 'Çağrı Şen', 'employee@example.test', 'tr'), (13, 'Disabled', '', ''), (14, 'No SIP', '', '')");
$db->execute("insert into m_Extensions values (5, 12, '101', 'SIP', '1'), (6, 13, '102', 'SIP', '1')");
$db->execute("insert into m_Sip values (4, 'provider', '101', 'friend', '0', 'udp', 'different'), (7, 'sip-101', '101', 'peer', '0', 'tls', 'test-secret'), (8, 'sip-102', '102', 'peer', '1', 'udp', 'disabled-secret')");
$accounts = new Accounts();
$rows = $accounts->list('fallback.test');
check(count($rows) === 2, 'Only employee SIP peers are listed');
$enabled = array_values(array_filter($rows, static fn ($row) => $row['id'] === '12'))[0];
check($enabled['auth_username'] === '101-pbx' && $enabled['port'] === 25061 && $enabled['transport'] === 'tls', 'Native auth suffix and external port');
$settingsController = new ReflectionClass(\Modules\ModuleQRProvisioning\Lib\RestAPI\Settings\Controller::class);
$_SERVER['HTTP_HOST'] = $vpnHost;
$settingsResponse = $settingsController->getMethod('pbxDefaults')->invoke($settingsController->newInstanceWithoutConstructor());
unset($_SERVER['HTTP_HOST']);
check($settingsResponse === ['pbx' => ['server' => 'pbx.example.test', 'ports' => ['udp' => 25060, 'tcp' => 25060, 'tls' => 25061]]],
    'Settings expose the PBX SIP host and transport ports without account data');
check(!str_contains(json_encode($rows), 'secret') && !array_key_exists('password', $accounts->one('12', 'fallback.test')), 'Listing and default retrieval omit credentials');
check($accounts->one('12', 'fallback.test', true)['password'] === 'test-secret', 'Explicit scoped credential lookup');
rejects(static fn () => $accounts->one('13', 'fallback.test', true), 'disabled_account', 409);
rejects(static fn () => $accounts->one('14', 'fallback.test', true), 'account', 404);
echo "PASS Core schema creation, actual PHQL employee lookup and credential redaction\n";

$metadataRegistry = new ApiMetadataRegistry();
$metadataRegistry->setDI($di);
$pathsFor = new ReflectionMethod(ApiMetadataRegistry::class, 'generatePathsFromResource');
$paths = [];
foreach ($metadataRegistry->scanControllers($classes)['resources'] as $resource) {
    $paths += $pathsFor->invoke($metadataRegistry, $resource);
}
$createPath = $paths[$base . '/requests']['post'];
$bodySchema = $createPath['requestBody']['content']['application/json']['schema'];
check(isset($bodySchema['properties']['caller_id_method'], $bodySchema['properties']['transport']), 'OpenAPI create request schema');
check(isset($paths[$base . '/requests/{id}:qr']['post']['responses']['200']), 'OpenAPI documented PNG endpoint');
check(!empty($paths[$base . '/requests/{id}:email']['post']['security']), 'OpenAPI documents private email endpoint');
check($paths[$base . '/enrollments']['post']['security'] === [] && $createPath['security'] !== [], 'OpenAPI authorization differences');
echo "PASS Core OpenAPI operation schemas and security metadata\n";

$provisioner = new Provisioning($store, $accounts);
$origin = 'https://pbx.example.test';
$host = 'pbx.example.test';
$create = ['employee' => '12', 'profile' => 'custom'];
rejects(static fn () => $provisioner->create($create + ['mode' => 'direct'], 'admin', $origin, $host), 'consent', 403);
$guide = $provisioner->create(['employee' => '12', 'profile' => 'groundwire'], 'admin', $origin, $host);
check(!isset($guide['copy_data'], $guide['manual']['password']), 'Manual preview omits credentials');
$allowed = $provisioner->create(['employee' => '12', 'profile' => 'groundwire', 'copy' => true, 'allow_sensitive' => true], 'admin', $origin, $host);
check(!isset($allowed['manual']['password']) && json_decode($allowed['copy_data'], true)['password'] === 'test-secret', 'Manual copy requires explicit approval');

$created = $provisioner->create($create + ['copy' => true], 'admin', $origin, $host);
check($created['expires_at'] - $created['created_at'] === 86400, '24-hour token default');
$token = parse_url($created['copy_data'], PHP_URL_FRAGMENT);
check(is_string($token) && strlen($token) === 64 && str_starts_with($created['copy_data'], $origin . Provisioning::API), 'Secure enrollment URL');
check(!str_contains(json_encode($created), 'test-secret'), 'Secure creation omits password');
$stored = $store->owned($created['id'], 'admin');
check(!str_contains(json_encode($stored), $token) && !str_contains(json_encode($stored), 'test-secret'), 'No plaintext in module DB');
rejects(static fn () => $provisioner->png($created['id'], 'somebody-else', ['token' => $token], $origin, $host), 'request', 404);
check(str_starts_with($provisioner->png($created['id'], 'admin', ['token' => $token], $origin, $host), "\x89PNG"), 'Authorized QR re-render');

$db->execute("update m_Sip set uniqid = 're-assigned' where id = 7");
rejects(static fn () => $provisioner->redeem($token, 'custom', '192.0.2.20', $host), 'enrollment', 404);
$db->execute("update m_Sip set uniqid = 'sip-101' where id = 7");
$body = json_decode($provisioner->redeem($token, 'custom', '192.0.2.20', $host), true);
check($body['account']['password'] === 'test-secret' && $body['account']['auth_username'] === '101-pbx', 'Release current bound employee credentials');
rejects(static fn () => $provisioner->redeem($token, 'custom', '192.0.2.20', $host), 'enrollment', 404);
check(!str_contains(implode("\n", $log->messages), 'test-secret') && !str_contains(implode("\n", $log->messages), $token), 'Audit redacts password and bearer');
echo "PASS Service issuance, consent, PNG retrieval, cross-account binding and audit redaction\n";

foreach (['custom', 'linphone'] as $profile) {
    $issued = $provisioner->create(['employee' => '12', 'profile' => $profile, 'copy' => true, 'expires_in' => 5], 'admin', $httpOrigin, $vpnHost);
    check($issued['expires_at'] - $issued['created_at'] === 300, 'Custom token lifetime');
    $path = $profile === 'linphone' ? Provisioning::LINPHONE_PATH : Provisioning::API . '/enrollments#';
    check(str_starts_with($issued['copy_data'], $httpOrigin . $path), 'HTTP enrollment URL for ' . $profile);
    $vpnToken = substr($issued['copy_data'], strlen($httpOrigin . $path));
    $content = $provisioner->redeem($vpnToken, $profile, '192.0.2.21', $vpnHost);
    check(str_contains($content, 'test-secret'), 'Redeem VPN enrollment for ' . $profile);
    rejects(static fn () => $provisioner->redeem($vpnToken, $profile, '192.0.2.21', $vpnHost), 'enrollment', 404);
}
echo "PASS HTTP custom and Linphone link issuance and one-time redemption\n";

$tabInput = $create + ['employee_tab' => true, 'copy' => true];
$tab = $provisioner->create($tabInput, 'admin', $httpOrigin, $vpnHost);
$reopened = $provisioner->create($tabInput, 'admin', $httpOrigin, $vpnHost);
check($reopened === $tab && $tab['expires_at'] - $tab['created_at'] === 86400, 'Tab reopen keeps QR and original expiry');
$rotated = $provisioner->create($tabInput + ['refresh' => true], 'admin', $httpOrigin, $vpnHost);
check($rotated['id'] !== $tab['id'], 'Manual refresh replaces the old tab QR');
rejects(static fn () => $provisioner->status($tab['id'], 'admin'), 'request', 404);
$db->execute('update m_ProvisioningTickets set expires = 1 where id = ?', [$rotated['id']]);
$reissued = $provisioner->create($tabInput, 'admin', $httpOrigin, $vpnHost);
check($reissued['id'] !== $rotated['id'], 'Opening after expiration automatically issues a new QR');
$tabToken = parse_url($reissued['copy_data'], PHP_URL_FRAGMENT);
check(!str_contains(json_encode($store->owned($reissued['id'], 'admin')), $tabToken), 'Employee-tab token is not stored in plaintext');
$provisioner->redeem($tabToken, 'custom', '192.0.2.22', $vpnHost);
check($provisioner->create($tabInput, 'admin', $httpOrigin, $vpnHost)['id'] !== $reissued['id'], 'Used tab QR is replaced on next open');
echo "PASS Employee tab QR reuse, manual rotation, expiration and one-time use\n";

$beforePasswordChange = $provisioner->create($tabInput, 'admin', $httpOrigin, $vpnHost);
$db->execute("update m_Sip set secret = 'fixture-new-secret' where id = 7");
$afterPasswordChange = $provisioner->create($tabInput, 'admin', $httpOrigin, $vpnHost);
check($beforePasswordChange['id'] !== $afterPasswordChange['id'], 'Password changes replace stale tab QR on open');
rejects(static fn () => $provisioner->status($beforePasswordChange['id'], 'admin'), 'request', 404);
echo "PASS Employee tab ticket invalidation after a SIP password change\n";

$store->saveServerDefaults(Options::serverDefaults([
    'server' => 'sip.shared.example.test', 'port' => 5070, 'transport' => 'tcp',
    'voicemail_number' => '*90', 'expires_in' => 30,
]));
$withDefaults = $provisioner->create(array_replace($tabInput, ['server' => 'ignored.example.test',
    'port' => 5090, 'expires_in' => 1, 'caller_id_method' => 'remote_party_id']), 'admin', $httpOrigin, $vpnHost);
$saved = json_decode($store->owned($withDefaults['id'], 'admin')['options'], true, flags: JSON_THROW_ON_ERROR);
check($withDefaults['id'] !== $afterPasswordChange['id'] && $withDefaults['expires_at'] - $withDefaults['created_at'] === 1800,
    'A changed server setting refreshes the QR using the global lifetime');
check($saved['domain'] === 'sip.shared.example.test' && $saved['port'] === 5070 && $saved['transport'] === 'tcp'
    && $saved['voicemail_number'] === '*90' && $saved['caller_id_method'] === 'remote_party_id',
    'The employee tab applies global SIP settings and retains Caller ID selection');
$store->saveServerDefaults(Options::serverDefaults([]));
echo "PASS Employee tab global defaults and Caller ID selection\n";

$mail = new class {
    public static array $delivery = [];
    public static bool $succeeds = true;
    public string $Subject;
    public string $Body;
    private string $recipient;
    private string $filename;
    private string $attachment;
    private bool $html;

    public function getMailSender(): self { return $this; }
    public function isHTML(bool $html): void { $this->html = $html; }
    public function setFrom(string $from, string $name): bool { return $from === 'pbx@example.test' && $name === 'PBX'; }
    public function addAddress(string $recipient): bool { $this->recipient = $recipient; return true; }
    public function addStringAttachment(string $contents, string $filename, string $encoding, string $type): bool
    {
        $this->filename = $filename;
        $this->attachment = $contents;
        return $encoding === 'base64' && $type === 'image/png';
    }
    public function send(): bool
    {
        self::$delivery = [[$this->recipient], $this->Subject, $this->Body, $this->filename, $this->attachment, $this->html];
        return self::$succeeds;
    }
};
class_alias($mail::class, \MikoPBX\Core\System\Notifications::class);
$mailTicket = $provisioner->create($tabInput, 'admin', $httpOrigin, $vpnHost);
$recipient = 'employee@example.test';
rejects(static fn () => $provisioner->email($mailTicket['id'], 'other', $recipient, $httpOrigin, $vpnHost), 'request', 404);
rejects(static fn () => $provisioner->email($mailTicket['id'], 'admin', 'other@example.test', $httpOrigin, $vpnHost), 'mail_recipient', 409);
rejects(static fn () => $provisioner->email($reissued['id'], 'admin', $recipient, $httpOrigin, $vpnHost), 'request', 404);
check($mail::$delivery === [], 'Rejected email requests do not send mail');
$provisioner->email($mailTicket['id'], 'admin', $recipient, $httpOrigin, $vpnHost);
[$to, $subject, $message, $filename, $attachment, $isHtml] = $mail::$delivery;
check($to === [$recipient] && $subject === 'SIP kurulum QR kodunuz' && !$isHtml, 'Uses saved employee contact and preferred language');
check(str_contains($message, 'UTC') && !str_contains($message, 'test-secret'), 'Email body contains expiry and no SIP password');
check($filename === 'provisioning.png' && $attachment === base64_decode($mailTicket['qr_png'], true), 'Email attaches the preview PNG in memory');
$mail::$succeeds = false;
rejects(static fn () => $provisioner->email($mailTicket['id'], 'admin', $recipient, $httpOrigin, $vpnHost), 'mail_send', 502);
check($provisioner->status($mailTicket['id'], 'admin')['state'] === 'active', 'Email does not change QR validity');
$mail::$succeeds = true;
$pageTicket = $provisioner->create(['employee' => '12', 'profile' => 'linphone'], 'admin', $httpOrigin, $vpnHost);
check(!isset($pageTicket['copy_data']), 'The link itself is only returned on request');
$provisioner->email($pageTicket['id'], 'admin', $recipient, $httpOrigin, $vpnHost);
check($mail::$delivery[4] === base64_decode($pageTicket['qr_png'], true), 'A code made on the module page can be emailed');
$mail::$delivery = [];
$direct = $provisioner->create(['employee' => '12', 'profile' => 'vital', 'allow_sensitive' => true], 'admin', $httpOrigin, $vpnHost);
rejects(static fn () => $provisioner->email($direct['id'], 'admin', $recipient, $httpOrigin, $vpnHost), 'request', 404);
check($mail::$delivery === [], 'A code that holds the password is never emailed');
echo "PASS Email recipient binding, in-memory PNG attachment and SMTP failure handling\n";

if (isset($argv[2])) {
    $package = \MikoPBX\PBXCoreREST\Lib\Modules\GetMetadataFromModulePackageAction::main($argv[2]);
    check($package->success && $package->data['uniqid'] === 'ModuleQRProvisioning'
       , 'Core metadata reader accepted the package');
    echo "PASS MikoPBX Upload Module metadata reader\n";
}

