<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

/**
 * Minimal in-memory $wpdb covering the SQL shapes used by IdentityStore and
 * FlowStore. Recognizes each query by its fixed skeleton.
 */
final class FakeSocialWpdb
{
    public string $prefix = 'wp_';

    /** @var array<string, list<array<string, mixed>>> */
    public array $tables = [
        'aauth_social_flows' => [],
        'aauth_identities' => [],
    ];

    /** @var array<string, int> */
    private array $auto = [
        'aauth_social_flows' => 1,
        'aauth_identities' => 1,
    ];

    /** @var array<string, list<string>> */
    private array $uniqueColumns = [
        'aauth_social_flows' => ['flow_id', 'state_hash'],
        'aauth_identities' => ['identity_key'],
    ];

    /**
     * @param array<string, mixed> $data
     * @param list<string>|null $formats
     */
    public function insert(string $table, array $data, ?array $formats = null): int|false
    {
        $name = $this->name($table);

        foreach ($this->uniqueColumns[$name] ?? [] as $column) {
            foreach ($this->tables[$name] as $row) {
                if (($row[$column] ?? null) === $data[$column] && $data[$column] !== null) {
                    return false;
                }
            }
        }

        $data['id'] = $this->auto[$name]++;
        $this->tables[$name][] = $data;

        return 1;
    }

    public function prepare(string $query, mixed ...$args): string
    {
        $escaped = array_map(
            static fn (mixed $arg): string => is_int($arg) ? (string) $arg : "'" . addslashes((string) $arg) . "'",
            $args
        );

        return vsprintf(str_replace(['%d', '%s'], '%s', $query), $escaped);
    }

    /** @return array<string, mixed>|null */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Mirrors $wpdb's own method name.
    public function get_row(string $sql, string $output = ARRAY_A): ?array
    {
        if (preg_match("/SELECT \\* FROM \\S*aauth_social_flows WHERE state_hash = '([^']*)' AND consumed_at IS NULL AND expires_at > '([^']*)'/s", $sql, $m)) {
            foreach ($this->tables['aauth_social_flows'] as $row) {
                if ($row['state_hash'] === $m[1] && ($row['consumed_at'] ?? null) === null && $row['expires_at'] > $m[2]) {
                    return $row;
                }
            }
        }

        if (preg_match("/SELECT flow_id, handoff_user_id, code_challenge FROM \\S*aauth_social_flows WHERE handoff_hash = '([^']*)' AND handoff_consumed_at IS NULL AND handoff_expires_at > '([^']*)' AND consumed_at IS NOT NULL/s", $sql, $m)) {
            foreach ($this->tables['aauth_social_flows'] as $row) {
                if (($row['handoff_hash'] ?? null) === $m[1] && ($row['handoff_consumed_at'] ?? null) === null && ($row['handoff_expires_at'] ?? '') > $m[2] && ($row['consumed_at'] ?? null) !== null) {
                    return [
                        'flow_id' => $row['flow_id'],
                        'handoff_user_id' => $row['handoff_user_id'] ?? null,
                        'code_challenge' => $row['code_challenge'] ?? null,
                    ];
                }
            }
        }

        if (preg_match("/SELECT \\* FROM \\S*aauth_identities WHERE identity_key = '([^']*)'/s", $sql, $m)) {
            foreach ($this->tables['aauth_identities'] as $row) {
                if ($row['identity_key'] === $m[1]) {
                    return $row;
                }
            }
        }

        if (preg_match('/SELECT \\* FROM \\S*aauth_identities WHERE id = (\\d+) AND user_id = (\\d+)/s', $sql, $m)) {
            foreach ($this->tables['aauth_identities'] as $row) {
                if ((int) $row['id'] === (int) $m[1] && (int) $row['user_id'] === (int) $m[2]) {
                    return $row;
                }
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Mirrors $wpdb's own method name.
    public function get_results(string $sql, string $output = ARRAY_A): array
    {
        if (preg_match('/SELECT \\* FROM \\S*aauth_identities WHERE user_id = (\\d+) ORDER BY id ASC/s', $sql, $m)) {
            $rows = array_values(array_filter(
                $this->tables['aauth_identities'],
                static fn (array $row): bool => (int) $row['user_id'] === (int) $m[1]
            ));
            usort($rows, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);

            return $rows;
        }

        return [];
    }

    public function query(string $sql): int
    {
        if (preg_match("/UPDATE \\S*aauth_social_flows SET consumed_at = '([^']*)' WHERE flow_id = '([^']*)' AND consumed_at IS NULL AND expires_at > '([^']*)'/s", $sql, $m)) {
            return $this->updateFlows(
                static fn (array $row): bool => $row['flow_id'] === $m[2] && ($row['consumed_at'] ?? null) === null && $row['expires_at'] > $m[3],
                ['consumed_at' => $m[1]]
            );
        }

        if (preg_match("/UPDATE \\S*aauth_social_flows SET storage_json = '((?:[^'\\\\]|\\\\.)*)' WHERE flow_id = '([^']*)'/s", $sql, $m)) {
            return $this->updateFlows(
                static fn (array $row): bool => $row['flow_id'] === $m[2],
                ['storage_json' => stripslashes($m[1])]
            );
        }

        if (preg_match("/UPDATE \\S*aauth_social_flows SET handoff_hash = '([^']*)', handoff_user_id = (\\d+), handoff_expires_at = '([^']*)', handoff_consumed_at = NULL WHERE flow_id = '([^']*)' AND consumed_at IS NOT NULL/s", $sql, $m)) {
            return $this->updateFlows(
                static fn (array $row): bool => $row['flow_id'] === $m[4] && ($row['consumed_at'] ?? null) !== null,
                ['handoff_hash' => $m[1], 'handoff_user_id' => (int) $m[2], 'handoff_expires_at' => $m[3], 'handoff_consumed_at' => null]
            );
        }

        if (preg_match("/UPDATE \\S*aauth_social_flows SET handoff_consumed_at = '([^']*)' WHERE flow_id = '([^']*)' AND handoff_consumed_at IS NULL/s", $sql, $m)) {
            return $this->updateFlows(
                static fn (array $row): bool => $row['flow_id'] === $m[2] && ($row['handoff_consumed_at'] ?? null) === null,
                ['handoff_consumed_at' => $m[1]]
            );
        }

        if (preg_match("/DELETE FROM \\S*aauth_social_flows WHERE expires_at < '([^']*)' AND \\(handoff_expires_at IS NULL OR handoff_expires_at < '([^']*)'\\)/s", $sql, $m)) {
            $before = count($this->tables['aauth_social_flows']);
            $this->tables['aauth_social_flows'] = array_values(array_filter(
                $this->tables['aauth_social_flows'],
                static fn (array $row): bool => ! ($row['expires_at'] < $m[1] && (($row['handoff_expires_at'] ?? null) === null || $row['handoff_expires_at'] < $m[2]))
            ));

            return $before - count($this->tables['aauth_social_flows']);
        }

        if (preg_match('/DELETE FROM \\S*aauth_identities WHERE id = (\\d+) AND user_id = (\\d+)/s', $sql, $m)) {
            $before = count($this->tables['aauth_identities']);
            $this->tables['aauth_identities'] = array_values(array_filter(
                $this->tables['aauth_identities'],
                static fn (array $row): bool => ! ((int) $row['id'] === (int) $m[1] && (int) $row['user_id'] === (int) $m[2])
            ));

            return $before - count($this->tables['aauth_identities']);
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test failure detail, never rendered.
        throw new \RuntimeException('Unsupported query in FakeSocialWpdb: ' . $sql);
    }

    /**
     * @param callable(array<string, mixed>): bool $matches
     * @param array<string, mixed> $changes
     */
    private function updateFlows(callable $matches, array $changes): int
    {
        $affected = 0;

        foreach ($this->tables['aauth_social_flows'] as &$row) {
            if ($matches($row)) {
                foreach ($changes as $key => $value) {
                    $row[$key] = $value;
                }
                $affected++;
            }
        }
        unset($row);

        return $affected;
    }

    private function name(string $table): string
    {
        return preg_replace('/^' . preg_quote($this->prefix, '/') . '/', '', $table) ?? $table;
    }
}
