<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Social\AccountResolver;
use AAuth\Social\IdentityStore;
use AAuth\Social\Profile;
use AAuth\Social\UserGateway;
use PHPUnit\Framework\TestCase;

final class AccountResolverTest extends TestCase
{
    private FakeSocialWpdb $wpdb;
    private IdentityStore $identities;
    private FakeUserGateway $users;
    private AccountResolver $resolver;

    protected function setUp(): void
    {
        $this->wpdb = new FakeSocialWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        $this->identities = new IdentityStore();
        $this->users = new FakeUserGateway();
        $this->resolver = new AccountResolver($this->identities, $this->users);
    }

    public function testExistingIdentityLogsIntoItsUserRegardlessOfEmail(): void
    {
        $profile = $this->profile('sub-1', 'changed@example.test', true);
        $this->identities->link(7, $profile);
        $this->users->users[7] = new \WP_User(['ID' => 7, 'user_email' => 'old@example.test']);

        $result = $this->resolver->resolve($profile, 'login', null);

        self::assertSame(['status' => 'login', 'user_id' => 7], $result);
    }

    public function testVerifiedEmailCollisionLogsInAndLinksExistingUser(): void
    {
        $this->users->users[5] = new \WP_User(['ID' => 5, 'user_email' => 'same@example.test']);
        $profile = $this->profile('sub-new', 'same@example.test', true);

        $result = $this->resolver->resolve($profile, 'login', null, true);

        self::assertSame('login', $result['status']);
        self::assertSame(5, $result['user_id']);
        self::assertTrue($result['linked'] ?? false);
        self::assertSame(5, $this->identities->find('google', 'google:app', 'sub-new')['user_id'] ?? null);
    }

    public function testUnverifiedEmailCollisionRequiresSignInAndNeverMerges(): void
    {
        $this->users->users[5] = new \WP_User(['ID' => 5, 'user_email' => 'same@example.test']);
        $profile = $this->profile('sub-new', 'same@example.test', false);

        $result = $this->resolver->resolve($profile, 'login', null, true);

        self::assertSame('needs_login', $result['status']);
        self::assertCount(0, $this->wpdb->tables['aauth_identities']);
    }

    public function testUnverifiedOrMissingEmailDoesNotCreateAccount(): void
    {
        $result = $this->resolver->resolve($this->profile('sub-1', 'a@example.test', false), 'login', null, true);

        self::assertSame('needs_login', $result['status']);
        self::assertCount(0, $this->wpdb->tables['aauth_identities']);
    }

    public function testRegistrationDisabledDoesNotCreateAccount(): void
    {
        $this->users->registrationAllowed = false;

        $result = $this->resolver->resolve($this->profile('sub-1', 'a@example.test', true), 'login', null, true);

        self::assertSame('registration_disabled', $result['status']);
    }

    public function testRegistrationRequiresExplicitConsent(): void
    {
        $result = $this->resolver->resolve($this->profile('sub-1', 'a@example.test', true), 'login', null, false);

        self::assertSame('consent_required', $result['status']);
    }

    public function testVerifiedEmailWithConsentCreatesUserWithWordPressRoleAndLinksIdentity(): void
    {
        $profile = $this->profile('sub-1', 'a@example.test', true);

        $result = $this->resolver->resolve($profile, 'login', null, true);

        self::assertSame('created', $result['status']);
        self::assertSame(101, $result['user_id']);
        self::assertSame('subscriber', $this->users->createdRoles[101]);
        self::assertSame(101, $this->identities->find('google', $profile->issuer, 'sub-1')['user_id'] ?? null);
    }

    public function testLinkRequiresAuthenticatedUserAndRejectsSomeoneElsesIdentity(): void
    {
        $profile = $this->profile('sub-1', 'a@example.test', true);

        self::assertSame('unauthorized', $this->resolver->resolve($profile, 'link', null)['status']);
        self::assertSame('linked', $this->resolver->resolve($profile, 'link', 7)['status']);
        self::assertSame('conflict', $this->resolver->resolve($profile, 'link', 8)['status']);
        self::assertSame('linked', $this->resolver->resolve($profile, 'link', 7)['status']);
    }

    private function profile(string $subject, ?string $email, bool $verified): Profile
    {
        return new Profile('google', 'google:app', $subject, 'Alice', $email, $verified);
    }
}

// phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses -- Test fixture.
final class FakeUserGateway implements UserGateway
{
    /** @var array<int, \WP_User> */
    public array $users = [];

    /** @var array<int, string> */
    public array $createdRoles = [];

    public bool $registrationAllowed = true;

    private int $nextId = 101;

    public function findById(int $id): ?\WP_User
    {
        return $this->users[$id] ?? null;
    }

    public function findByEmail(string $email): ?\WP_User
    {
        foreach ($this->users as $user) {
            if (strcasecmp($user->user_email, $email) === 0) {
                return $user;
            }
        }

        return null;
    }

    public function registrationAllowed(): bool
    {
        return $this->registrationAllowed;
    }

    public function defaultRole(): string
    {
        return 'subscriber';
    }

    public function create(string $email, string $displayName, string $provider): int
    {
        $id = $this->nextId++;
        $this->users[$id] = new \WP_User(['ID' => $id, 'user_email' => $email, 'display_name' => $displayName, 'roles' => ['subscriber']]);
        $this->createdRoles[$id] = $this->defaultRole();

        return $id;
    }

    public function hasPasswordLogin(int $userId): bool
    {
        return true;
    }

    public function verifyPassword(int $userId, string $password): bool
    {
        return $password === 'secret';
    }
}
