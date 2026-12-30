<?php

declare(strict_types=1);

namespace AAuth\Tests\MagicLink;

/**
 * A hand-rolled $wpdb double covering only the query shapes MagicLinkStore
 * issues. Recognizes each query by its fixed SQL skeleton rather than
 * executing arbitrary SQL, since there is no real database in a plain
 * PHPUnit run.
 */
final class FakeWpdb
{
    public string $prefix = 'wp_';

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    private int $nextId = 1;

    /**
     * @param array<string, mixed> $data
     * @param list<string> $formats
     */
    public function insert(string $table, array $data, array $formats): int
    {
        $data['id'] = $this->nextId++;
        $this->rows[] = $data;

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

    public function query(string $sql): int
    {
        if (preg_match("/UPDATE .* SET consumed_at = '([^']*)' WHERE token_hash = '([^']*)' AND consumed_at IS NULL AND expires_at > '([^']*)'/s", $sql, $m)) {
            $affected = 0;

            foreach ($this->rows as &$row) {
                if ($row['token_hash'] === $m[2] && ($row['consumed_at'] ?? null) === null && $row['expires_at'] > $m[3]) {
                    $row['consumed_at'] = $m[1];
                    $affected++;
                }
            }

            return $affected;
        }

        if (preg_match("/UPDATE .* SET consumed_at = '([^']*)' WHERE user_id = (\d+) AND consumed_at IS NULL/s", $sql, $m)) {
            $affected = 0;

            foreach ($this->rows as &$row) {
                if ((int) $row['user_id'] === (int) $m[2] && ($row['consumed_at'] ?? null) === null) {
                    $row['consumed_at'] = $m[1];
                    $affected++;
                }
            }

            return $affected;
        }

        if (preg_match("/DELETE FROM .* WHERE expires_at < '([^']*)' OR consumed_at IS NOT NULL/s", $sql, $m)) {
            $before = count($this->rows);
            $this->rows = array_values(array_filter(
                $this->rows,
                static fn (array $row): bool => ! ($row['expires_at'] < $m[1] || ($row['consumed_at'] ?? null) !== null)
            ));

            return $before - count($this->rows);
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message for test failures, never rendered.
        throw new \RuntimeException('Unsupported query in FakeWpdb: ' . $sql);
    }

    /**
     * @return array<string, mixed>|null
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Mirrors $wpdb's own method name.
    public function get_row(string $sql, string $output = ARRAY_A): ?array
    {
        if (preg_match("/SELECT user_id, redirect_to FROM .* WHERE token_hash = '([^']*)'/s", $sql, $m)) {
            foreach ($this->rows as $row) {
                if ($row['token_hash'] === $m[1]) {
                    return ['user_id' => $row['user_id'], 'redirect_to' => $row['redirect_to']];
                }
            }
        }

        return null;
    }
}
