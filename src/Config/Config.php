<?php

declare(strict_types=1);

namespace AAuth\Config;

final class Config
{
    /** @var array<string, array{value: mixed, source: string}> */
    private array $resolved = [];

    /**
     * @return mixed
     */
    public function get(string $key): mixed
    {
        return $this->resolve($key)['value'];
    }

    public function source(string $key): string
    {
        return $this->resolve($key)['source'];
    }

    public function isDevelopment(): bool
    {
        return in_array(strtolower((string) $this->get('AAUTH_ENV')), ['development', 'local', 'testing'], true);
    }

    public function forget(): void
    {
        $this->resolved = [];
    }

    /**
     * @return array{value: mixed, source: string}
     */
    private function resolve(string $key): array
    {
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        if (Schema::definition($key) === []) {
            return $this->resolved[$key] = ['value' => null, 'source' => 'unknown'];
        }

        if (defined($key)) {
            return $this->store($key, constant($key), 'wp-config.php');
        }

        $environment = getenv($key);

        if ($environment !== false) {
            return $this->store($key, $environment, '.env');
        }

        if (isset($_ENV[$key])) {
            return $this->store($key, $_ENV[$key], '.env');
        }

        $fileValues = (new EnvLoader())->all();

        if (array_key_exists($key, $fileValues)) {
            return $this->store($key, $fileValues[$key], '.env');
        }

        $settings = get_option('aauth_settings', []);

        if (is_array($settings) && array_key_exists($key, $settings)) {
            return $this->store($key, $settings[$key], 'admin');
        }

        return $this->store($key, Schema::default($key), 'default');
    }

    /**
     * @return array{value: mixed, source: string}
     */
    private function store(string $key, mixed $value, string $source): array
    {
        return $this->resolved[$key] = [
            'value' => Schema::cast($key, $value),
            'source' => $source,
        ];
    }
}
