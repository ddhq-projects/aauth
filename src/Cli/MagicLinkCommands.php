<?php

declare(strict_types=1);

namespace AAuth\Cli;

use AAuth\Plugin;

final class MagicLinkCommands
{
    public function __construct(private Plugin $plugin)
    {
    }

    /**
     * Issue a magic-link sign-in URL for a WordPress user without sending an email.
     *
     * ## OPTIONS
     *
     * <user>
     * : User ID, login, or email.
     *
     * [--redirect_to=<url>]
     * : Optional return URL to embed in the link.
     *
     * @param array<int, string> $args
     * @param array<string, string> $assoc_args
     */
    public function create(array $args, array $assoc_args): void
    {
        $user = get_user_by('id', $args[0]) ?: get_user_by('login', $args[0]) ?: get_user_by('email', $args[0]);

        if (! $user instanceof \WP_User) {
            \WP_CLI::error('User not found.');
        }

        $redirectTo = (string) ($assoc_args['redirect_to'] ?? '');
        $issued = $this->plugin->magicLinks()->issue((int) $user->ID, $redirectTo !== '' ? $redirectTo : null);
        $link = add_query_arg(
            array_filter(['token' => $issued['token'], 'redirect_to' => $redirectTo !== '' ? $redirectTo : null]),
            (string) $this->plugin->config()->get('AAUTH_MAGIC_LINK_REDIRECT_URL')
        );

        \WP_CLI::log($link);
    }

    /**
     * Delete expired and already-used magic-link tokens.
     */
    public function prune(): void
    {
        $deleted = $this->plugin->magicLinks()->pruneNow();

        \WP_CLI::success(sprintf('Removed %d magic-link record(s).', $deleted));
    }
}
