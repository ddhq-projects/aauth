<?php

declare(strict_types=1);

namespace AAuth\Http;

use AAuth\Config\Config;

final class RateLimiter
{
    public function __construct(
        private Config $config,
        private string $configKey = 'AAUTH_RATE_LIMIT'
    ) {
    }

    public function isBlocked(string $login, ?string $ip): bool
    {
        $state = $this->state($login, $ip);

        return $state['blocked_until'] > time();
    }

    public function retryAfter(string $login, ?string $ip): int
    {
        return max(0, $this->state($login, $ip)['blocked_until'] - time());
    }

    public function failure(string $login, ?string $ip): void
    {
        $key = $this->key($login, $ip);
        $state = $this->state($login, $ip);
        [$limit, $window] = $this->limits();
        $now = time();

        if ($state['window_started'] + $window <= $now) {
            $state = ['attempts' => 0, 'window_started' => $now, 'blocked_until' => 0];
        }

        $state['attempts']++;

        if ($state['attempts'] >= $limit) {
            $state['blocked_until'] = $now + min($window * (2 ** min($state['attempts'] - $limit, 5)), HOUR_IN_SECONDS);
        }

        set_transient($key, $state, max($window, $state['blocked_until'] - $now, HOUR_IN_SECONDS));
    }

    public function success(string $login, ?string $ip): void
    {
        delete_transient($this->key($login, $ip));
    }

    /**
     * Counts one occurrence toward the window, regardless of outcome.
     * Same bookkeeping as {@see self::failure()}, under a name that fits
     * callers with no pass/fail signal to report (e.g. magic-link requests).
     */
    public function hit(string $identifier, ?string $ip): void
    {
        $this->failure($identifier, $ip);
    }

    /**
     * @return array{attempts: int, window_started: int, blocked_until: int}
     */
    private function state(string $login, ?string $ip): array
    {
        $state = get_transient($this->key($login, $ip));

        return is_array($state)
            ? array_merge(['attempts' => 0, 'window_started' => time(), 'blocked_until' => 0], $state)
            : ['attempts' => 0, 'window_started' => time(), 'blocked_until' => 0];
    }

    /** @return array{int, int} */
    private function limits(): array
    {
        [$limit, $window] = array_map('intval', explode('/', (string) $this->config->get($this->configKey)));

        return [max(1, $limit), max(1, $window)];
    }

    private function key(string $login, ?string $ip): string
    {
        return 'aauth_rate_' . hash('sha256', $this->configKey . "\0" . strtolower($login) . "\0" . ($ip ?? 'unknown'));
    }
}
