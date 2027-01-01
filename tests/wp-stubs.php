<?php

declare(strict_types=1);

// phpcs:disable PSR1.Classes.ClassDeclaration, Squiz.Classes.ValidClassName, PSR1.Methods.CamelCapsMethodName, WordPress.Security.EscapeOutput -- WordPress-compatible test doubles and escaping-function stubs.

// Minimal WordPress stand-ins so plain PHPUnit (no WP test harness) can
// exercise logic that touches $wpdb/Config without booting WordPress.

if (! function_exists('get_file_data')) {
    function get_file_data(string $file, array $headers): array
    {
        $content = (string) file_get_contents($file);
        foreach ($headers as $key => $header) {
            preg_match('/^[ \\t\\/*#@]*' . preg_quote($header, '/') . ':\\s*(.*)$/m', $content, $matches);
            $headers[$key] = trim($matches[1] ?? '');
        }
        return $headers;
    }
}

if (! defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}

if (! defined('HOUR_IN_SECONDS')) {
    define('HOUR_IN_SECONDS', 3600);
}

if (! defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}

if (! defined('YEAR_IN_SECONDS')) {
    define('YEAR_IN_SECONDS', 365 * DAY_IN_SECONDS);
}

if (! function_exists('apply_filters')) {
    function apply_filters(string $tag, mixed $value, mixed ...$args): mixed
    {
        $callbacks = $GLOBALS['aauth_test_filters'][$tag] ?? [];

        if (! is_array($callbacks)) {
            return $value;
        }

        foreach ($callbacks as $callback) {
            if (is_callable($callback)) {
                $value = $callback($value, ...$args);
            }
        }

        return $value;
    }
}

if (! function_exists('current_time')) {
    function current_time(string $type, bool $gmt = false): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}

if (! function_exists('get_option')) {
    function get_option(string $option, mixed $default = false): mixed
    {
        if (array_key_exists($option, $GLOBALS['aauth_test_options'] ?? [])) {
            return $GLOBALS['aauth_test_options'][$option];
        }

        return $default;
    }
}


if (! function_exists('sanitize_key')) {
    function sanitize_key(string $key): string
    {
        return preg_replace('/[^a-z0-9_\-]/', '', strtolower($key)) ?? '';
    }
}

if (! class_exists('WP_User')) {
    class WP_User
    {
        public int $ID = 0;
        public string $user_login = '';
        public string $user_email = '';
        public string $user_pass = '';
        public string $display_name = '';
        public string $user_nicename = '';
        public string $locale = '';
        /** @var list<string> */
        public array $roles = ['subscriber'];

        /** @param array<string, mixed> $data */
        public function __construct(array $data = [])
        {
            foreach ($data as $key => $value) {
                if (property_exists($this, $key)) {
                    $this->{$key} = $value;
                }
            }
        }
    }
}


if (! function_exists('is_email')) {
    function is_email(string $email): string|false
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : false;
    }
}


if (! function_exists('esc_url_raw')) {
    function esc_url_raw(string $url): string
    {
        return trim($url);
    }
}

if (! function_exists('__')) {
    function __(string $text, string $domain = 'default'): string
    {
        $locale = function_exists('determine_locale') ? determine_locale() : ($GLOBALS['aauth_test_site_locale'] ?? 'en_US');
        $translations = $GLOBALS['aauth_test_translations'][$locale][$domain] ?? [];

        return is_array($translations) && isset($translations[$text]) ? (string) $translations[$text] : $text;
    }
}

if (! function_exists('update_option')) {
    function update_option(string $option, mixed $value, mixed $autoload = null): bool
    {
        $GLOBALS['aauth_test_options'][$option] = $value;

        return true;
    }
}

if (! function_exists('wp_unslash')) {
    function wp_unslash(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map('wp_unslash', $value);
        }

        return is_string($value) ? stripslashes($value) : $value;
    }
}

if (! function_exists('wp_json_encode')) {
    function wp_json_encode(mixed $value): string|false
    {
        return json_encode($value);
    }
}

if (! function_exists('sanitize_text_field')) {
    function sanitize_text_field(string $text): string
    {
        return trim(strip_tags($text));
    }
}

if (! function_exists('esc_html')) {
    function esc_html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (! function_exists('esc_attr')) {
    function esc_attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (! function_exists('esc_url')) {
    function esc_url(string $url): string
    {
        return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    }
}

if (! function_exists('esc_html__')) {
    function esc_html__(string $text, string $domain = 'default'): string
    {
        return esc_html(__($text, $domain));
    }
}

if (! function_exists('esc_attr__')) {
    function esc_attr__(string $text, string $domain = 'default'): string
    {
        return esc_attr(__($text, $domain));
    }
}

if (! function_exists('esc_html_e')) {
    function esc_html_e(string $text, string $domain = 'default'): void
    {
        echo esc_html(__($text, $domain));
    }
}

if (! function_exists('esc_attr_e')) {
    function esc_attr_e(string $text, string $domain = 'default'): void
    {
        echo esc_attr(__($text, $domain));
    }
}

if (! function_exists('home_url')) {
    function home_url(string $path = ''): string
    {
        return 'http://example.test' . $path;
    }
}

if (! function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'http://example.test/wp-admin/' . ltrim($path, '/');
    }
}

if (! function_exists('rest_url')) {
    function rest_url(string $path = ''): string
    {
        return 'http://example.test/wp-json/' . ltrim($path, '/');
    }
}

if (! function_exists('menu_page_url')) {
    function menu_page_url(string $menu_slug, bool $display = true): string
    {
        $url = 'http://example.test/wp-admin/options-general.php?page=' . $menu_slug;

        return $url;
    }
}

if (! function_exists('is_ssl')) {
    function is_ssl(): bool
    {
        return false;
    }
}

if (! function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return 1;
    }
}

if (! function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        return true;
    }
}

if (! function_exists('settings_fields')) {
    function settings_fields(string $option_group): void
    {
        echo '<input type="hidden" name="option_page" value="' . esc_attr($option_group) . '">';
    }
}

if (! function_exists('submit_button')) {
    /**
     * @param array<string, mixed>|null $other
     */
    function submit_button(?string $text = null, string $type = 'primary', string $name = 'submit', bool $wrap = true, ?array $other = null): void
    {
        echo '<button type="submit">' . esc_html($text ?? 'Save Changes') . '</button>';
    }
}

if (! function_exists('disabled')) {
    function disabled(bool $disabled, bool $current = true, bool $display = true): string
    {
        $text = $disabled === $current ? " disabled='disabled'" : '';

        if ($display) {
            echo $text;
        }

        return $text;
    }
}

if (! function_exists('checked')) {
    function checked(mixed $checked, mixed $current = true, bool $display = true): string
    {
        $text = (string) $checked === (string) $current ? " checked='checked'" : '';

        if ($display) {
            echo $text;
        }

        return $text;
    }
}

if (! function_exists('selected')) {
    function selected(mixed $selected, mixed $current = true, bool $display = true): string
    {
        $text = (string) $selected === (string) $current ? " selected='selected'" : '';

        if ($display) {
            echo $text;
        }

        return $text;
    }
}

if (! function_exists('wp_nonce_field')) {
    function wp_nonce_field(string $action = '-1', string $name = '_wpnonce', bool $referer = true, bool $display = true): string
    {
        $text = '<input type="hidden" name="' . esc_attr($name) . '" value="test-nonce">';

        if ($display) {
            echo $text;
        }

        return $text;
    }
}

if (! function_exists('add_query_arg')) {
    /**
     * @param array<string, string>|string $args
     */
    function add_query_arg(array|string $args, mixed $urlOrValue = '', ?string $url = null): string
    {
        if (is_string($args) && $url !== null) {
            return $url . (str_contains($url, '?') ? '&' : '?') . rawurlencode($args) . '=' . rawurlencode((string) $urlOrValue);
        }

        $target = is_string($urlOrValue) ? $urlOrValue : '';
        $query = is_array($args) ? http_build_query($args) : (string) $args;

        if ($target === '') {
            return '?' . $query;
        }

        return $target . (str_contains($target, '?') ? '&' : '?') . $query;
    }
}

if (! function_exists('wp_parse_url')) {
    function wp_parse_url(string $url, int $component = -1): mixed
    {
        return parse_url($url, $component);
    }
}

if (! function_exists('wp_kses_post')) {
    function wp_kses_post(string $content): string
    {
        return $content;
    }
}

if (! class_exists('WP_REST_Request')) {
    // phpcs:disable PSR1.Classes.ClassDeclaration, Squiz.Classes.ValidClassName, PSR1.Methods.CamelCapsMethodName -- WordPress test double.
    class WP_REST_Request
    {
        private array $headers = [];
        private string $body = '{}';

        public function set_header(string $key, string $value): void
        {
            $this->headers[strtolower($key)] = $value;
        }

        public function get_header(string $key): ?string
        {
            return $this->headers[strtolower($key)] ?? null;
        }

        public function set_body(string $body): void
        {
            $this->body = $body;
        }

        public function get_json_params(): array
        {
            return json_decode($this->body, true);
        }
    }
    // phpcs:enable
}

if (! class_exists('WP_Error')) {
    // phpcs:disable PSR1.Classes.ClassDeclaration, Squiz.Classes.ValidClassName, PSR1.Methods.CamelCapsMethodName -- WordPress test double.
    class WP_Error
    {
        public function __construct(private string $code = '', private string $message = '', private mixed $data = null)
        {
        }

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }

        public function get_error_data(): mixed
        {
            return $this->data;
        }
    }
    // phpcs:enable
}

if (! function_exists('get_locale')) {
    function get_locale(): string
    {
        return (string) ($GLOBALS['aauth_test_site_locale'] ?? 'en_US');
    }
}

if (! function_exists('determine_locale')) {
    function determine_locale(): string
    {
        $stack = $GLOBALS['aauth_test_locale_stack'] ?? [];

        if (is_array($stack) && $stack !== []) {
            return (string) $stack[array_key_last($stack)];
        }

        return get_locale();
    }
}

if (! function_exists('get_user_locale')) {
    /**
     * @param int|\WP_User $user
     */
    function get_user_locale($user = 0): string
    {
        if (is_object($user) && isset($user->locale) && is_string($user->locale) && $user->locale !== '') {
            return $user->locale;
        }

        return get_locale();
    }
}

if (! function_exists('switch_to_locale')) {
    function switch_to_locale(string $locale): bool
    {
        $current = determine_locale();

        if ($current === $locale) {
            return false;
        }

        $available = $GLOBALS['aauth_test_available_locales'] ?? ['en_US'];

        if (! is_array($available) || ! in_array($locale, $available, true)) {
            return false;
        }

        $GLOBALS['aauth_test_locale_stack'] ??= [];
        $GLOBALS['aauth_test_locale_stack'][] = $locale;

        return true;
    }
}

if (! function_exists('restore_previous_locale')) {
    function restore_previous_locale(): string|false
    {
        $stack = $GLOBALS['aauth_test_locale_stack'] ?? [];

        if (! is_array($stack) || $stack === []) {
            return false;
        }

        array_pop($stack);
        $GLOBALS['aauth_test_locale_stack'] = $stack;

        return determine_locale();
    }
}

if (! function_exists('wp_mail')) {
    function wp_mail(string $to, string $subject, string $message, array|string $headers = '', array $attachments = []): bool
    {
        if (! empty($GLOBALS['aauth_test_wp_mail_throws'])) {
            throw new \RuntimeException('Mail transport failed.');
        }

        $GLOBALS['aauth_test_mail'][] = [
            'to' => $to,
            'subject' => $subject,
            'message' => $message,
            'locale' => function_exists('determine_locale') ? determine_locale() : '',
        ];

        return (bool) ($GLOBALS['aauth_test_wp_mail_result'] ?? true);
    }
}
