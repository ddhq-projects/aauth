<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Social\FlowStorage;
use AAuth\Social\Profile;
use AAuth\Social\ProviderInterface;
use AAuth\Social\ProviderRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProviderRegistryTest extends TestCase
{
    public function testAcceptsProviderFromAddonAndRejectsDuplicateId(): void
    {
        $registry = new ProviderRegistry();
        $registry->register(new StubProvider('custom', 'Custom RU', true));

        self::assertTrue($registry->has('custom'));
        self::assertSame('Custom RU', $registry->get('custom')?->label());

        $this->expectException(InvalidArgumentException::class);
        $registry->register(new StubProvider('custom', 'Duplicate', true));
    }

    public function testPublicListIncludesOnlyReadyProviders(): void
    {
        $registry = new ProviderRegistry();
        $registry->register(new StubProvider('ready', 'Ready', true));
        $registry->register(new StubProvider('draft', 'Draft', false));

        self::assertSame(['ready' => ['id' => 'ready', 'label' => 'Ready']], $registry->publicList());
    }
}

// phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses -- Test fixture.
final class StubProvider implements ProviderInterface
{
    public function __construct(
        private string $id,
        private string $label,
        private bool $ready
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function isReady(): bool
    {
        return $this->ready;
    }

    public function authorizationUrl(array $flow, string $callbackUrl, FlowStorage $storage): string
    {
        return 'https://example.test/authorize?state=' . rawurlencode((string) $flow['state']);
    }

    public function exchange(array $params, array $flow, FlowStorage $storage): Profile
    {
        return new Profile($this->id, $this->id, 'subject', 'Stub');
    }

    public function callbackMethods(): array
    {
        return ['GET'];
    }
}
