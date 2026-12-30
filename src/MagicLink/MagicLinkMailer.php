<?php

declare(strict_types=1);

namespace AAuth\MagicLink;

use AAuth\I18n\LocaleContext;

final class MagicLinkMailer
{
    public function send(\WP_User $user, string $link): bool
    {
        return (bool) LocaleContext::forUser(
            $user,
            static function () use ($user, $link): bool {
                $subject = (string) apply_filters(
                    'aauth/magic_link/email_subject',
                    __('Your sign-in link', 'aauth'),
                    $user
                );
                $body = (string) apply_filters(
                    'aauth/magic_link/email_body',
                    sprintf(
                        /* translators: %s: one-time sign-in link. */
                        __("Use the link below to sign in:\n\n%s\n\nThe link expires shortly and can only be used once.", 'aauth'),
                        $link
                    ),
                    $user,
                    $link
                );

                return (bool) wp_mail($user->user_email, $subject, $body);
            }
        );
    }
}
