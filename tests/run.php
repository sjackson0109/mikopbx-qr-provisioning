<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Modules\ModuleQRProvisioning\App\Labels;
use Modules\ModuleQRProvisioning\Lib\{Options, Profiles, ProvisioningError, QrPng, TicketStore};

$labels = new Labels('en');
check(str_contains($labels->text('qr_http_note'), 'HTTP does not encrypt'), 'HTTP warning translation');
check($labels->text('missing<&') === 'missing&lt;&amp;', 'A missing label is escaped without throwing');

if (($argv[1] ?? '') === '--worker') {
    [, , $database, $directory, $worker] = $argv;
    $store = new TicketStore(new PDO('sqlite:' . $database));
    try {
        echo $store->redeem(str_repeat('d', 64), 'custom', 1001, static function () use ($directory, $worker): string {
            touch("$directory/ready-$worker");
            $until = microtime(true) + 10;
            while (!file_exists("$directory/release") && microtime(true) < $until) {
                usleep(10000);
                clearstatcache();
            }
            check(file_exists("$directory/release"), 'Race worker timed out');
            return 'released';
        });
    } catch (ProvisioningError $error) {
        echo $error->reason;
    }
    exit;
}

$account = [
    'id' => '12', 'extension' => '0101', 'username' => '0101', 'auth_username' => '0101-pbx',
    'display_name' => 'Çağrı Şen & Özgür', 'server' => 'pbx.example.test', 'transport' => 'udp',
    'ports' => ['udp' => 5060, 'tcp' => 5060, 'tls' => 5061],
];
$password = 'non-production<&-test-secret';
$custom = Profiles::get('custom');
$options = Options::parse(['voicemail_number' => '*90'], $account, $custom->capabilities());
check($options['mode'] === 'token' && $options['caller_id_method'] === 'p_preferred_identity', 'Custom defaults');
check($options['expires_in'] === 1440, 'Default token lifetime is 24 hours');

foreach (Options::TRANSPORTS as $transport) {
    foreach (Options::CALLER_METHODS as $method) {
        $opts = Options::parse(['transport' => $transport, 'caller_id_method' => $method, 'port' => 15061], $account, $custom->capabilities());
        $decoded = json_decode($custom->serialize($account, $opts, $password), true, flags: JSON_THROW_ON_ERROR);
        check($decoded['account']['transport'] === $transport && $decoded['account']['port'] === 15061, 'Transport/port');
        check($decoded['sip_identity']['caller_id_method'] === $method, 'Caller ID method');
        check($decoded['account']['auth_username'] === '0101-pbx' && $decoded['account']['username'] === '0101', 'Separate identities');
        check($decoded['account']['display_name'] === $account['display_name'], 'Unicode display name');
        check($decoded['account']['outbound_proxy'] === null && $decoded['account']['password'] === $password, 'Custom JSON types');
    }
}
echo "PASS Custom JSON, Unicode, all transports and Caller ID methods\n";

$vital = Profiles::get('vital')->serialize($account, $options, $password);
$fields = json_decode(substr($vital, 7), true, flags: JSON_THROW_ON_ERROR)['sipaccounts'][0];
check(str_starts_with($vital, 'scloc: '), 'Vital prefix');
check(array_keys($fields) === ['sipusername', 'sippassword', 'subdomain', 'authusername', 'transport', 'displayname', 'voicemail'], 'Vital schema');
check($fields['transport'] === 'UDP' && $fields['voicemail'] === '*90' && $fields['displayname'] === $account['display_name'], 'Vital values');

$plainSip = Profiles::get('generic')->serialize($account, $options, $password);
check($plainSip === 'sip:0101@pbx.example.test:5060;transport=udp', 'Generic URI and redaction');
$ipv6 = Options::parse(['transport' => 'tls', 'server' => '[2001:db8::1]'], $account, $custom->capabilities());
check(Profiles::get('generic')->serialize($account, $ipv6, $password) === 'sips:0101@[2001:db8::1]:5061', 'TLS/IPv6 URI');

$groundwire = Profiles::get('groundwire');
$groundOpts = Options::parse([], $account, $groundwire->capabilities());
$manual = json_decode($groundwire->serialize($account, $groundOpts, null), true);
check($manual['password'] === null && $manual['caller_id_method'] === 'p_asserted_identity', 'Groundwire manual setup');
check($groundwire->capabilities()['modes'] === ['manual'], 'Groundwire has no import mode');

$xml = Profiles::get('linphone')->serialize($account, $options, $password);
$dom = new DOMDocument();
check($dom->loadXML($xml), 'Linphone XML');
$xpath = new DOMXPath($dom);
$xpath->registerNamespace('l', 'http://www.linphone.org/xsds/lpconfig.xsd');
foreach (['userid' => '0101-pbx', 'passwd' => $password] as $name => $value) {
    check($xpath->evaluate("string(//l:section[@name='auth_info_0']/l:entry[@name='$name'])") === $value, 'Linphone ' . $name);
}
check($xpath->evaluate("string(//l:section[@name='proxy_0']/l:entry[@name='reg_identity'])")
    === '"Çağrı Şen & Özgür" <sip:0101@pbx.example.test>', 'Linphone display encoding');
echo "PASS VitalPBX, Generic SIP, Groundwire and Linphone serialization\n";

foreach ([
    ['server', 'https://pbx.example.test/file'], ['server', '999.123.123.123'], ['server', 'pbx.test:5060'],
    ['port', 65536], ['port', '5060'], ['transport', 'ws'], ['display_name', "broken\nline"],
    ['auth_username', "broken\r\nline"], ['caller_id_method', 'invalid'], ['voicemail_number', 'call!'],
    ['expires_in', 1441], ['expires_in', 0], ['mode', 'manual'],
] as [$field, $value]) {
    rejects(static fn () => Options::parse([$field => $value], $account, $custom->capabilities()), $field);
}
rejects(static fn () => Profiles::get(['x']), 'profile');
echo "PASS SIP field and profile validation\n";

$payload = $custom->serialize($account, $options, $password);
$png = QrPng::render($payload);
check(str_starts_with($png, "\x89PNG\r\n\x1a\n"), 'PNG signature');
[$width, $height] = array_values(unpack('N2', substr($png, 16, 8)));
check($width === $height && $width >= 116, 'PNG dimensions');
if (isset($argv[1])) {
    file_put_contents($argv[1] . '/sample.png', $png);
    file_put_contents($argv[1] . '/sample.json', $payload);
}
echo "PASS Local QR/PNG encoding\n";

$directory = sys_get_temp_dir() . '/qrp-test-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$dbFile = "$directory/test.sqlite";
$db = new PDO('sqlite:' . $dbFile);
$db->exec(file_get_contents(__DIR__ . '/fixture.sql'));
$store = new TicketStore($db);
$now = 1000;
try {
    check($store->serverDefaults() === [], 'An existing installation without saved values uses PBX defaults');
    $defaults = Options::serverDefaults(['server' => 'SIP.EXAMPLE.TEST', 'port' => 5070,
        'transport' => 'tcp', 'voicemail_number' => '*90', 'expires_in' => 30]);
    $store->saveServerDefaults($defaults);
    check($store->serverDefaults() === $defaults && $defaults['server'] === 'sip.example.test', 'Global SIP settings persist');
    $store->saveServerDefaults(Options::serverDefaults(['port' => null, 'transport' => '']));
    check($store->serverDefaults() === ['voicemail_number' => '', 'expires_in' => 1440], 'Cleared values revert to PBX defaults');
    rejects(fn () => Options::serverDefaults(['port' => 0]), 'port');
    rejects(fn () => Options::serverDefaults(['transport' => 'invalid']), 'transport');

    $make = static function (string $name, string $employee = '12', string $owner = 'alice', string $profile = 'custom') use ($store, $now): string {
        $token = str_repeat($name, 64);
        $store->create([
            'id' => str_repeat($name, 32), 'owner' => $owner, 'employee' => $employee, 'binding' => 'peer-12',
            'profile' => $profile, 'mode' => 'token', 'digest' => hash('sha256', $token),
            'options' => '{}', 'created' => $now, 'expires' => $now + 60,
        ]);
        return $token;
    };
    $old = $make('1');
    $make('2', '31');
    $make('3', '12', 'bob', 'linphone');
    rejects(static fn () => $store->owned(str_repeat('1', 32), 'alice'), 'request', 404);
    rejects(static fn () => $store->redeem($old, 'custom', $now, static fn () => 'never'), 'enrollment', 404);
    check(count($store->recent('12', 'bob', $now)) === 1 && count($store->recent('31', 'alice', $now)) === 1,
        'New QR replaces the employee’s previous QR across admins and profiles and preserves other employees');
    $db->exec("insert into m_ProvisioningTickets (id, owner, employee, binding, profile, mode, options, created, expires)
               select 'legacy', owner, employee, binding, profile, mode, options, created - 1, expires
               from m_ProvisioningTickets where employee = '12'");
    $store->prune($now);
    check((int) $db->query('select count(*) from m_ProvisioningTickets')->fetchColumn() === 2,
        'Migrating legacy records keeps only the newest valid QR per employee');
    unset($old);
    $token = $make('a');
    $id = str_repeat('a', 32);
    $deny = static fn () => 'never';
    rejects(static fn () => $store->owned($id, 'bob'), 'request', 404);
    check($store->recent('32', 'alice', $now) === [] && $store->recent('12', 'bob', $now) === [], 'Cross-account/creator listing');
    check(!$store->revoke($id, 'bob', $now), 'Cross-creator revocation');
    check(TicketStore::state($store->owned($id, 'alice'), $now) === 'active', 'Foreign request cannot alter token');
    check(!str_contains(json_encode($store->owned($id, 'alice')), $token), 'Token hashed at rest');
    rejects(static fn () => $store->redeem($token, 'linphone', $now, $deny), 'enrollment', 404);
    check($store->redeem($token, 'custom', $now, static fn (array $record) => $record['binding']) === 'peer-12', 'Redeem bound ticket');
    rejects(static fn () => $store->redeem($token, 'custom', $now, $deny), 'enrollment', 404);
    rejects(static fn () => $store->owned($id, 'alice'), 'request', 404);

    $expired = $make('b');
    rejects(static fn () => $store->redeem($expired, 'custom', $now + 60, $deny), 'enrollment', 404);
    check(TicketStore::state($store->owned(str_repeat('b', 32), 'alice'), $now + 60) === 'expired', 'Expiration state');

    $revoked = $make('c');
    check($store->revoke(str_repeat('c', 32), 'alice', $now), 'Revoke active ticket');
    rejects(static fn () => $store->redeem($revoked, 'custom', $now, $deny), 'enrollment', 404);
    rejects(static fn () => $store->owned(str_repeat('c', 32), 'alice'), 'request', 404);

    for ($i = 1; $i <= 31; $i++) {
        check($store->allow('192.0.2.30', $now) === ($i <= 30), 'Per-source limit');
    }
    check($store->allow('192.0.2.31', $now) && $store->allow('192.0.2.30', $now + 60), 'Rate limiter window');
    check((int) $db->query("select count(*) from m_ProvisioningRate where id = 'global'")->fetchColumn() === 0,
        'Source-only checks leave the shared enrollment limit untouched');
    check($store->allowAccepted($now + 60)
        && (int) $db->query("select hits from m_ProvisioningRate where id = 'global'")->fetchColumn() === 1,
        'Accepted enrollment uses the shared limit');
    $unbound = $make('e');
    $store->revokeAll();
    rejects(static fn () => $store->redeem($unbound, 'custom', $now, $deny), 'enrollment', 404);
    echo "PASS Expiry, replay, revocation, ownership, profile isolation, hashes and rate limiting\n";

    $make('d');
    $workers = [];
    foreach ([1, 2] as $worker) {
        $command = [PHP_BINARY];
        if (php_ini_loaded_file()) {
            array_push($command, '-c', php_ini_loaded_file());
        }
        array_push($command, __FILE__, '--worker', $dbFile, $directory, (string) $worker);
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        check(is_resource($process), 'Start race worker');
        fclose($pipes[0]);
        $workers[] = [$process, $pipes];
    }
    $until = microtime(true) + 10;
    while (!(file_exists("$directory/ready-1") && file_exists("$directory/ready-2")) && microtime(true) < $until) {
        usleep(10000);
        clearstatcache();
    }
    touch("$directory/release");
    check(file_exists("$directory/ready-1") && file_exists("$directory/ready-2"), 'Both workers passed the read phase');
    $results = [];
    foreach ($workers as [$process, $pipes]) {
        $results[] = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        check(proc_close($process) === 0 && $errors === '', 'Race worker: ' . $errors);
    }
    sort($results);
    check($results === ['enrollment', 'released'], 'Exactly one concurrent redemption');
    echo "PASS Concurrent SQLite redemption: exactly one winner\n";
} finally {
    unset($make, $store, $db);
    foreach (['test.sqlite', 'ready-1', 'ready-2', 'release'] as $file) {
        if (file_exists("$directory/$file")) {
            unlink("$directory/$file");
        }
    }
    rmdir($directory);
}
