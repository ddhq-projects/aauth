#!/usr/bin/env php
<?php

/** Check the Beacon metadata contract against a locally verified production ZIP.
 * Signature verification remains the FAIR client's responsibility.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (count($argv) !== 5) {
    fwrite(STDERR, "Usage: php bin/verify-fair-release.php <metadata.json> <did> <version> <zip>\n");
    exit(1);
}
[, $metadata, $did, $version, $zip] = $argv;
$fail = static function (string $message): never {
    fwrite(STDERR, "FAIR: $message\n");
    exit(1);
};
if (! is_file($metadata) || ! is_file($zip)) {
    $fail('metadata JSON and production ZIP must exist');
}
if (preg_match('/^did:plc:[a-z2-7]{24}$/D', $did) !== 1 || preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?$/D', $version) !== 1) {
    $fail('a real PLC DID and release version are required');
}
$data = json_decode((string) file_get_contents($metadata), true);
if (! is_array($data) || ($data['id'] ?? '') !== $did || ($data['type'] ?? '') !== 'wp-plugin' || ($data['slug'] ?? '') !== 'aauth' || ($data['filename'] ?? '') !== 'aauth/aauth.php') {
    $fail('package identity, type, slug or filename does not match AAuth');
}
$matches = array_values(array_filter(is_array($data['releases'] ?? null) ? $data['releases'] : [], static fn ($entry) => is_array($entry) && ($entry['version'] ?? '') === $version));
if (count($matches) !== 1) {
    $fail('expected exactly one release for the requested version');
}
$artifacts = $matches[0]['artifacts']['package'] ?? [];
if (! is_array($artifacts) || count($artifacts) !== 1) {
    $fail('expected exactly one production package artifact');
}
$artifact = array_values($artifacts)[0];
$url = $artifact['url'] ?? '';
$expected = 'https://github.com/ddhq-projects/aauth/releases/download/' . $version . '/aauth-' . $version . '.zip';
if (! is_string($url) || ($url !== $expected && preg_match('~^https://api\.github\.com/repos/ddhq-projects/aauth/releases/assets/[1-9][0-9]*$~D', $url) !== 1)) {
    $fail('artifact must be a GitHub release asset, never a Source code ZIP');
}
if (($artifact['checksum'] ?? '') !== 'sha256:' . hash_file('sha256', $zip)) {
    $fail('artifact checksum does not match the production ZIP');
}
if (! is_string($artifact['signature'] ?? null) || $artifact['signature'] === '') {
    $fail('artifact signature is missing');
}
fwrite(STDOUT, "FAIR metadata matches production ZIP. Complete signature and update verification in FAIR Connect.\n");
