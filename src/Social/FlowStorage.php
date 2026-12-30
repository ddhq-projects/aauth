<?php

declare(strict_types=1);

namespace AAuth\Social;

use Hybridauth\Storage\StorageInterface;

/**
 * HybridAuth storage bound to one single login attempt. Every mutation is
 * written back to the flow row so no PHP session is ever used.
 */
final class FlowStorage implements StorageInterface
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private FlowStore $store,
        private string $flowId,
        private array $data = []
    ) {
    }

    public function get($key)
    {
        return $this->data[(string) $key] ?? null;
    }

    public function set($key, $value)
    {
        $this->data[(string) $key] = $value;
        $this->persist();
    }

    public function delete($key)
    {
        unset($this->data[(string) $key]);
        $this->persist();
    }

    public function deleteMatch($key)
    {
        $prefix = (string) $key;

        foreach (array_keys($this->data) as $storedKey) {
            if (str_starts_with((string) $storedKey, $prefix)) {
                unset($this->data[$storedKey]);
            }
        }

        $this->persist();
    }

    public function clear()
    {
        $this->data = [];
        $this->persist();
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->data;
    }

    private function persist(): void
    {
        $this->store->updateStorage($this->flowId, $this->data);
    }
}
