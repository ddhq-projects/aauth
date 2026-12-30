<?php

declare(strict_types=1);

namespace AAuth\Config;

final class EnvLoader
{
    /** @var array<string, string>|null */
    private static ?array $values = null;

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        if (self::$values !== null) {
            return self::$values;
        }

        $paths = [];

        if (defined('AAUTH_ENV_PATH') && AAUTH_ENV_PATH !== '') {
            $paths[] = (string) AAUTH_ENV_PATH;
        }

        if (defined('ABSPATH')) {
            $paths[] = ABSPATH . '.env';
            $paths[] = dirname(ABSPATH) . '/.env';
            $paths[] = dirname(dirname(ABSPATH)) . '/.env';
        }

        $values = [];

        foreach (array_unique($paths) as $path) {
            if (! is_readable($path)) {
                continue;
            }

            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $parsed = $this->parseLine($line);

                if ($parsed !== null) {
                    [$key, $value] = $parsed;
                    $values[$key] = $value;
                }
            }
        }

        self::$values = $values;

        return self::$values;
    }

    /**
     * @return array{string, string}|null
     */
    private function parseLine(string $line): ?array
    {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            return null;
        }

        $line = preg_replace('/^export\s+/', '', $line) ?? $line;

        if (! preg_match('/^([A-Z][A-Z0-9_]*)\s*=\s*(.*)$/', $line, $matches)) {
            return null;
        }

        $value = trim($matches[2]);

        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
            $value = substr($value, 1, -1);
        } else {
            $value = preg_replace('/\s+#.*$/', '', $value) ?? $value;
        }

        return [$matches[1], $value];
    }
}
