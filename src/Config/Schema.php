<?php

declare(strict_types=1);

namespace AAuth\Config;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Schema validation messages are for developers, never rendered.

final class Schema
{
    /** @var array<string, array<string, mixed>> */
    private static array $registered = [];

    /**
     * Register addon schema definitions (for example RU providers). Keys must
     * be unique and definitions use the same shape as core entries.
     *
     * @param array<string, array<string, mixed>> $definitions
     */
    public static function register(array $definitions): void
    {
        $allowedTypes = ['bool', 'int', 'string', 'enum', 'url', 'rate', 'list'];

        foreach ($definitions as $key => $definition) {
            if (! is_string($key) || ! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
                throw new \InvalidArgumentException('Schema key must be an uppercase constant name.');
            }

            if (array_key_exists($key, self::all())) {
                throw new \InvalidArgumentException(sprintf('Schema key "%s" is already registered.', $key));
            }

            if (! is_array($definition) || ! array_key_exists('default', $definition)) {
                throw new \InvalidArgumentException(sprintf('Schema key "%s" requires a default.', $key));
            }

            $type = $definition['type'] ?? '';

            if (! in_array($type, $allowedTypes, true)) {
                throw new \InvalidArgumentException(sprintf('Schema key "%s" has an unsupported type.', $key));
            }

            if ($type === 'enum' && (! isset($definition['values']) || ! is_array($definition['values']))) {
                throw new \InvalidArgumentException(sprintf('Schema enum "%s" requires values.', $key));
            }

            if ($type === 'int' && (! isset($definition['min'], $definition['max']))) {
                throw new \InvalidArgumentException(sprintf('Schema int "%s" requires min and max.', $key));
            }

            self::$registered[$key] = $definition;
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function registered(): array
    {
        return self::$registered;
    }
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $schema = [
            'AAUTH_ENV' => [
                'default' => static function (): string {
                    if (defined('WP_ENVIRONMENT_TYPE')) {
                        return (string) WP_ENVIRONMENT_TYPE;
                    }

                    return defined('WP_ENV') ? (string) WP_ENV : 'production';
                },
                'type' => 'string',
            ],
            'AAUTH_MAGIC_LINK_ENABLED' => [
                'default' => false,
                'type' => 'bool',
            ],
            'AAUTH_MAGIC_LINK_TTL' => [
                'default' => 900,
                'type' => 'int',
                'min' => 300,
                'max' => HOUR_IN_SECONDS,
            ],
            'AAUTH_MAGIC_LINK_COOLDOWN' => [
                'default' => 60,
                'type' => 'int',
                'min' => 0,
                'max' => HOUR_IN_SECONDS,
            ],
            'AAUTH_MAGIC_LINK_RATE_LIMIT' => [
                'default' => '5/900',
                'type' => 'rate',
            ],
            'AAUTH_MAGIC_LINK_REDIRECT_URL' => [
                'default' => '',
                'type' => 'url',
            ],
            'AAUTH_MAGIC_LINK_ALLOWED_REDIRECTS' => [
                'default' => '',
                'type' => 'list',
            ],
            'AAUTH_MAGIC_LINK_REGISTER' => [
                'default' => false,
                'type' => 'bool',
            ],

        ];

        return array_merge($schema, self::social(), self::$registered);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function social(): array
    {
        $schema = [
            'AAUTH_MODE_IDP' => [
                'default' => false,
                'type' => 'bool',
            ],
            'AAUTH_ENABLED' => [
                'default' => true,
                'type' => 'bool',
            ],
            'AAUTH_AUTO_WP_LOGIN' => [
                'default' => true,
                'type' => 'bool',
            ],
            'AAUTH_AUTO_WC_LOGIN' => [
                'default' => true,
                'type' => 'bool',
            ],
            'AAUTH_AUTO_WC_ACCOUNT' => [
                'default' => true,
                'type' => 'bool',
            ],
            'AAUTH_SOCIAL_REGISTER_ALLOW' => [
                'default' => false,
                'type' => 'bool',
            ],
            'AAUTH_SOCIAL_REGISTER_ROLE' => [
                'default' => '',
                'type' => 'string',
            ],
            'AAUTH_RATE_LIMIT' => [
                'default' => '30/60',
                'type' => 'rate',
            ],
            'AAUTH_OPENID_ENABLED' => ['default' => false, 'type' => 'bool'],
            'AAUTH_OPENID_IDENTIFIER' => ['default' => '', 'type' => 'string'],
        ];

        $providers = [
            'GOOGLE' => ['scope' => ''],
            'YANDEX' => ['scope' => 'login:email login:info'],
            'APPLE' => [
                'scope' => 'name email',
                'client_secret' => false,
                'extra' => [
                    'TEAM_ID' => ['default' => '', 'type' => 'string'],
                    'KEY_ID' => ['default' => '', 'type' => 'string'],
                    'KEY_CONTENT' => ['default' => '', 'type' => 'string', 'secret' => true, 'multiline' => true],
                ],
            ],
            'WECHAT' => ['scope' => 'snsapi_login,snsapi_userinfo,scope.userInfo'],
        ];

        foreach ($providers as $provider => $options) {
            $prefix = 'AAUTH_' . $provider . '_';
            $schema[$prefix . 'ENABLED'] = ['default' => false, 'type' => 'bool'];
            $schema[$prefix . 'CLIENT_ID'] = ['default' => '', 'type' => 'string'];

            if (($options['client_secret'] ?? true) !== false) {
                $schema[$prefix . 'CLIENT_SECRET'] = ['default' => '', 'type' => 'string', 'secret' => true];
            }

            if (array_key_exists('scope', $options)) {
                $schema[$prefix . 'SCOPE'] = ['default' => $options['scope'], 'type' => 'string'];
            }

            foreach (($options['extra'] ?? []) as $suffix => $definition) {
                $schema[$prefix . $suffix] = $definition;
            }
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    public static function definition(string $key): array
    {
        return self::all()[$key] ?? [];
    }

    public static function cast(string $key, mixed $value): mixed
    {
        $definition = self::definition($key);

        if ($definition === []) {
            return null;
        }

        return match ($definition['type']) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false,
            'int' => self::integer($value, $definition),
            'enum' => in_array((string) $value, $definition['values'], true)
                ? (string) $value
                : self::defaultValue($definition),
            'url' => esc_url_raw((string) $value),
            'rate' => preg_match('/^\d+\/\d+$/', (string) $value) ? (string) $value : self::defaultValue($definition),
            'list' => self::list($value),
            default => is_scalar($value) ? trim((string) $value) : self::defaultValue($definition),
        };
    }

    public static function default(string $key): mixed
    {
        $definition = self::definition($key);

        return $definition === [] ? null : self::defaultValue($definition);
    }

    /**
     * @return list<string>
     */
    private static function list(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(',', (string) $value);
        $items = array_map(static fn (mixed $item): string => trim((string) $item), $items);

        return array_values(array_unique(array_filter($items, static fn (string $item): bool => $item !== '')));
    }

    /**
     * @param array<string, mixed> $definition
     */
    private static function integer(mixed $value, array $definition): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT);
        $number = $number === false ? (int) self::defaultValue($definition) : $number;

        return max((int) $definition['min'], min($number, (int) $definition['max']));
    }

    /**
     * @param array<string, mixed> $definition
     */
    private static function defaultValue(array $definition): mixed
    {
        return is_callable($definition['default']) ? ($definition['default'])() : $definition['default'];
    }
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
