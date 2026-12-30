<?php

declare(strict_types=1);

namespace AAuth\Social\Providers;

use AAuth\Config\Config;
use AAuth\Social\FlowStorage;
use AAuth\Social\Profile;
use AAuth\Social\ProviderInterface;
use AAuth\Social\SocialAuthException;

/**
 * Generic HybridAuth OAuth2 provider. The concrete driver class is the only
 * place that extends the vendor provider.
 */
final class HybridOAuthProvider implements ProviderInterface
{
    /**
     * @param class-string $driverClass
     * @param array<string, string> $extraConfigKeys Config key suffix => HybridAuth config key (e.g. team_id).
     */
    public function __construct(
        private string $id,
        private string $label,
        private string $driverClass,
        private Config $config,
        private array $extraConfigKeys = [],
        private bool $requiresClientSecret = true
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
        if (! (bool) $this->config->get(self::key('ENABLED'))) {
            return false;
        }

        if ((string) $this->config->get(self::key('CLIENT_ID')) === '') {
            return false;
        }

        if ($this->requiresClientSecret && (string) $this->config->get(self::key('CLIENT_SECRET')) === '') {
            return false;
        }

        foreach (array_keys($this->extraConfigKeys) as $suffix) {
            if ((string) $this->config->get(self::key($suffix)) === '') {
                return false;
            }
        }

        return true;
    }

    public function callbackMethods(): array
    {
        return ['GET', 'POST'];
    }

    public function issuer(): string
    {
        return $this->id . ':' . substr(hash('sha256', (string) $this->config->get(self::key('CLIENT_ID'))), 0, 16);
    }

    public function authorizationUrl(array $flow, string $callbackUrl, FlowStorage $storage): string
    {
        $driver = $this->driver($callbackUrl, $storage, ['state' => (string) $flow['state']]);

        try {
            return $driver->driverAuthorizationUrl();
        } catch (\Throwable $exception) {
            throw new SocialAuthException('Unable to build the provider authorization URL.', 'aauth_social_provider_unavailable', 503);
        }
    }

    public function exchange(array $params, array $flow, FlowStorage $storage): Profile
    {
        if (isset($params['error']) && (string) $params['error'] !== '') {
            $code = (string) $params['error'] === 'access_denied' ? 'aauth_social_cancelled' : 'aauth_social_provider_error';

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception code for callers, never rendered.
            throw new SocialAuthException('Provider returned an authorization error.', $code, 400);
        }

        $code = isset($params['code']) ? (string) $params['code'] : '';

        if ($code === '') {
            throw new SocialAuthException('Authorization code is missing.', 'aauth_social_missing_code', 400);
        }

        $callbackUrl = (string) ($flow['callback_url'] ?? '');
        $driver = $this->driver($callbackUrl, $storage, []);
        $profile = $driver->driverExchangeCode($code, (string) ($flow['state_value'] ?? ''));

        $identifier = trim((string) $profile->identifier);

        if ($identifier === '') {
            throw new SocialAuthException('Provider returned no stable identifier.', 'aauth_social_missing_subject', 400);
        }

        $email = $profile->email !== null && $profile->email !== '' ? (string) $profile->email : null;
        $verified = $profile->emailVerified;
        $emailVerified = $email !== null && ($verified === true || (is_string($verified) && $verified !== ''));

        return new Profile(
            provider: $this->id,
            issuer: $this->issuer(),
            subject: $identifier,
            displayName: (string) ($profile->displayName ?: $profile->firstName ?: ''),
            email: $email,
            emailVerified: $emailVerified,
            avatarUrl: $profile->photoURL !== null && $profile->photoURL !== '' ? (string) $profile->photoURL : null
        );
    }

    /**
     * @param array<string, string> $authorizeParameters
     */
    private function driver(string $callbackUrl, FlowStorage $storage, array $authorizeParameters): object
    {
        $keys = [
            'id' => (string) $this->config->get(self::key('CLIENT_ID')),
            'secret' => (string) $this->config->get(self::key('CLIENT_SECRET')),
        ];

        foreach ($this->extraConfigKeys as $suffix => $configKey) {
            $keys[$configKey] = (string) $this->config->get(self::key($suffix));
        }

        $config = [
            'callback' => $callbackUrl,
            'keys' => $keys,
        ];

        $scope = (string) $this->config->get(self::key('SCOPE'));

        if ($scope !== '') {
            $config['scope'] = $scope;
        }

        if ($authorizeParameters !== []) {
            $config['authorize_url_parameters'] = $authorizeParameters;
        }

        $class = $this->driverClass;

        return new $class($config, null, $storage, null);
    }

    private function key(string $suffix): string
    {
        return 'AAUTH_' . strtoupper(str_replace('-', '_', $this->id)) . '_' . strtoupper(str_replace('-', '_', $suffix));
    }
}
