<?php

/**
 * Real WordPress integration matrix for AAuth translations.
 *
 * Run through a WordPress consumer's WP-CLI runner, for example from WPCraft:
 *   ./bin/wp @local eval-file ../aauth-meta/includes/aauth/tests/Local/i18n-matrix.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

$GLOBALS['aauth_i18n_failures'] = 0;
$GLOBALS['aauth_i18n_passes'] = 0;

function aauth_i18n_check(string $name, bool $condition, string $detail = ''): void
{
    if ($condition) {
        $GLOBALS['aauth_i18n_passes']++;
        WP_CLI::log('PASS ' . $name);

        return;
    }

    $GLOBALS['aauth_i18n_failures']++;
    WP_CLI::warning('FAIL ' . $name . ($detail !== '' ? ' — ' . $detail : ''));
}

function aauth_i18n_build_mo(array $entries): string
{
    $count = count($entries);
    $originalData = '';
    $translationData = '';
    $originalOffsets = [];
    $translationOffsets = [];

    foreach ($entries as $original => $translation) {
        $originalOffsets[] = [strlen($original), strlen($originalData)];
        $originalData .= $original . "\0";
        $translationOffsets[] = [strlen($translation), strlen($translationData)];
        $translationData .= $translation . "\0";
    }

    $originalTableOffset = 28;
    $translationTableOffset = $originalTableOffset + ($count * 8);
    $originalDataOffset = $translationTableOffset + ($count * 8);
    $translationDataOffset = $originalDataOffset + strlen($originalData);
    $originalTable = '';
    $translationTable = '';

    foreach ($originalOffsets as [$length, $offset]) {
        $originalTable .= pack('VV', $length, $originalDataOffset + $offset);
    }

    foreach ($translationOffsets as [$length, $offset]) {
        $translationTable .= pack('VV', $length, $translationDataOffset + $offset);
    }

    return pack('V7', 0x950412de, 0, $count, $originalTableOffset, $translationTableOffset, 0, 0)
        . $originalTable
        . $translationTable
        . $originalData
        . $translationData;
}

function aauth_i18n_translation_for(string $locale, string $msgid): string
{
    $current = determine_locale();

    if ($current !== $locale) {
        if (! switch_to_locale($locale)) {
            return '';
        }
    }

    try {
        return __($msgid, 'aauth');
    } finally {
        if ($current !== $locale) {
            restore_previous_locale();
        }
    }
}

$originalLocale = determine_locale();
$languagesDir = (defined('AAUTH_PATH') ? (string) AAUTH_PATH : dirname(__DIR__, 2) . '/') . 'languages/';

WP_CLI::log('Site locale: ' . get_locale() . '; request locale: ' . $originalLocale);

foreach (['aauth.pot', 'aauth-ru_RU.po', 'aauth-zh_CN.po', 'aauth-ru_RU.mo', 'aauth-zh_CN.mo'] as $file) {
    aauth_i18n_check('catalog file ' . $file, is_readable($languagesDir . $file) && filesize($languagesDir . $file) > 0);
}

$header = get_file_data(AAUTH_FILE, ['DomainPath' => 'Domain Path']);
aauth_i18n_check('Domain Path header', $header['DomainPath'] === '/languages', var_export($header['DomainPath'], true));

$registry = $GLOBALS['wp_textdomain_registry'] ?? null;
aauth_i18n_check(
    'Domain registry resolves bundled languages',
    $registry instanceof WP_Textdomain_Registry && $registry->get('aauth', 'ru_RU') === $languagesDir,
    $registry instanceof WP_Textdomain_Registry ? (string) $registry->get('aauth', 'ru_RU') : ''
);

if ($originalLocale !== 'ru_RU') {
    switch_to_locale('ru_RU');
}

try {
    aauth_i18n_check('ru_RU translation loads', __('Quick actions', 'aauth') === 'Быстрые действия', (string) __('Quick actions', 'aauth'));
    aauth_i18n_check('ru_RU magic link subject loads', __('Your sign-in link', 'aauth') === 'Ссылка для входа', (string) __('Your sign-in link', 'aauth'));
} finally {
    if ($originalLocale !== 'ru_RU') {
        restore_previous_locale();
    }
}

$matrix = [
    'en_US' => 'Quick actions',
    'ru_RU' => 'Быстрые действия',
    'zh_CN' => '快捷操作',
];

foreach ($matrix as $locale => $expected) {
    $actual = aauth_i18n_translation_for($locale, 'Quick actions');
    aauth_i18n_check('locale matrix ' . $locale, $actual === $expected, $actual);
}

aauth_i18n_check('unsupported locale switch fails', ! switch_to_locale('de_DE'));
aauth_i18n_check('missing translation falls back to English', aauth_i18n_translation_for('ru_RU', 'Missing AAuth test string') === 'Missing AAuth test string');

// Sequential switches in one PHP process must not keep stale translations.
$sequence = [
    'zh_CN' => '快捷操作',
    'ru_RU' => 'Быстрые действия',
    'en_US' => 'Quick actions',
    'zh_CN' => '快捷操作',
];
foreach ($sequence as $locale => $expected) {
    $actual = aauth_i18n_translation_for($locale, 'Quick actions');
    aauth_i18n_check('sequential switch ' . $locale, $actual === $expected, $actual);
}
aauth_i18n_check('sequential switches restore original locale', determine_locale() === $originalLocale, determine_locale());

// Temporary user for personal-language and mail-recipient scenarios.
$userId = wp_insert_user([
    'user_login' => 'aauth_i18n_' . time() . '_' . wp_generate_password(6, false),
    'user_pass' => wp_generate_password(24, true),
    'user_email' => 'aauth-i18n-' . time() . '@example.test',
    'role' => 'subscriber',
]);

if (is_wp_error($userId)) {
    aauth_i18n_check('temporary user for locale scenarios', false, $userId->get_error_message());
    $userId = 0;
    $user = null;
} else {
    $userId = (int) $userId;
    update_user_meta($userId, 'locale', 'zh_CN');
    $user = new WP_User($userId);
}

$fallbackLocale = '';
$fallbackTranslation = '';
if ($user instanceof WP_User) {
    update_user_meta($userId, 'locale', 'de_DE');
    $deUser = new WP_User($userId);
    $fallbackLocale = print_r(\AAuth\I18n\LocaleContext::forUser($deUser, static function () use ($deUser): string {
        return determine_locale() . '|' . get_user_locale($deUser);
    }), true);
    $fallbackTranslation = \AAuth\I18n\LocaleContext::forUser($deUser, static fn (): string => __('Quick actions', 'aauth'));
    update_user_meta($userId, 'locale', 'zh_CN');
    $user = new WP_User($userId);
}

aauth_i18n_check('unsupported user locale falls back to English', $fallbackTranslation === 'Quick actions', $fallbackTranslation . ' ' . $fallbackLocale);
aauth_i18n_check('unsupported user locale restores request locale', determine_locale() === $originalLocale, determine_locale());

// Personal admin language while the site itself stays in ru_RU.
if ($user instanceof WP_User) {
    aauth_i18n_check('user locale is independent from site locale', get_user_locale($user) === 'zh_CN' && get_locale() === 'ru_RU', get_user_locale($user) . '/' . get_locale());

    if (function_exists('switch_to_user_locale')) {
        switch_to_user_locale($userId);
        $actual = __('Quick actions', 'aauth');
        aauth_i18n_check('admin personal locale is used while site locale differs', $actual === '快捷操作', $actual);
        restore_previous_locale();
        aauth_i18n_check('admin locale switch restores site locale', determine_locale() === $originalLocale, determine_locale());
    }
}

// Magic Link mail follows the recipient locale, runs filters there, and restores.
if ($user instanceof WP_User) {
    $captured = [];
    $filterLocales = [];
    $subjectFilter = static function (string $subject) use (&$filterLocales): string {
        $filterLocales[] = determine_locale();

        return $subject . ' [subject]';
    };
    $bodyFilter = static function (string $body) use (&$filterLocales): string {
        $filterLocales[] = determine_locale();

        return $body . "\n[body]";
    };
    $captureMail = static function ($return, array $atts) use (&$captured): bool {
        $captured = $atts + ['locale' => determine_locale()];

        return true;
    };

    add_filter('aauth/magic_link/email_subject', $subjectFilter);
    add_filter('aauth/magic_link/email_body', $bodyFilter);
    add_filter('pre_wp_mail', $captureMail, 10, 2);

    $link = 'https://example.test/auth/callback?token=matrix-token';
    $sent = (new \AAuth\MagicLink\MagicLinkMailer())->send($user, $link);

    remove_filter('aauth/magic_link/email_subject', $subjectFilter);
    remove_filter('aauth/magic_link/email_body', $bodyFilter);
    remove_filter('pre_wp_mail', $captureMail, 10);

    aauth_i18n_check('mailer reports sent', $sent === true);
    aauth_i18n_check('mail subject uses recipient locale', ($captured['subject'] ?? '') === '您的登录链接 [subject]', (string) ($captured['subject'] ?? ''));
    aauth_i18n_check('mail body uses recipient locale and link', str_contains((string) ($captured['message'] ?? ''), $link) && str_contains((string) ($captured['message'] ?? ''), '请使用以下链接登录'), (string) ($captured['message'] ?? ''));
    aauth_i18n_check('magic link filters run in recipient locale', $filterLocales === ['zh_CN', 'zh_CN'], implode(',', $filterLocales));
    aauth_i18n_check('mail transport sees recipient locale', ($captured['locale'] ?? '') === 'zh_CN', (string) ($captured['locale'] ?? ''));
    aauth_i18n_check('mailer restores request locale', determine_locale() === $originalLocale, determine_locale());

    // Exception in a filter must still restore the locale.
    $throwingFilter = static function (string $body): string {
        throw new RuntimeException('filter failure');
    };
    add_filter('aauth/magic_link/email_body', $throwingFilter);
    try {
        (new \AAuth\MagicLink\MagicLinkMailer())->send($user, $link);
        aauth_i18n_check('mail filter exception propagates', false);
    } catch (RuntimeException $exception) {
        aauth_i18n_check('mail filter exception propagates', $exception->getMessage() === 'filter failure');
    }
    remove_filter('aauth/magic_link/email_body', $throwingFilter);
    aauth_i18n_check('mailer restores locale after filter exception', determine_locale() === $originalLocale, determine_locale());

    // Exception in the mail transport must still restore the locale.
    $throwingMail = static function (): never {
        throw new RuntimeException('transport failure');
    };
    add_filter('pre_wp_mail', $throwingMail, 10, 2);
    try {
        (new \AAuth\MagicLink\MagicLinkMailer())->send($user, $link);
        aauth_i18n_check('mail transport exception propagates', false);
    } catch (RuntimeException $exception) {
        aauth_i18n_check('mail transport exception propagates', $exception->getMessage() === 'transport failure');
    }
    remove_filter('pre_wp_mail', $throwingMail, 10);
    aauth_i18n_check('mailer restores locale after transport exception', determine_locale() === $originalLocale, determine_locale());

    // Unsupported recipient locale falls back to English in the email.
    $englishMail = [];
    $captureEnglish = static function ($return, array $atts) use (&$englishMail): bool {
        $englishMail = $atts;

        return true;
    };
    add_filter('pre_wp_mail', $captureEnglish, 10, 2);
    update_user_meta($userId, 'locale', 'de_DE');
    $englishUser = new WP_User($userId);
    (new \AAuth\MagicLink\MagicLinkMailer())->send($englishUser, $link);
    remove_filter('pre_wp_mail', $captureEnglish, 10);
    update_user_meta($userId, 'locale', 'zh_CN');
    $user = new WP_User($userId);
    aauth_i18n_check('unsupported recipient locale falls back to English mail', ($englishMail['subject'] ?? '') === 'Your sign-in link', (string) ($englishMail['subject'] ?? ''));
}

// External WP_LANG_DIR/plugins catalog wins over the bundled catalog.
$externalFile = rtrim(WP_LANG_DIR, '/') . '/plugins/aauth-ru_RU.mo';
$backup = is_file($externalFile) ? file_get_contents($externalFile) : null;
if (! is_dir(dirname($externalFile))) {
    mkdir(dirname($externalFile), 0777, true);
}
file_put_contents($externalFile, aauth_i18n_build_mo(['Quick actions' => 'EXTERNAL QUICK ACTIONS']));
unload_textdomain('aauth', false);
unset($GLOBALS['l10n_unloaded']['aauth']);
$external = aauth_i18n_translation_for('ru_RU', 'Quick actions');
aauth_i18n_check('external catalog overrides bundled translation', $external === 'EXTERNAL QUICK ACTIONS', $external);

if ($backup === null) {
    unlink($externalFile);
} else {
    file_put_contents($externalFile, $backup);
}
unload_textdomain('aauth', false);
unset($GLOBALS['l10n_unloaded']['aauth']);
$bundled = aauth_i18n_translation_for('ru_RU', 'Quick actions');
aauth_i18n_check('bundled translation returns after external catalog removal', $bundled === 'Быстрые действия', $bundled);

aauth_i18n_check('integration matrix leaves original locale in place', determine_locale() === $originalLocale, determine_locale());

if ($userId > 0) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user($userId);
}

WP_CLI::log(sprintf('Summary: %d passed, %d failed', $GLOBALS['aauth_i18n_passes'], $GLOBALS['aauth_i18n_failures']));

if ($GLOBALS['aauth_i18n_failures'] > 0) {
    WP_CLI::error('AAuth i18n integration matrix failed.');
}

WP_CLI::success('AAuth i18n integration matrix passed.');
