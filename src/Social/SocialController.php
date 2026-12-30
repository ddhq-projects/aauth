<?php

declare(strict_types=1);

namespace AAuth\Social;

use AAuth\Config\Config;
use AAuth\Http\RateLimiter;
use AAuth\Support\AuditLog;
use AAuth\Support\Id;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class SocialController
{
    private const NAMESPACE = 'aauth/v1';
    private const FLOW_COOKIE = 'aauth_social_flow';

    public function __construct(
        private Config $config,
        private ProviderRegistry $providers,
        private FlowStore $flows,
        private IdentityStore $identities,
        private AccountResolver $resolver,
        private LoginCompletion $completion,
        private UserGateway $users,
        private RateLimiter $rateLimiter,
        private AuditLog $audit
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/providers', [
            'methods' => 'GET',
            'callback' => [$this, 'listProviders'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NAMESPACE, '/(?P<provider>[a-z0-9-]+)/start', [
            'methods' => 'GET, POST',
            'callback' => [$this, 'start'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NAMESPACE, '/(?P<provider>[a-z0-9-]+)/callback', [
            'methods' => 'GET, POST',
            'callback' => [$this, 'callback'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NAMESPACE, '/exchange', [
            'methods' => 'POST',
            'callback' => [$this, 'exchange'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NAMESPACE, '/identities', [
            'methods' => 'GET',
            'callback' => [$this, 'identities'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NAMESPACE, '/identities/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'unlink'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function listProviders(WP_REST_Request $request): WP_REST_Response
    {
        return $this->harden(new WP_REST_Response(['providers' => array_values($this->providers->publicList())]));
    }

    public function start(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        if ($request->get_param('delivery') === 'token' && ! \AAuth\Auth\Servers::ready()) {
            return $this->error('aauth_server_unavailable', __('Authentication server unavailable.', 'aauth'), 503);
        }
        $provider = $this->provider((string) $request['provider']);

        if ($provider instanceof WP_Error) {
            return $provider;
        }

        if (($error = $this->throttle('start:' . $provider->id())) instanceof WP_Error) {
            return $error;
        }

        $intent = sanitize_key((string) ($request->get_param('intent') ?: 'login'));
        $delivery = sanitize_key((string) ($request->get_param('delivery') ?: 'wp_cookie'));

        if (! in_array($intent, ['login', 'link'], true)) {
            return $this->error('aauth_social_invalid_intent', __('Unsupported social login intent.', 'aauth'), 400);
        }

        if (! in_array($delivery, ['wp_cookie', 'token'], true)) {
            return $this->error('aauth_social_invalid_delivery', __('Unsupported social login delivery.', 'aauth'), 400);
        }

        $userId = null;

        if ($intent === 'link') {
            $user = $this->authenticatedUser($request);

            if ($user instanceof WP_Error) {
                return $user;
            }

            $userId = (int) $user->ID;
        }

        $challenge = (string) ($request->get_param('code_challenge') ?? '');

        if ($delivery === 'token' && ! preg_match('/^[A-Za-z0-9_-]{43,128}$/', $challenge)) {
            return $this->error('aauth_social_pkce_required', __('A valid PKCE code_challenge is required for token delivery.', 'aauth'), 400);
        }

        $browserHash = null;
        $browserBinding = null;

        if ($delivery === 'wp_cookie') {
            $browserBinding = Id::base64UrlEncode(random_bytes(32));
            $browserHash = hash('sha256', $browserBinding);
        }

        $flow = $this->flows->create([
            'provider' => $provider->id(),
            'intent' => $intent,
            'delivery' => $delivery,
            'redirect_to' => $this->resolveRedirect((string) ($request->get_param('redirect_to') ?? '')),
            'user_id' => $userId,
            'browser_hash' => $browserHash,
            'code_challenge' => $delivery === 'token' ? $challenge : null,
        ]);
        $storage = new FlowStorage($this->flows, (string) $flow['flow_id'], $flow['storage']);
        $storage->set('aauth_consent', filter_var($request->get_param('consent'), FILTER_VALIDATE_BOOLEAN));

        try {
            $url = $provider->authorizationUrl($flow, $this->callbackUrl($provider), $storage);
        } catch (SocialAuthException $exception) {
            $this->audit->record('social_failed', $userId, ['provider' => $provider->id(), 'stage' => 'start', 'error' => $exception->errorCode]);

            return $this->error($exception->errorCode, __('Unable to start social sign-in.', 'aauth'), $exception->status);
        }

        if ($browserBinding !== null) {
            $this->setFlowCookie($browserBinding);
        }

        $this->audit->record('social_started', $userId, [
            'provider' => $provider->id(),
            'intent' => $intent,
            'delivery' => $delivery,
        ]);

        $payload = [
            'authorization_url' => $url,
            'expires_in' => FlowStore::TTL,
            'provider' => $provider->id(),
        ];

        if ((string) ($request->get_param('mode') ?? '') === 'redirect') {
            $response = new WP_REST_Response(null, 302);
            $response->header('Location', $url);

            return $this->harden($response);
        }

        return $this->harden(new WP_REST_Response($payload));
    }

    public function callback(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $provider = $this->provider((string) $request['provider']);

        if ($provider instanceof WP_Error) {
            return $provider;
        }

        $method = strtoupper($request->get_method());

        if (! in_array($method, $provider->callbackMethods(), true)) {
            return $this->error('aauth_social_method_not_allowed', __('Callback method is not supported by this provider.', 'aauth'), 405);
        }

        if (($error = $this->throttle('callback:' . $provider->id())) instanceof WP_Error) {
            return $error;
        }

        $params = $request->get_params();
        $state = isset($params['state']) ? (string) $params['state'] : '';
        $flow = $this->flows->findOpenByState($state);

        if ($flow === null || (string) $flow['provider'] !== $provider->id()) {
            return $this->error('aauth_social_invalid_state', __('The social sign-in attempt is invalid or has expired.', 'aauth'), 400);
        }

        if ((string) $flow['delivery'] === 'token' && ! \AAuth\Auth\Servers::ready()) {
            return $this->error('aauth_server_unavailable', __('Authentication server unavailable.', 'aauth'), 503);
        }
        if ((string) $flow['delivery'] === 'wp_cookie') {
            $binding = isset($_COOKIE[self::FLOW_COOKIE]) ? (string) $_COOKIE[self::FLOW_COOKIE] : '';

            if ($binding === '' || ! is_string($flow['browser_hash']) || ! hash_equals((string) $flow['browser_hash'], hash('sha256', $binding))) {
                $this->flows->consume((string) $flow['flow_id']);

                return $this->error('aauth_social_browser_binding', __('The social sign-in attempt could not be verified in this browser.', 'aauth'), 400);
            }
        }

        if (! $this->flows->consume((string) $flow['flow_id'])) {
            return $this->error('aauth_social_invalid_state', __('The social sign-in attempt is invalid or has expired.', 'aauth'), 400);
        }

        $flow['state_value'] = $state;
        $flow['callback_url'] = $this->callbackUrl($provider);
        $storage = new FlowStorage($this->flows, (string) $flow['flow_id'], $flow['storage']);

        try {
            $profile = $provider->exchange($params, $flow, $storage);
        } catch (SocialAuthException $exception) {
            return $this->failFlow((int) ($flow['user_id'] ?? 0), $provider->id(), 'exchange', $exception->errorCode, $exception->status);
        }

        $resolved = $this->resolver->resolve(
            $profile,
            (string) $flow['intent'],
            $flow['user_id'] !== null ? (int) $flow['user_id'] : null,
            (bool) ($flow['storage']['aauth_consent'] ?? false)
        );

        if (! in_array($resolved['status'], ['login', 'created', 'linked'], true) || ! isset($resolved['user_id'])) {
            $code = match ($resolved['status']) {
                'conflict' => 'aauth_social_identity_conflict',
                'unauthorized' => 'aauth_social_unauthorized',
                'registration_disabled', 'consent_required' => 'aauth_social_account_required',
                'needs_login' => 'aauth_social_account_required',
                default => 'aauth_social_failed',
            };
            $status = $resolved['status'] === 'unauthorized' ? 401 : ($resolved['status'] === 'invalid' ? 400 : 409);
            $reason = (string) ($resolved['reason'] ?? $resolved['status']);
            $data = ['reason' => $reason];
            $message = __('Continue by signing in to your existing WordPress account or register first, then link this provider.', 'aauth');

            if ($resolved['status'] === 'registration_disabled') {
                $message = __('Registration is disabled. Enable "Anyone can register" in WordPress General settings or allow social registration in AAuth settings.', 'aauth');
                $data['registration_settings_url'] = current_user_can('manage_options') ? admin_url('options-general.php') : '';
                $data['plugin_settings_url'] = current_user_can('manage_options') ? admin_url('options-general.php?page=aauth&tab=connections') : '';
            } elseif ($resolved['status'] === 'conflict') {
                $message = __('This provider account is already linked to another WordPress user.', 'aauth');
            }

            $this->audit->record('social_failed', isset($resolved['user_id']) ? (int) $resolved['user_id'] : null, [
                'provider' => $provider->id(),
                'stage' => 'resolve',
                'reason' => $resolved['status'],
                'detail' => $reason,
            ]);

            return $this->error($code, $message, $status, $data);
        }

        $user = $this->users->findById((int) $resolved['user_id']);

        if (! $user instanceof \WP_User) {
            return $this->failFlow((int) $resolved['user_id'], $provider->id(), 'complete', 'aauth_social_failed', 500);
        }

        if (($resolved['linked'] ?? false) === true) {
            $this->audit->record('social_linked', (int) $user->ID, ['provider' => $provider->id(), 'source' => 'email']);
        }

        $redirectTo = (string) ($flow['redirect_to'] ?? '');

        if ($resolved['status'] === 'linked') {
            $this->audit->record('social_linked', (int) $user->ID, ['provider' => $provider->id()]);

            if ($redirectTo !== '') {
                return $this->redirect(add_query_arg('aauth_social', 'linked', $redirectTo));
            }

            return $this->harden(new WP_REST_Response(['status' => 'linked', 'provider' => $provider->id()]));
        }

        if ((string) $flow['delivery'] === 'wp_cookie') {
            $this->completion->completeWpCookieLogin($user, $provider->id());

            return $this->redirect($redirectTo !== '' ? $redirectTo : home_url('/'));
        }

        $handoff = $this->flows->attachHandoff((string) $flow['flow_id'], (int) $user->ID);

        if ($handoff === null) {
            return $this->failFlow((int) $user->ID, $provider->id(), 'handoff', 'aauth_social_failed', 500);
        }

        if ($redirectTo !== '') {
            return $this->redirect(add_query_arg('aauth_handoff', $handoff, $redirectTo));
        }

        return $this->harden(new WP_REST_Response([
            'handoff' => $handoff,
            'expires_in' => FlowStore::HANDOFF_TTL,
        ]));
    }

    public function exchange(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        if (($error = $this->throttle('exchange')) instanceof WP_Error) {
            return $error;
        }

        if (! \AAuth\Auth\Servers::ready()) {
            return $this->error('aauth_server_unavailable', __('Authentication server unavailable.', 'aauth'), 503);
        }
        $userId = $this->flows->redeemHandoff(
            (string) ($request->get_param('handoff') ?? ''),
            (string) ($request->get_param('verifier') ?? '')
        );

        if ($userId === null) {
            $this->audit->record('social_failed', null, ['stage' => 'exchange', 'reason' => 'invalid_handoff']);

            return $this->error('aauth_social_invalid_handoff', __('The social sign-in handoff is invalid, expired, or already used.', 'aauth'), 400);
        }

        $user = $this->users->findById($userId);

        if (! $user instanceof \WP_User) {
            return $this->error('aauth_social_invalid_handoff', __('The social sign-in handoff is invalid, expired, or already used.', 'aauth'), 400);
        }

        try {
            $response = \AAuth\Auth\Servers::current()->completeLogin($user, 'social');
        } catch (\Throwable) {
            return $this->error('aauth_session_unavailable', __('Session service unavailable.', 'aauth'), 503);
        }

        return $response instanceof WP_Error ? $response : $this->harden($response);
    }

    public function identities(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $user = $this->authenticatedUser($request);

        if ($user instanceof WP_Error) {
            return $user;
        }

        $items = [];

        foreach ($this->identities->listForUser((int) $user->ID) as $identity) {
            $items[] = [
                'id' => (int) $identity['id'],
                'provider' => (string) $identity['provider'],
                'display_name' => (string) ($identity['display_name'] ?? ''),
                'avatar_url' => $identity['avatar_url'] ?? null,
                'created_at' => (string) $identity['created_at'],
            ];
        }

        return $this->harden(new WP_REST_Response(['identities' => $items]));
    }

    public function unlink(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $user = $this->authenticatedUser($request, true);

        if ($user instanceof WP_Error) {
            return $user;
        }

        $id = (int) $request['id'];
        $identity = $this->identities->findForUser((int) $user->ID, $id);

        if ($identity === null) {
            return $this->error('aauth_social_identity_not_found', __('The requested connection was not found.', 'aauth'), 404);
        }

        if (! $this->hasFreshConfirmation($request, $user)) {
            return $this->error('aauth_social_reauth_required', __('Confirm your sign-in again before disconnecting this provider.', 'aauth'), 403);
        }

        $connections = $this->identities->listForUser((int) $user->ID);

        if (count($connections) <= 1 && ! $this->users->hasPasswordLogin((int) $user->ID)) {
            return $this->error('aauth_social_last_method', __('Add another sign-in method before disconnecting the last one.', 'aauth'), 409);
        }

        if (! $this->identities->deleteForUser((int) $user->ID, $id)) {
            return $this->error('aauth_social_identity_not_found', __('The requested connection was not found.', 'aauth'), 404);
        }

        $this->audit->record('social_unlinked', (int) $user->ID, ['provider' => (string) $identity['provider']]);

        return new WP_REST_Response(null, 204);
    }

    private function provider(string $id): ProviderInterface|WP_Error
    {
        $provider = $this->providers->get($id);

        if ($provider === null || ! $provider->isReady()) {
            return $this->error('aauth_social_provider_not_found', __('Social provider is not available.', 'aauth'), 404);
        }

        return $provider;
    }

    private function authenticatedUser(WP_REST_Request $request, bool $allowCookieOnly = false): \WP_User|WP_Error
    {
        $authentication = \AAuth\Auth\Servers::authenticate();

        if (! $authentication instanceof WP_Error) {
            return $authentication['user'];
        }

        $nonce = (string) ($request->get_header('X-WP-Nonce') ?? $request->get_param('_wpnonce') ?? '');

        if (is_user_logged_in() && $nonce !== '' && wp_verify_nonce($nonce, 'wp_rest') && ! $allowCookieOnly) {
            return wp_get_current_user();
        }

        if ($allowCookieOnly && is_user_logged_in() && $nonce !== '' && wp_verify_nonce($nonce, 'wp_rest')) {
            return wp_get_current_user();
        }

        return $this->error('aauth_unauthorized', __('Authentication is required.', 'aauth'), 401);
    }

    private function hasFreshConfirmation(WP_REST_Request $request, \WP_User $user): bool
    {
        $authentication = \AAuth\Auth\Servers::authenticate();

        if (! $authentication instanceof WP_Error) {
            $issuedAt = (int) ($authentication['claims']['iat'] ?? 0);

            return $issuedAt > 0 && time() - $issuedAt <= 600;
        }

        $password = (string) ($request->get_param('password') ?? '');

        return $password !== '' && $this->users->verifyPassword((int) $user->ID, $password);
    }

    private function throttle(string $bucket): ?WP_Error
    {
        $identifier = $bucket . ':' . (string) $this->audit->ipAddress();

        if ($this->rateLimiter->isBlocked($identifier, $this->audit->ipAddress())) {
            $error = $this->error('aauth_rate_limited', __('Too many sign-in attempts. Try again later.', 'aauth'), 429);
            $error->add_data(['retry_after' => $this->rateLimiter->retryAfter($identifier, $this->audit->ipAddress())]);

            return $error;
        }

        $this->rateLimiter->hit($identifier, $this->audit->ipAddress());

        return null;
    }

    private function resolveRedirect(string $requested): string
    {
        return RedirectPolicy::allow($requested);
    }

    private function callbackUrl(ProviderInterface $provider): string
    {
        return (string) apply_filters(
            'aauth/social/callback_url',
            rest_url('aauth/v1/' . $provider->id() . '/callback'),
            $provider->id()
        );
    }

    private function failFlow(int $userId, string $provider, string $stage, string $code, int $status): WP_Error
    {
        $this->audit->record('social_failed', $userId > 0 ? $userId : null, [
            'provider' => $provider,
            'stage' => $stage,
            'error' => $code,
        ]);

        return $this->error($code, __('Social sign-in failed. Please try again.', 'aauth'), $status);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function error(string $code, string $message, int $status, array $data = []): WP_Error
    {
        return new WP_Error($code, $message, ['status' => $status] + $data);
    }

    private function redirect(string $location): WP_REST_Response
    {
        $response = new WP_REST_Response(null, 302);
        $response->header('Location', $location);

        return $this->harden($response);
    }

    private function harden(WP_REST_Response $response): WP_REST_Response
    {
        $response->header('Cache-Control', 'no-store');
        $response->header('Pragma', 'no-cache');

        return $response;
    }

    private function setFlowCookie(string $binding): void
    {
        $secure = ! $this->config->isDevelopment();

        setcookie(self::FLOW_COOKIE, $binding, [
            'expires' => time() + FlowStore::TTL,
            'path' => '/' . trim(rest_get_url_prefix(), '/') . '/aauth/v1',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            // Apple posts the callback cross-site, so the binding cookie must
            // be sent on a top-level cross-site POST.
            'samesite' => $secure ? 'None' : 'Lax',
        ]);
    }
}
