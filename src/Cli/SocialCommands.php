<?php

declare(strict_types=1);

namespace AAuth\Cli;

use AAuth\Plugin;
use AAuth\Social\SocialifyImporter;

final class SocialCommands
{
    public function __construct(private Plugin $plugin)
    {
    }

    /**
     * Inventory or import unambiguous Socialify links into aauth identities.
     *
     * ## OPTIONS
     *
     * [--apply]
     * : Write the imported links. Without this flag the command only reports.
     *
     * [--format=<format>]
     * : Output format: text or json.
     * ---
     * default: text
     * options:
     *   - text
     *   - json
     * ---
     *
     * @param array<int, string> $args
     * @param array<string, string> $assoc_args
     */
    public function migrate(array $args, array $assoc_args): void
    {
        $dryRun = ! isset($assoc_args['apply']);
        $importer = new SocialifyImporter($this->plugin->identities(), $this->plugin->providers());
        $scan = $importer->scanWordPress();
        $plan = $importer->plan($scan['entries']);
        $summary = $importer->apply($plan, $dryRun);

        $report = [
            'summary' => $summary,
            'config_present' => $scan['config_present'],
            'imported' => $plan['imported'],
            'skipped' => $plan['skipped'],
            'conflicts' => $plan['conflicts'],
        ];

        if (($assoc_args['format'] ?? 'text') === 'json') {
            \WP_CLI::line((string) wp_json_encode($report));

            return;
        }

        \WP_CLI::line(sprintf(
            '%s: imported=%d skipped=%d conflicts=%d config_present=%s',
            $dryRun ? 'dry-run' : 'applied',
            $summary['imported'],
            $summary['skipped'],
            $summary['conflicts'],
            $scan['config_present'] ? 'yes' : 'no'
        ));

        foreach ($plan['conflicts'] as $conflict) {
            \WP_CLI::line(sprintf(
                'conflict provider=%s subject=%s reason=%s users=%s',
                (string) $conflict['provider'],
                (string) $conflict['subject'],
                (string) $conflict['reason'],
                implode(',', array_map('strval', (array) ($conflict['user_ids'] ?? [])))
            ));
        }

        foreach ($plan['skipped'] as $skipped) {
            \WP_CLI::line(sprintf(
                'skipped provider=%s subject=%s user_id=%d reason=%s',
                (string) $skipped['provider'],
                (string) $skipped['subject'],
                (int) $skipped['user_id'],
                (string) $skipped['reason']
            ));
        }
    }
}
