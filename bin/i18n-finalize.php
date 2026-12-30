<?php

/**
 * Normalize generated catalog headers and permissions.
 *
 * Runs inside the project container through `wp eval-file`, so the file writes
 * stay coherent with the subsequent WP-CLI i18n commands on the Lerd mount.
 */

$dir = dirname(__DIR__) . '/languages';
$date = '2026-12-30 00:00+0000';

foreach (glob($dir . '/aauth-*.po') ?: [] as $file) {
    $content = file_get_contents($file);

    if (! is_string($content)) {
        continue;
    }

    $updated = preg_replace_callback(
        '/^"POT-Creation-Date: [^"]*\\\\n"$/m',
        static fn (): string => '"POT-Creation-Date: ' . $date . '\\n"',
        $content
    );
    $updated = preg_replace_callback(
        '/^"PO-Revision-Date: [^"]*\\\\n"$/m',
        static fn (): string => '"PO-Revision-Date: ' . $date . '\\n"',
        is_string($updated) ? $updated : $content
    );

    if (is_string($updated) && $updated !== $content) {
        file_put_contents($file, $updated);
    }
}

foreach (glob($dir . '/aauth*') ?: [] as $file) {
    if (is_file($file)) {
        chmod($file, 0644);
    }
}
