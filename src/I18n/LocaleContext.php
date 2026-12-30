<?php

declare(strict_types=1);

namespace AAuth\I18n;

final class LocaleContext
{
    /**
     * Run a callback in a user's WordPress locale and restore the previous
     * locale even when the callback throws.
     *
     * Unsupported or unavailable locales fall back to English instead of
     * silently using the current request locale.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function forUser(\WP_User $user, callable $callback): mixed
    {
        $previous = determine_locale();
        $desired = get_user_locale($user);

        if (! is_string($desired) || $desired === '') {
            $desired = get_locale();
        }

        $switched = false;

        try {
            if ($desired !== $previous) {
                if (switch_to_locale($desired)) {
                    $switched = true;
                } elseif ($previous !== 'en_US' && switch_to_locale('en_US')) {
                    $switched = true;
                }
            }

            return $callback();
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
        }
    }
}
