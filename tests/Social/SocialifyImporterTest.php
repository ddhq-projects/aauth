<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Social\FlowStorage;
use AAuth\Social\IdentityStore;
use AAuth\Social\Profile;
use AAuth\Social\ProviderInterface;
use AAuth\Social\ProviderRegistry;
use AAuth\Social\SocialifyImporter;
use PHPUnit\Framework\TestCase;

final class SocialifyImporterTest extends TestCase
{
    private FakeSocialWpdb $wpdb;
    private IdentityStore $identities;
    private SocialifyImporter $importer;

    protected function setUp(): void
    {
        $this->wpdb = new FakeSocialWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        $this->identities = new IdentityStore();
        $registry = new ProviderRegistry();
        $registry->register(new IssuerStubProvider('google', true));
        $registry->register(new IssuerStubProvider('yandex', true));
        $registry->register(new IssuerStubProvider('github', false));
        $this->importer = new SocialifyImporter($this->identities, $registry);
    }

    public function testPlanSeparatesImportableLinksFromConflictsAndSkips(): void
    {
        $plan = $this->importer->plan([
            ['user_id' => 7, 'provider' => 'google', 'subject' => 'g-1'],
            ['user_id' => 8, 'provider' => 'google', 'subject' => 'g-1'],
            ['user_id' => 9, 'provider' => 'yandex', 'subject' => 'ya-1', 'mismatch' => true],
            ['user_id' => 10, 'provider' => 'telegram', 'subject' => 'tg-1'],
            ['user_id' => 11, 'provider' => 'github', 'subject' => 'gh-1'],
            ['user_id' => 12, 'provider' => 'yandex', 'subject' => 'ya-2'],
        ]);

        self::assertCount(1, $plan['imported']);
        self::assertSame('ya-2', $plan['imported'][0]['subject']);
        self::assertSame('multiple_users', $plan['conflicts'][0]['reason']);
        self::assertSame('profile_index_mismatch', $plan['conflicts'][1]['reason']);
        self::assertSame(['provider_not_supported', 'provider_not_configured'], array_column($plan['skipped'], 'reason'));
    }

    public function testDryRunDoesNotWriteAndApplyIsRepeatable(): void
    {
        $entries = [['user_id' => 12, 'provider' => 'yandex', 'subject' => 'ya-2']];
        $plan = $this->importer->plan($entries);

        $dry = $this->importer->apply($plan, true);
        self::assertTrue($dry['dry_run']);
        self::assertSame(1, $dry['imported']);
        self::assertCount(0, $this->wpdb->tables['aauth_identities']);

        $applied = $this->importer->apply($plan, false);
        self::assertSame(1, $applied['imported']);
        self::assertCount(1, $this->wpdb->tables['aauth_identities']);
        self::assertSame(12, $this->identities->find('yandex', 'yandex-issuer', 'ya-2')['user_id'] ?? null);

        $second = $this->importer->apply($this->importer->plan($entries), false);
        self::assertSame(0, $second['imported']);
        self::assertSame(1, $second['skipped']);
        self::assertCount(1, $this->wpdb->tables['aauth_identities']);
    }
}

// phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses -- Test fixture.
final class IssuerStubProvider implements ProviderInterface
{
    public function __construct(private string $providerId, private bool $ready)
    {
    }

    public function id(): string
    {
        return $this->providerId;
    }

    public function label(): string
    {
        return ucfirst($this->providerId);
    }

    public function isReady(): bool
    {
        return $this->ready;
    }

    public function issuer(): string
    {
        return $this->providerId . '-issuer';
    }

    public function authorizationUrl(array $flow, string $callbackUrl, FlowStorage $storage): string
    {
        return '';
    }

    public function exchange(array $params, array $flow, FlowStorage $storage): Profile
    {
        return new Profile($this->providerId, $this->issuer(), 'subject', '');
    }

    public function callbackMethods(): array
    {
        return ['GET'];
    }
}
