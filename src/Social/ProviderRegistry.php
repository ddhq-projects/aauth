<?php

declare(strict_types=1);

namespace AAuth\Social;

use InvalidArgumentException;

final class ProviderRegistry
{
    /** @var array<string, ProviderInterface> */
    private array $providers = [];

    public function register(ProviderInterface $provider): void
    {
        $id = strtolower(trim($provider->id()));

        if ($id === '' || ! preg_match('/^[a-z0-9-]+$/', $id)) {
            throw new InvalidArgumentException('Provider ID must be a non-empty lowercase slug.');
        }

        if ($id !== $provider->id()) {
            throw new InvalidArgumentException('Provider ID must already be lowercase.');
        }

        if (isset($this->providers[$id])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message for developers, never rendered.
            throw new InvalidArgumentException(sprintf('Duplicate social provider ID "%s".', $id));
        }

        $this->providers[$id] = $provider;
    }

    public function has(string $id): bool
    {
        return isset($this->providers[strtolower($id)]);
    }

    public function get(string $id): ?ProviderInterface
    {
        return $this->providers[strtolower($id)] ?? null;
    }

    /**
     * @return array<string, ProviderInterface>
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * Providers that are enabled and fully configured.
     *
     * @return array<string, array{id: string, label: string}>
     */
    public function publicList(): array
    {
        $list = [];

        foreach ($this->providers as $id => $provider) {
            if (! $provider->isReady()) {
                continue;
            }

            $list[$id] = ['id' => $id, 'label' => $provider->label()];
        }

        return $list;
    }
}
