<?php

declare(strict_types=1);

namespace AAuth\Social;

use AAuth\Support\Id;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Every value is bound with $wpdb->prepare(); WP prefixes make table identifiers non-bindable.

final class FlowStore
{
    public const TTL = 600;
    public const HANDOFF_TTL = 60;

    /**
     * @param array{
     *   provider: string,
     *   intent: string,
     *   delivery: string,
     *   redirect_to: string,
     *   user_id?: int|null,
     *   browser_hash?: string|null,
     *   code_challenge?: string|null
     * } $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        global $wpdb;

        $flowId = Id::random(24);
        $state = Id::base64UrlEncode(random_bytes(32));
        $now = current_time('mysql', true);
        $expiresAt = time() + self::TTL;

        $inserted = $wpdb->insert(
            $this->table(),
            [
                'flow_id' => $flowId,
                'provider' => $data['provider'],
                'intent' => $data['intent'],
                'delivery' => $data['delivery'],
                'state_hash' => hash('sha256', $state),
                'redirect_to' => $data['redirect_to'],
                'user_id' => $data['user_id'] ?? null,
                'browser_hash' => $data['browser_hash'] ?? null,
                'code_challenge' => $data['code_challenge'] ?? null,
                'storage_json' => wp_json_encode([]),
                'created_at' => $now,
                'expires_at' => gmdate('Y-m-d H:i:s', $expiresAt),
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s']
        );

        if ($inserted !== 1) {
            throw new \RuntimeException('Unable to persist the social login flow.');
        }

        return [
            'flow_id' => $flowId,
            'provider' => $data['provider'],
            'intent' => $data['intent'],
            'delivery' => $data['delivery'],
            'state' => $state,
            'redirect_to' => $data['redirect_to'],
            'user_id' => $data['user_id'] ?? null,
            'browser_hash' => $data['browser_hash'] ?? null,
            'code_challenge' => $data['code_challenge'] ?? null,
            'storage' => [],
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Find an unexpired, unconsumed flow by its plain state value.
     *
     * @return array<string, mixed>|null
     */
    public function findOpenByState(string $state): ?array
    {
        global $wpdb;

        if ($state === '') {
            return null;
        }

        $table = $this->table();
        $sql = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE state_hash = %s AND consumed_at IS NULL AND expires_at > %s LIMIT 1",
            hash('sha256', $state),
            gmdate('Y-m-d H:i:s', time())
        );
        $row = $wpdb->get_row($sql, ARRAY_A);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Atomically consume a flow. Returns false when it was already consumed.
     */
    public function consume(string $flowId): bool
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare(
            "UPDATE {$table} SET consumed_at = %s WHERE flow_id = %s AND consumed_at IS NULL AND expires_at > %s",
            gmdate('Y-m-d H:i:s', time()),
            $flowId,
            gmdate('Y-m-d H:i:s', time())
        );

        return $wpdb->query($sql) === 1;
    }

    /**
     * @param array<string, mixed> $storage
     */
    public function updateStorage(string $flowId, array $storage): void
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare(
            "UPDATE {$table} SET storage_json = %s WHERE flow_id = %s",
            wp_json_encode($storage),
            $flowId
        );
        $wpdb->query($sql);
    }

    public function attachHandoff(string $flowId, int $userId): ?string
    {
        global $wpdb;

        $handoff = Id::base64UrlEncode(random_bytes(32));
        $table = $this->table();
        $expiresAt = gmdate('Y-m-d H:i:s', time() + self::HANDOFF_TTL);
        $sql = $wpdb->prepare(
            "UPDATE {$table} SET handoff_hash = %s, handoff_user_id = %d, handoff_expires_at = %s, handoff_consumed_at = NULL WHERE flow_id = %s AND consumed_at IS NOT NULL",
            hash('sha256', $handoff),
            $userId,
            $expiresAt,
            $flowId
        );

        return $wpdb->query($sql) === 1 ? $handoff : null;
    }

    /**
     * Spend a one-time handoff bound to the client verifier. Returns the user ID.
     */
    public function redeemHandoff(string $handoff, string $verifier): ?int
    {
        global $wpdb;

        if ($handoff === '' || $verifier === '') {
            return null;
        }

        $table = $this->table();
        $now = gmdate('Y-m-d H:i:s', time());
        $sql = $wpdb->prepare(
            "SELECT flow_id, handoff_user_id, code_challenge FROM {$table} WHERE handoff_hash = %s AND handoff_consumed_at IS NULL AND handoff_expires_at > %s AND consumed_at IS NOT NULL LIMIT 1",
            hash('sha256', $handoff),
            $now
        );
        $row = $wpdb->get_row($sql, ARRAY_A);

        if (! is_array($row) || (int) $row['handoff_user_id'] <= 0) {
            return null;
        }

        $challenge = Id::base64UrlEncode(hash('sha256', $verifier, true));

        if ($row['code_challenge'] === null || ! hash_equals((string) $row['code_challenge'], $challenge)) {
            return null;
        }

        $sql = $wpdb->prepare(
            "UPDATE {$table} SET handoff_consumed_at = %s WHERE flow_id = %s AND handoff_consumed_at IS NULL",
            $now,
            (string) $row['flow_id']
        );

        if ($wpdb->query($sql) !== 1) {
            return null;
        }

        return (int) $row['handoff_user_id'];
    }

    public function cleanup(): void
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare("DELETE FROM {$table} WHERE expires_at < %s AND (handoff_expires_at IS NULL OR handoff_expires_at < %s)", gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS), gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS));
        $wpdb->query($sql);
    }

    public function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'aauth_social_flows';
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $storage = is_string($row['storage_json'] ?? null) ? json_decode($row['storage_json'], true) : [];

        $row['storage'] = is_array($storage) ? $storage : [];
        $row['user_id'] = $row['user_id'] !== null ? (int) $row['user_id'] : null;

        return $row;
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
