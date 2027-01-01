#!/usr/bin/env php
<?php

/** Write a real Beacon-issued PLC DID before committing and tagging a release. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$did = $argv[1] ?? '';
$file = $argv[2] ?? dirname(__DIR__) . '/aauth.php';
if (count($argv) > 3 || preg_match('/^did:plc:[a-z2-7]{24}$/D', $did) !== 1) {
    fwrite(STDERR, "Usage: php bin/set-plugin-id.php <real-did:plc:…> [plugin.php]\n");
    exit(1);
}
$source = is_file($file) ? file_get_contents($file) : false;
if (! is_string($source) || preg_match('/\/\*\*.*?\*\//s', $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
    fwrite(STDERR, "Cannot read plugin header.\n");
    exit(1);
}
[$header, $offset] = $match[0];
if (! preg_match('/^ \* Plugin Name: /m', $header)) {
    fwrite(STDERR, "Plugin Name header missing.\n");
    exit(1);
}
if (preg_match('/^ \* Plugin ID: (.+)$/m', $header, $existing)) {
    if (trim($existing[1]) !== $did) {
        fwrite(STDERR, "Refusing to replace an existing Plugin ID; DID migration must be explicit.\n");
        exit(1);
    }
    fwrite(STDOUT, "Plugin ID already matches; unchanged.\n");
    exit(0);
}
$updated = preg_replace('/^( \* Plugin Name: .+)$/m', '$1' . "\n * Plugin ID: " . $did, $header, 1);
$output = substr_replace($source, (string) $updated, $offset, strlen($header));
if (file_put_contents($file, $output, LOCK_EX) !== strlen($output)) {
    fwrite(STDERR, "Could not write plugin header.\n");
    exit(1);
}
fwrite(STDOUT, "Plugin ID written. Commit it before building a new release.\n");
