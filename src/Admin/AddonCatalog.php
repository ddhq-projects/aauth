<?php

declare(strict_types=1);

namespace AAuth\Admin;

/** Local catalog only: rendering settings never contacts a store or repository. */
final class AddonCatalog
{
    /** @return list<array<string, mixed>> */
    public static function entries(): array
    {
        $defaults = [
            'jwt' => ['label' => __('AAuth JWT', 'aauth'), 'description' => __('JWT lifetimes, CORS origins and RSA key rotation.', 'aauth')],
            'github' => ['label' => __('AAuth GitHub', 'aauth'), 'description' => __('GitHub social login provider addon.', 'aauth')],
            'vk' => ['label' => __('AAuth VK', 'aauth'), 'description' => __('VK ID social login provider addon.', 'aauth')],
            'sber' => ['label' => __('AAuth Sber', 'aauth'), 'description' => __('Sber ID social login provider addon.', 'aauth')],
        ];

        foreach ($defaults as $id => &$entry) {
            $entry['id'] = $id;
        }
        unset($entry);

        $filtered = apply_filters('aauth/settings/addons', $defaults);
        $result = [];

        foreach (is_array($filtered) ? $filtered : $defaults as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $id = self::text($entry['id'] ?? '');
            if ($id === '' || isset($result[$id])) {
                continue;
            }

            $type = in_array($entry['type'] ?? '', ['free', 'paid'], true) ? $entry['type'] : '';
            $available = ($entry['availability'] ?? '') === 'available';
            $active = ! empty($entry['active']);
            $did = self::text($entry['did'] ?? '');
            $did = preg_match('/^did:plc:[a-z2-7]{24}$/D', $did) === 1 ? $did : '';
            $product = self::httpsUrl($entry['product_url'] ?? '');
            $releases = self::httpsUrl($entry['releases_url'] ?? '');
            $url = '';
            $label = '';
            $external = true;

            // Keep the installed addons' existing settings-link contract.
            if ($active && empty($entry['external'])) {
                $candidate = self::text($entry['url'] ?? '');
                $admin = admin_url();
                if (str_starts_with($candidate, $admin)) {
                    $url = $candidate;
                    $label = self::text($entry['link_label'] ?? __('Settings', 'aauth'));
                    $external = false;
                }
            }
            if ($url === '' && $available && $type !== '') {
                $url = $type === 'paid' ? $product : $releases;
                $label = $type === 'paid' ? __('Buy addon', 'aauth') : __('GitHub Releases', 'aauth');
            }

            $result[$id] = [
                'id' => $id,
                'label' => self::text($entry['label'] ?? $id),
                'description' => self::text($entry['description'] ?? ''),
                'region' => self::text($entry['region'] ?? ''),
                'type' => $type,
                'did' => $available && $type !== '' && ($type === 'paid' ? $product : $releases) !== '' ? $did : '',
                'product_url' => $product,
                'releases_url' => $releases,
                'availability' => $available ? 'available' : 'unavailable',
                'active' => $active,
                'url' => $url,
                'link_label' => $label,
                'external' => $external,
            ];
        }

        return array_values($result);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function httpsUrl(mixed $value): string
    {
        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return '';
        }

        $parts = parse_url($value);
        return ($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['pass']) ? $value : '';
    }
}
