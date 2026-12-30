<?php

declare(strict_types=1);

namespace AAuth\Social\Providers;

use AAuth\Config\Config;
use AAuth\Social\CoreApi;
use AAuth\Social\FlowStorage;
use AAuth\Social\Http\HttpClientInterface;
use AAuth\Social\Http\HttpException;
use AAuth\Social\Http\HttpRequest;
use AAuth\Social\Profile;
use AAuth\Social\ProviderInterface;
use AAuth\Social\SocialAuthException;

/**
 * Yandex OAuth implemented in core through the public Saloon-backed HTTP
 * contract: available even when the RU addon is absent.
 */
final class YandexProvider implements ProviderInterface
{
    private HttpClientInterface $http;

    public function __construct(private Config $config, ?HttpClientInterface $http = null)
    {
        $this->http = $http ?? CoreApi::http();
    }

    public function id(): string
    {
        return 'yandex';
    }

    public function label(): string
    {
        return 'Yandex';
    }

    public function isReady(): bool
    {
        return (bool) $this->config->get('AAUTH_YANDEX_ENABLED')
            && (string) $this->config->get('AAUTH_YANDEX_CLIENT_ID') !== ''
            && (string) $this->config->get('AAUTH_YANDEX_CLIENT_SECRET') !== '';
    }

    public function callbackMethods(): array
    {
        return ['GET'];
    }

    public function issuer(): string
    {
        return 'yandex:' . substr(hash('sha256', (string) $this->config->get('AAUTH_YANDEX_CLIENT_ID')), 0, 16);
    }

    public function authorizationUrl(array $flow, string $callbackUrl, FlowStorage $storage): string
    {
        $scope = (string) $this->config->get('AAUTH_YANDEX_SCOPE');
        $scope = $scope !== '' ? $scope : 'login:email login:info';

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => (string) $this->config->get('AAUTH_YANDEX_CLIENT_ID'),
            'redirect_uri' => $callbackUrl,
            'state' => (string) $flow['state'],
            'scope' => $scope,
        ], '', '&', PHP_QUERY_RFC3986);

        return 'https://oauth.yandex.ru/authorize?' . $query;
    }

    public function exchange(array $params, array $flow, FlowStorage $storage): Profile
    {
        if (isset($params['error']) && (string) $params['error'] !== '') {
            $code = (string) $params['error'] === 'access_denied' ? 'aauth_social_cancelled' : 'aauth_social_provider_error';

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception code for callers, never rendered.
            throw new SocialAuthException('Yandex returned an authorization error.', $code, 400);
        }

        if (! hash_equals((string) ($flow['state_hash'] ?? ''), hash('sha256', (string) ($flow['state_value'] ?? '')))) {
            throw new SocialAuthException('Invalid authorization state.', 'aauth_social_invalid_state', 400);
        }

        $code = isset($params['code']) ? (string) $params['code'] : '';

        if ($code === '') {
            throw new SocialAuthException('Authorization code is missing.', 'aauth_social_missing_code', 400);
        }

        $callbackUrl = (string) ($flow['callback_url'] ?? '');
        $clientId = (string) $this->config->get('AAUTH_YANDEX_CLIENT_ID');
        $clientSecret = (string) $this->config->get('AAUTH_YANDEX_CLIENT_SECRET');

        try {
            $tokenResponse = $this->http->send(HttpRequest::postForm('https://oauth.yandex.ru/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $callbackUrl,
            ]));

            if (! $tokenResponse->successful()) {
                throw new SocialAuthException('Yandex token exchange failed.', 'aauth_social_provider_error', 400);
            }

            $tokenData = $tokenResponse->json();
            $accessToken = isset($tokenData['access_token']) ? (string) $tokenData['access_token'] : '';

            if ($accessToken === '') {
                throw new SocialAuthException('Yandex returned no access token.', 'aauth_social_provider_error', 400);
            }

            $profileResponse = $this->http->send(HttpRequest::get(
                'https://login.yandex.ru/info',
                ['Authorization' => 'Bearer ' . $accessToken],
                ['format' => 'json']
            ));
        } catch (HttpException $exception) {
            throw new SocialAuthException('Yandex request failed.', 'aauth_social_provider_error', 400);
        }

        if (! $profileResponse->successful()) {
            throw new SocialAuthException('Unable to load the Yandex profile.', 'aauth_social_provider_error', 400);
        }

        $data = $profileResponse->json();
        $subject = isset($data['id']) ? (string) $data['id'] : '';

        if ($subject === '') {
            throw new SocialAuthException('Yandex returned no stable identifier.', 'aauth_social_missing_subject', 400);
        }

        $email = isset($data['default_email']) && is_string($data['default_email']) && $data['default_email'] !== ''
            ? $data['default_email']
            : null;
        $avatarId = isset($data['default_avatar_id']) ? (string) $data['default_avatar_id'] : '';

        return new Profile(
            provider: 'yandex',
            issuer: $this->issuer(),
            subject: $subject,
            displayName: (string) ($data['display_name'] ?? $data['real_name'] ?? $data['login'] ?? ''),
            email: $email,
            // Yandex ID returns the account's confirmed default_email; unlike
            // Google's explicit email_verified flag, the info response has no
            // separate confirmation field.
            emailVerified: true,
            avatarUrl: ($avatarId !== '' && ! ($data['is_avatar_empty'] ?? false))
                ? 'https://avatars.yandex.net/get-yapic/' . rawurlencode($avatarId) . '/islands-200'
                : null
        );
    }
}
