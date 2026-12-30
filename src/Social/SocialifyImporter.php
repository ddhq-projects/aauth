<?php

declare(strict_types=1);

namespace AAuth\Social;

/**
 * Repeatable inventory and import of legacy Socialify links. Only
 * unambiguous links for existing WordPress users are imported; email is
 * never used as a key and user IDs/roles are preserved.
 */
final class SocialifyImporter
{
    public const ALLOWED_PROVIDERS = ['google', 'github', 'yandex'];

    public function __construct(
        private IdentityStore $identities,
        private ProviderRegistry $providers
    ) {
    }

    /**
     * Read legacy usermeta from the current WordPress database.
     *
     * @return array{entries: list<array<string, mixed>>, config_present: bool}
     */
    public function scanWordPress(): array
    {
        $config = get_option('socialify_config', null);
        $entries = [];
        $users = get_users(['fields' => 'all', 'number' => -1]);

        foreach ($users as $user) {
            if (! $user instanceof \WP_User) {
                continue;
            }

            $meta = get_user_meta((int) $user->ID);

            if (! is_array($meta)) {
                continue;
            }

            foreach ($meta as $key => $values) {
                if (! preg_match('/^socialify_([a-z0-9_]+)_id_(.+)$/', (string) $key, $matches)) {
                    continue;
                }

                $provider = sanitize_key($matches[1]);
                $subject = (string) $matches[2];
                $mismatch = false;
                $profileKey = 'socialify_' . $provider;
                $rawProfile = $meta[$profileKey][0] ?? null;

                if (is_string($rawProfile) && $rawProfile !== '') {
                    $profile = maybe_unserialize($rawProfile);

                    if (is_array($profile) && isset($profile['identifier']) && (string) $profile['identifier'] !== $subject) {
                        $mismatch = true;
                    }
                }

                $entries[] = [
                    'user_id' => (int) $user->ID,
                    'provider' => $provider,
                    'subject' => $subject,
                    'mismatch' => $mismatch,
                ];
            }
        }

        return ['entries' => $entries, 'config_present' => is_array($config)];
    }

    /**
     * @param list<array{user_id: int, provider: string, subject: string, mismatch?: bool}> $entries
     * @return array{imported: list<array<string, mixed>>, skipped: list<array<string, mixed>>, conflicts: list<array<string, mixed>>}
     */
    public function plan(array $entries): array
    {
        $grouped = [];

        foreach ($entries as $entry) {
            $provider = sanitize_key((string) $entry['provider']);
            $subject = trim((string) $entry['subject']);
            $userId = (int) $entry['user_id'];
            $key = $provider . "\0" . $subject;
            $grouped[$key][] = [
                'user_id' => $userId,
                'provider' => $provider,
                'subject' => $subject,
                'mismatch' => (bool) ($entry['mismatch'] ?? false),
            ];
        }

        $plan = ['imported' => [], 'skipped' => [], 'conflicts' => []];

        foreach ($grouped as $group) {
            $first = $group[0];
            $providerId = $first['provider'];
            $subjects = [];

            foreach ($group as $row) {
                $subjects[(int) $row['user_id']] = true;
            }

            if (count($subjects) > 1) {
                $plan['conflicts'][] = [
                    'provider' => $providerId,
                    'subject' => $first['subject'],
                    'reason' => 'multiple_users',
                    'user_ids' => array_keys($subjects),
                ];
                continue;
            }

            if (in_array(true, array_column($group, 'mismatch'), true)) {
                $plan['conflicts'][] = [
                    'provider' => $providerId,
                    'subject' => $first['subject'],
                    'reason' => 'profile_index_mismatch',
                    'user_ids' => array_keys($subjects),
                ];
                continue;
            }

            if (! in_array($providerId, self::ALLOWED_PROVIDERS, true)) {
                $plan['skipped'][] = [
                    'provider' => $providerId,
                    'subject' => $first['subject'],
                    'user_id' => (int) $first['user_id'],
                    'reason' => 'provider_not_supported',
                ];
                continue;
            }

            $provider = $this->providers->get($providerId);

            if ($provider === null || ! $provider->isReady() || ! method_exists($provider, 'issuer')) {
                $plan['skipped'][] = [
                    'provider' => $providerId,
                    'subject' => $first['subject'],
                    'user_id' => (int) $first['user_id'],
                    'reason' => 'provider_not_configured',
                ];
                continue;
            }

            if ($first['subject'] === '') {
                $plan['skipped'][] = [
                    'provider' => $providerId,
                    'subject' => '',
                    'user_id' => (int) $first['user_id'],
                    'reason' => 'invalid_subject',
                ];
                continue;
            }

            $issuer = (string) $provider->issuer();
            $existing = $this->identities->find($providerId, $issuer, $first['subject']);

            if ($existing !== null) {
                if ((int) $existing['user_id'] === (int) $first['user_id']) {
                    $plan['skipped'][] = [
                        'provider' => $providerId,
                        'subject' => $first['subject'],
                        'user_id' => (int) $first['user_id'],
                        'reason' => 'already_imported',
                    ];
                } else {
                    $plan['conflicts'][] = [
                        'provider' => $providerId,
                        'subject' => $first['subject'],
                        'reason' => 'identity_bound_to_other_user',
                        'user_ids' => [(int) $first['user_id']],
                    ];
                }

                continue;
            }

            $plan['imported'][] = [
                'user_id' => (int) $first['user_id'],
                'provider' => $providerId,
                'issuer' => $issuer,
                'subject' => $first['subject'],
            ];
        }

        return $plan;
    }

    /**
     * @param array{imported: list<array<string, mixed>>, skipped: list<array<string, mixed>>, conflicts: list<array<string, mixed>>} $plan
     * @return array{imported: int, skipped: int, conflicts: int, dry_run: bool}
     */
    public function apply(array $plan, bool $dryRun): array
    {
        $imported = 0;

        if (! $dryRun) {
            foreach ($plan['imported'] as $row) {
                $profile = new Profile(
                    provider: (string) $row['provider'],
                    issuer: (string) $row['issuer'],
                    subject: (string) $row['subject'],
                    displayName: ''
                );
                $result = $this->identities->link((int) $row['user_id'], $profile, 'socialify');

                if (in_array($result['status'], ['linked', 'exists_same'], true)) {
                    $imported++;
                }
            }
        } else {
            $imported = count($plan['imported']);
        }

        return [
            'imported' => $imported,
            'skipped' => count($plan['skipped']),
            'conflicts' => count($plan['conflicts']),
            'dry_run' => $dryRun,
        ];
    }
}
