<?php

declare(strict_types=1);

namespace AAuth\Support;

final class AuditLog
{
    /**
     * @param array<string, mixed> $meta
     */
    public function record(string $event, ?int $userId = null, array $meta = []): void
    {
        global $wpdb;

        $wpdb->insert(
            $this->table(),
            [
                'event' => sanitize_key($event),
                'user_id' => $userId,
                'actor_ip' => $this->ipAddress(),
                'meta_json' => wp_json_encode($this->redact($meta)),
                'created_at' => current_time('mysql', true),
            ],
            ['%s', '%d', '%s', '%s', '%s']
        );
    }

    public function cleanup(): void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived only from the WP prefix; cutoff is prepared.
        $wpdb->query($wpdb->prepare('DELETE FROM ' . $this->table() . ' WHERE created_at < %s', gmdate('Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS)));
    }

    public function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'aauth_audit';
    }

    public function ipAddress(): ?string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    /**
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function redact(array $meta): array
    {
        foreach ($meta as $key => $value) {
            if (preg_match('/token|password|secret|key/i', (string) $key)) {
                $meta[$key] = '[redacted]';
                continue;
            }

            if (is_array($value)) {
                $meta[$key] = $this->redact($value);
            }
        }

        return $meta;
    }
}
