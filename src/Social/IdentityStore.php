<?php

declare(strict_types=1);

namespace AAuth\Social;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Every value is bound with $wpdb->prepare(); WP prefixes make table identifiers non-bindable.

final class IdentityStore
{
    /**
     * Link a provider identity to a user. The unique identity_key index makes
     * a race between two callbacks safe: the loser re-reads the winning row.
     *
     * @return array{status: string, identity?: array<string, mixed>}
     */
    public function link(int $userId, Profile $profile, string $source = 'social'): array
    {
        global $wpdb;

        $key = $profile->canonicalKey();
        $existing = $this->findByIdentityKey($key);

        if ($existing !== null) {
            return $this->existingResult($existing, $userId);
        }

        $now = current_time('mysql', true);
        $inserted = $wpdb->insert(
            $this->table(),
            [
                'user_id' => $userId,
                'provider' => $profile->provider,
                'issuer' => $profile->issuer,
                'subject' => $profile->subject,
                'identity_key' => $key,
                'display_name' => $profile->displayName,
                'avatar_url' => $profile->avatarUrl,
                'source' => sanitize_key($source),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if ($inserted !== 1) {
            $existing = $this->findByIdentityKey($key);

            if ($existing === null) {
                throw new \RuntimeException('Unable to persist the social identity.');
            }

            return $this->existingResult($existing, $userId);
        }

        return ['status' => 'linked'];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $provider, string $issuer, string $subject): ?array
    {
        return $this->findByIdentityKey(hash('sha256', $provider . "\0" . $issuer . "\0" . $subject));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByIdentityKey(string $key): ?array
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE identity_key = %s LIMIT 1", $key);
        $row = $wpdb->get_row($sql, ARRAY_A);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $userId, int $id): ?array
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND user_id = %d LIMIT 1", $id, $userId);
        $row = $wpdb->get_row($sql, ARRAY_A);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $userId): array
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE user_id = %d ORDER BY id ASC", $userId);
        $rows = $wpdb->get_results($sql, ARRAY_A);

        return is_array($rows) ? array_map(fn (array $row): array => $this->hydrate($row), $rows) : [];
    }

    public function deleteForUser(int $userId, int $id): bool
    {
        global $wpdb;

        $table = $this->table();
        $sql = $wpdb->prepare("DELETE FROM {$table} WHERE id = %d AND user_id = %d", $id, $userId);

        return (int) $wpdb->query($sql) === 1;
    }

    public function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'aauth_identities';
    }

    /**
     * @param array<string, mixed> $existing
     * @return array{status: string, identity: array<string, mixed>}
     */
    private function existingResult(array $existing, int $userId): array
    {
        return [
            'status' => (int) $existing['user_id'] === $userId ? 'exists_same' : 'conflict',
            'identity' => $existing,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];

        return $row;
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
