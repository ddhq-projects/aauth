#!/usr/bin/env php
<?php

/** Adapt pinned Pulse services to a verified production ZIP; never publish or rebuild it. */
declare(strict_types=1);

use FAIR\DID\Crypto\DidCodec;
use FAIR\DID\Keys\EdDsaKey;
use FAIR\WordPress\DID\Parsers\PluginHeaderParser;
use FairPulse\Services\ArtifactSigningService;
use FairPulse\Services\MetadataGenerationService;

function fairRequire(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function fairDocument(string $file, string $did): stdClass
{
    $document = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
    fairRequire($document instanceof stdClass && ($document->id ?? '') === $did, 'Metadata DID mismatch.');
    fairRequire(($document->type ?? '') === 'wp-plugin' && ($document->slug ?? '') === 'aauth'
        && ($document->filename ?? '') === 'aauth/aauth.php', 'Metadata package identity mismatch.');
    fairRequire(is_array($document->releases ?? null) && $document->releases !== [], 'Metadata has no releases.');
    $seen = [];
    foreach ($document->releases as $release) {
        fairRequire($release instanceof stdClass && is_string($release->version ?? null)
            && preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?$/D', $release->version) === 1
            && !isset($seen[$release->version]), 'Invalid or duplicate historical release.');
        $seen[$release->version] = true;
    }
    return $document;
}

try {
    fairRequire($argc === 7, 'Usage: generate-fair-release.php <version> <zip> <output> <previous.json|-> <replay.json|-> <did-document.json>');
    [, $version, $zipFile, $output, $previousFile, $replayFile, $didFile] = $argv;
    $did = getenv('FAIR_DID') ?: '';
    fairRequire(preg_match('/^did:plc:[a-z2-7]{24}$/D', $did) === 1, 'FAIR_DID is required.');
    fairRequire(preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?$/D', $version) === 1, 'Invalid release version.');
    fairRequire(basename($zipFile) === "aauth-$version.zip" && is_file($zipFile), 'Production ZIP is required.');
    $pulse = getenv('FAIR_PULSE_PATH') ?: '';
    fairRequire(is_file($pulse . '/vendor/autoload.php'), 'Install the pinned FAIR Pulse dependencies first.');
    require_once $pulse . '/vendor/autoload.php';

    $private = getenv('FAIR_VERIFICATION_KEY_PRIVATE') ?: '';
    $public = getenv('FAIR_VERIFICATION_KEY_PUBLIC') ?: '';
    fairRequire($private !== '' && $public !== '', 'FAIR verification keys are required.');
    try {
        $derived = EdDsaKey::from_private($private)->encode_public();
    } catch (Throwable) {
        throw new RuntimeException('Invalid FAIR signing key configuration.');
    }
    fairRequire(hash_equals($public, $derived), 'FAIR verification key pair does not match.');
    $didDoc = json_decode((string) file_get_contents($didFile), true, 512, JSON_THROW_ON_ERROR);
    fairRequire(($didDoc['id'] ?? '') === $did, 'Resolved DID document does not match FAIR_DID.');
    $repo = 'https://github.com/ddhq-projects/aauth';
    $endpoint = $repo . '/releases/latest/download/fair-metadata.json';
    fairRequire(count(array_filter($didDoc['service'] ?? [], static fn ($s) =>
        ($s['type'] ?? '') === 'FairPackageManagementRepo' && ($s['serviceEndpoint'] ?? '') === $endpoint)) > 0,
        'DID document points to a different metadata endpoint.');
    fairRequire(count(array_filter($didDoc['verificationMethod'] ?? [], static fn ($m) =>
        ($m['type'] ?? '') === 'Multikey' && str_starts_with($m['id'] ?? '', $did . '#fair_')
        && ($m['publicKeyMultibase'] ?? '') === $public)) > 0, 'Signing key is not authorized by the DID document.');

    $archive = new ZipArchive();
    fairRequire($archive->open($zipFile) === true, 'Cannot open production ZIP.');
    $header = $archive->getFromName('aauth/aauth.php');
    $readme = $archive->getFromName('aauth/readme.txt');
    $archive->close();
    fairRequire(is_string($header), 'Production ZIP has no aauth/aauth.php.');
    // Parse only the packaged header; do not execute the plugin or extract arbitrary paths.
    $headers = (new PluginHeaderParser())->parse_content($header);
    fairRequire(($headers['plugin_id'] ?? '') === $did && ($headers['version'] ?? '') === $version,
        'Packaged Plugin ID or version does not match the release.');
    fairRequire(preg_match("/define\('AAUTH_VERSION',\s*'" . preg_quote($version, '/') . "'\)/", $header) === 1,
        'Packaged AAUTH_VERSION does not match the release.');
    fairRequire(!empty($headers['requires_php']) && !empty($headers['requires_at_least']), 'Packaged platform requirements are missing.');
    fairRequire(!empty($headers['license']) && !empty($headers['author']), 'Packaged license or author is missing.');
    $timestamp = getenv('SOURCE_DATE_EPOCH') ?: '';
    fairRequire(ctype_digit($timestamp), 'SOURCE_DATE_EPOCH must be the release commit timestamp.');

    $temp = sys_get_temp_dir() . '/aauth-fair-' . bin2hex(random_bytes(8));
    fairRequire(mkdir($temp . '/aauth', 0700, true), 'Cannot create metadata workspace.');
    try {
        file_put_contents($temp . '/aauth/aauth.php', $header);
        if (is_string($readme)) {
            file_put_contents($temp . '/aauth/readme.txt', $readme);
        }
        $signed = (new ArtifactSigningService())->sign($private, $zipFile);
        $metadata = (new MetadataGenerationService())->generate(
            $did, $version, $signed->checksum, $signed->signature, $zipFile, $repo, $temp . '/aauth'
        );
    } finally {
        @unlink($temp . '/aauth/readme.txt');
        @unlink($temp . '/aauth/aauth.php');
        @rmdir($temp . '/aauth');
        @rmdir($temp);
    }
    $metadata['last_updated'] = gmdate('Y-m-d\TH:i:s\Z', (int) $timestamp);
    $metadata['security'] = [['url' => $repo . '/security']];
    $metadata['description'] = $headers['description'] ?? $metadata['name'];
    $metadata['releases'][0]['requires'] = [
        'env:php' => '>=' . $headers['requires_php'],
        'env:wp' => '>=' . $headers['requires_at_least'],
    ];
    // Connect expects lang on artifacts; Pulse's minimal schema does not include it.
    $metadata['releases'][0]['artifacts']['package'][0]['lang'] = 'en';
    $newRelease = json_decode(json_encode($metadata['releases'][0], JSON_THROW_ON_ERROR));
    $previous = $previousFile === '-' ? null : fairDocument($previousFile, $did);
    $records = [];
    foreach ($previous->releases ?? [] as $release) {
        fairRequire(!str_contains($release->version, '-') && version_compare($release->version, $version, '<'),
            'Historical stable versions must precede the new release.');
        $records[$release->version] = $release;
    }
    if ($replayFile !== '-') {
        $replay = fairDocument($replayFile, $did);
        $replayed = [];
        foreach ($replay->releases as $release) {
            $replayed[$release->version] = $release;
        }
        fairRequire(isset($replayed[$version]) && $replayed[$version] == $newRelease,
            'Existing FAIR release record differs; use a new version.');
        foreach ($records as $oldVersion => $release) {
            fairRequire(isset($replayed[$oldVersion]) && $replayed[$oldVersion] == $release,
                'Existing metadata lost or changed historical releases.');
        }
        fairRequire(copy($replayFile, $output), 'Cannot retain canonical metadata snapshot.');
    } else {
        $records[$version] = $newRelease;
        uksort($records, static fn ($a, $b) => version_compare($b, $a));
        $metadata['releases'] = array_values($records);
        $bytes = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        fairRequire(file_put_contents($output, $bytes) === strlen($bytes), 'Cannot write FAIR metadata.');
    }
    // Verify the exact Pulse signature using the established Sodium API used by WordPress.
    $key = DidCodec::from_multibase_key($public);
    fairRequire($key['codec'] === DidCodec::MULTICODEC_ED25519_PUB, 'An Ed25519 verification key is required.');
    $sig = sodium_base642bin($signed->signature, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    fairRequire(sodium_crypto_sign_verify_detached($sig, hash_file('sha384', $zipFile, true), $key['key']),
        'Pulse signature does not verify with the WordPress signature format.');
    fwrite(STDOUT, "FAIR metadata and ZIP signature verified.\n");
} catch (Throwable $error) {
    // No stack trace or library input values: the process has access to a private key.
    $message = $error instanceof RuntimeException ? $error->getMessage() : 'FAIR metadata generation failed.';
    fwrite(STDERR, "FAIR: $message\n");
    exit(1);
}
