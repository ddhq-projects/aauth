<?php

declare(strict_types=1);

namespace AAuth\MagicLink;

use AAuth\Config\Config;
use AAuth\Support\Id;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Every value is bound with $wpdb->prepare(); WP prefixes make table identifiers non-bindable.

final class MagicLinkStore
{
    public function __construct(private Config $config)
    {
    }

    /**
     * @param array{ua_hash?: string, ip?: string} $context
     * @return array{token: string, expires_at: int}
     */
    public function issue(int $userId, ?string $redirectTo, array $context = []): array
    {
        global $wpdb;

        $token = Id::base64UrlEncode(random_bytes(32));
        $expiresAt = time() + (int) $this->config->get('AAUTH_MAGIC_LINK_TTL');

        $inserted = $wpdb->insert(
            $this->table(),
            [
                'user_id' => $userId,
                'token_hash' => hash('sha256', $token),
                'purpose' => 'login',
                'redirect_to' => $redirectTo,
                'ua_hash' => $context['ua_hash'] ?? null,
                'ip' => $context['ip'] ?? null,
                'created_at' => current_time('mysql', true),
                'expires_at' => gmdate('Y-m-d H:i:s', $expiresAt),
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if ($inserted !== 1) {
            throw new \RuntimeException('Unable to persist the magic link token.');
        }

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    /**
     * @return array{status: string, user_id?: int, redirect_to?: string|null}
     */
    public function consume(string $token): array
    {
        global $wpdb;

        $hash = hash('sha256', $token);
        $table = $this->table();
        $now = current_time('mysql', true);

        $sql = $wpdb->prepare(
            "UPDATE {$table} SET consumed_at = %s WHERE token_hash = %s AND consumed_at IS NULL AND expires_at > %s",
            $now,
            $hash,
            $now
        );

        if ($wpdb->query($sql) !== 1) {
            return ['status' => 'invalid'];
        }

        $sql = $wpdb->prepare("SELECT user_id, redirect_to FROM {$table} WHERE token_hash = %s LIMIT 1", $hash);
        $row = $wpdb->get_row($sql, ARRAY_A);

        if (! is_array($row)) {
            return ['status' => 'invalid'];
        }

        $userId = (int) $row['user_id'];
        $this->invalidateAllForUser($userId);

        return [
            'status' => 'ok',
            'user_id' => $userId,
            'redirect_to' => $row['redirect_to'] !== null ? (string) $row['redirect_to'] : null,
        ];
    }

    public function invalidateAllForUser(int $userId): void
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare(
            "UPDATE {$table} SET consumed_at = %s WHERE user_id = %d AND consumed_at IS NULL",
            current_time('mysql', true),
            $userId
        );
        $wpdb->query($sql);
    }

    public function cleanup(): void
    {
        $this->pruneNow();
    }

    public function pruneNow(): int
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare(
            "DELETE FROM {$table} WHERE expires_at < %s OR consumed_at IS NOT NULL",
            current_time('mysql', true)
        );

        return (int) $wpdb->query($sql);
    }

    public function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'aauth_magic_links';
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
