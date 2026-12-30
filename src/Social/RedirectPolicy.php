<?php

declare(strict_types=1);

namespace AAuth\Social;

final class RedirectPolicy
{
    public static function allow(string $requested): string
    {
        $requested = trim($requested);

        if ($requested === '') {
            return '';
        }

        if (str_starts_with($requested, '/') && ! str_starts_with($requested, '//')) {
            $requested = home_url($requested);
        }

        $home = self::parts(home_url('/'));
        $target = self::parts($requested);

        if ($home === null || $target === null) {
            return '';
        }

        if ($target['scheme'] !== $home['scheme'] || $target['host'] !== $home['host']) {
            return '';
        }

        if ($target['port'] !== $home['port']) {
            return '';
        }

        if ($target['auth'] || ! str_starts_with($target['path'], $home['path'])) {
            return '';
        }

        return $requested;
    }

    public static function currentUrl(): string
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';

        if ($uri === '' || ! str_starts_with($uri, '/') || str_starts_with($uri, '//')) {
            return '';
        }

        $home = self::parts(home_url('/'));

        if ($home === null) {
            return '';
        }

        $port = $home['port'] !== null ? ':' . $home['port'] : '';

        return self::allow($home['scheme'] . '://' . $home['host'] . $port . $uri);
    }

    /**
     * @return array{scheme: string, host: string, port: int|null, path: string, auth: bool}|null
     */
    private static function parts(string $url): ?array
    {
        $parts = wp_parse_url($url);

        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);

        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        return [
            'scheme' => $scheme,
            'host' => strtolower((string) $parts['host']),
            'port' => isset($parts['port']) ? (int) $parts['port'] : null,
            'path' => isset($parts['path']) && $parts['path'] !== '' ? (string) $parts['path'] : '/',
            'auth' => isset($parts['user']) || isset($parts['pass']),
        ];
    }
}
