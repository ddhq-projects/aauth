#!/usr/bin/env php
<?php

/** Offline interoperability with the real Connect download hook and WordPress verifier. */
declare(strict_types=1);

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "ok - $message\n";
}

// Only the WordPress host environment is stubbed; metadata parsing, key conversion,
// the Connect download hook and WordPress signature verification are real source.
function __(string $message, string $domain = ''): string { return $message; }
function esc_html(string $message): string { return htmlspecialchars($message); }
function wp_basename(string $path): string { return basename($path); }
function mbstring_binary_safe_encoding(): void {}
function reset_mbstring_encoding(): void {}
function do_action(...$args): void {}
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function get_locale(): string { return 'en_US'; }
function get_site_transient($name) { return $GLOBALS['fair_test_cache'][$name] ?? false; }
function add_filter($name, $callback, $priority = 10, $args = 1): void { $GLOBALS['fair_test_filters'][$name][] = $callback; }
function remove_filter($name, $callback, $priority = 10): void { $GLOBALS['fair_test_filters'][$name] = []; }
function apply_filters($name, $value, ...$args) {
    foreach ($GLOBALS['fair_test_filters'][$name] ?? [] as $callback) {
        $value = $callback($value, ...$args);
    }
    return $value;
}
class WP_Upgrader {
    public function __construct(public string $file) {}
    public function download_package(...$args): string { return $this->file; }
}
class Plugin_Upgrader extends WP_Upgrader {}
class Theme_Upgrader extends WP_Upgrader {}

$pulse = getenv('FAIR_PULSE_PATH');
$connect = getenv('FAIR_CONNECT_PATH');
$wordpress = getenv('FAIR_WORDPRESS_PATH');
check(is_file($pulse . '/vendor/autoload.php') && is_file($connect . '/inc/updater/namespace.php')
    && is_file($wordpress . '/wp-admin/includes/file.php'), 'pinned test dependencies are available');
require $pulse . '/vendor/autoload.php';
require $wordpress . '/wp-includes/class-wp-error.php';
require $wordpress . '/wp-admin/includes/file.php';
define('HOUR_IN_SECONDS', 3600);
require $connect . '/inc/namespace.php';
require $connect . '/inc/packages/namespace.php';
require $connect . '/inc/updater/namespace.php';
require $connect . '/inc/packages/class-releasedocument.php';
require $connect . '/inc/packages/class-metadatadocument.php';

$root = sys_get_temp_dir() . '/aauth-fair-test-' . bin2hex(random_bytes(6));
mkdir($root, 0700);
register_shutdown_function(static function () use ($root): void {
    foreach (glob($root . '/*') as $file) {
        unlink($file);
    }
    rmdir($root);
});
$key = FAIR\DID\Keys\EdDsaKey::generate();
$otherKey = FAIR\DID\Keys\EdDsaKey::generate();
$did = 'did:plc:abcdefghijklmnopqrstuvwx';
$endpoint = 'https://github.com/ddhq-projects/aauth/releases/latest/download/fair-metadata.json';
$document = [
    'id' => $did,
    'service' => [['type' => 'FairPackageManagementRepo', 'serviceEndpoint' => $endpoint]],
    'verificationMethod' => [['id' => $did . '#fair_test', 'type' => 'Multikey', 'publicKeyMultibase' => $key->encode_public()]],
];
file_put_contents($root . '/did.json', json_encode($document));
$env = array_merge(getenv(), [
    'FAIR_DID' => $did, 'FAIR_VERIFICATION_KEY_PRIVATE' => $key->encode_private(),
    'FAIR_VERIFICATION_KEY_PUBLIC' => $key->encode_public(), 'SOURCE_DATE_EPOCH' => '1798788350',
]);

function fixtureZip(string $root, string $version, string $did, bool $withReadme = true): string
{
    $path = "$root/aauth-$version.zip";
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($withReadme) {
        $zip->addFromString('aauth/readme.txt', file_get_contents(__DIR__ . '/../readme.txt'));
    }
    $zip->addFromString('aauth/aauth.php', "<?php\n/**\n * Plugin Name: AAuth\n * Plugin ID: $did\n * Version: $version\n * Requires PHP: 8.2\n * Requires at least: 6.4\n * Author: AAuth contributors\n * License: GPL-2.0-or-later\n */\ndefine('AAUTH_VERSION', '$version');\n");
    $zip->close();
    return $path;
}

function generate(string $version, string $archive, string $output, string $previous = '-', string $replay = '-', array $overrides = [], bool $success = true): void
{
    global $root, $env;
    $args = [PHP_BINARY, __DIR__ . '/generate-fair-release.php', $version, $archive, $output, $previous, $replay, $root . '/did.json'];
    $pipes = [];
    $process = proc_open($args, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge($env, $overrides));
    fclose($pipes[0]);
    $log = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    if (($code === 0) !== $success) {
        throw new RuntimeException('Unexpected adapter result: ' . $log);
    }
    foreach (['FAIR_VERIFICATION_KEY_PRIVATE', 'FAIR_ROTATION_KEY_PRIVATE'] as $name) {
        $value = $env[$name] ?? '';
        if ($value !== '' && str_contains($log, $value)) {
            throw new RuntimeException('Adapter logged private key material.');
        }
    }
}

$zip = fixtureZip($root, '0.3.3', $did);
$metadata = $root . '/metadata.json';
generate('0.3.3', $zip, $metadata);
$first = file_get_contents($metadata);
generate('0.3.3', $zip, $root . '/second.json');
check($first === file_get_contents($root . '/second.json'), 'repeated generation is byte-for-byte deterministic');
$data = json_decode($first);
check($data->releases[0]->requires->{'env:wp'} === '>=6.4' && $data->releases[0]->requires->{'env:php'} === '>=8.2', 'requirements come from the packaged header');
$parsed = FAIR\Packages\MetadataDocument::from_data($data);
check(!is_wp_error($parsed), 'Connect accepts generated metadata');
foreach (['description', 'installation', 'faq', 'changelog'] as $section) {
    check(is_string($data->sections->{$section} ?? null) && strlen($data->sections->{$section}) > 80,
        'Connect receives a non-empty readme section: ' . $section);
}
check(str_contains($data->sections->installation, 'did:plc:za2truzcfsikfjstwighghky')
    && str_contains($data->sections->faq, 'github.com/ddhq-projects/aauth/issues'),
    'install card contains the package ID and support links');
check(in_array('social login', $data->keywords ?? [], true), 'readme tags populate FAIR keywords');
$legacyZip = fixtureZip($root, '0.3.2', $did, false);
generate('0.3.2', $legacyZip, $root . '/legacy.json');
check(!isset(json_decode(file_get_contents($root . '/legacy.json'))->sections->installation),
    'historical ZIPs without a readme retain the header-only generation path');

function clientVerify(string $zip, stdClass $metadata, array $document, string $case): bool
{
    global $did;
    $release = clone $metadata->releases[0];
    $release->artifacts = clone $release->artifacts;
    $release->artifacts->package = [clone $release->artifacts->package[0]];
    // Distinct test URLs avoid Connect's per-request recursion cache.
    $release->artifacts->package[0]->url .= '?case=' . $case;
    $GLOBALS['fair_test_cache'] = [
        FAIR\Packages\CACHE_DID_FOR_INSTALL => $did,
        FAIR\Packages\CACHE_RELEASE_PACKAGES => [$did => $release],
        FAIR\Packages\CACHE_METADATA_DOCUMENTS . $did => $document,
    ];
    $result = FAIR\Updater\verify_signature_on_download(false, $release->artifacts->package[0]->url, new Plugin_Upgrader($zip), []);
    return $result === $zip;
}

check(clientVerify($zip, $data, $document, 'valid'), 'real Connect hook and WordPress verifier accept the Pulse signature');
file_put_contents($root . '/tampered.zip', file_get_contents($zip) . 'changed');
check(!clientVerify($root . '/tampered.zip', $data, $document, 'tampered'), 'Connect rejects a changed ZIP');
$wrongDoc = $document;
$wrongDoc['verificationMethod'][0]['publicKeyMultibase'] = $otherKey->encode_public();
check(!clientVerify($zip, $data, $wrongDoc, 'other-key'), 'Connect rejects an unrelated signing key');
$bad = json_decode($first);
$bad->releases[0]->artifacts->package[0]->signature = sodium_bin2base64(random_bytes(64), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
check(!clientVerify($zip, $bad, $document, 'bad-signature'), 'Connect rejects an incorrect signature');

$nextZip = fixtureZip($root, '0.3.4', $did);
generate('0.3.4', $nextZip, $root . '/next.json', $metadata);
$next = json_decode(file_get_contents($root . '/next.json'));
check(count($next->releases) === 2 && $next->releases[1] == $data->releases[0], 'next metadata preserves the previous stable release record');
generate('0.3.4', $nextZip, $root . '/replay.json', $metadata, $root . '/next.json');
check(file_get_contents($root . '/replay.json') === file_get_contents($root . '/next.json'), 'replay retains the canonical snapshot bytes');
generate('0.3.3', $zip, $root . '/bad.json', '-', '-', ['FAIR_VERIFICATION_KEY_PRIVATE' => ''], false);
generate('0.3.3', $zip, $root . '/bad.json', '-', '-', ['FAIR_VERIFICATION_KEY_PUBLIC' => $otherKey->encode_public()], false);
generate('0.3.3', $zip, $root . '/bad.json', '-', '-', ['FAIR_DID' => 'did:plc:bcdefghijklmnopqrstuvwxy2'], false);
generate('0.3.3', $root . '/missing.zip', $root . '/bad.json', '-', '-', [], false);
check(true, 'missing inputs and mismatched identity/key pair fail closed');
file_put_contents($nextZip, 'changed', FILE_APPEND);
generate('0.3.4', $nextZip, $root . '/bad.json', $metadata, $root . '/next.json', [], false);
check(true, 'changed ZIP cannot reuse an existing release snapshot');
echo "All FAIR compatibility checks passed.\n";
