<?php

declare(strict_types=1);

namespace AAuth\Social;

interface ProviderInterface
{
    public function id(): string;

    public function label(): string;

    /**
     * Ready means enabled and completely configured. An adapter that is not
     * ready is never listed publicly and start requests for it fail.
     */
    public function isReady(): bool;

    /**
     * @param array<string, mixed> $flow Flow row (state, redirect etc.).
     * @param FlowStorage          $storage Attempt-scoped library storage.
     */
    public function authorizationUrl(array $flow, string $callbackUrl, FlowStorage $storage): string;

    /**
     * @param array<string, mixed> $params Callback query/body parameters.
     * @param array<string, mixed> $flow   Consumed flow row.
     *
     * @throws SocialAuthException On provider error, invalid state or exchange failure.
     */
    public function exchange(array $params, array $flow, FlowStorage $storage): Profile;

    /**
     * HTTP methods accepted by the callback route.
     *
     * @return list<string>
     */
    public function callbackMethods(): array;
}
