<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Downloads this plugin's language pack from wordpress.org when the site/user
 * locale is not English and a GlotPress pack is available.
 *
 * Bundled files under languages/ remain a fallback via load_plugin_textdomain.
 */
final class PluginLanguagePackService
{
    public const OPTION_KEY = 'wpapm_language_pack_locale';

    private const DOMAIN = 'ncdlabs-site-access-policies';

    /**
     * Ensure a language pack is present for the current WordPress locale.
     *
     * Soft-fails on network, filesystem, or API errors.
     */
    public function ensureForCurrentLocale(): void
    {
        try {
            $locale = function_exists('determine_locale')
                ? determine_locale()
                : get_locale();
            $locale = is_string($locale) ? $locale : 'en_US';
            $version = defined('WPAPM_VERSION') ? (string) WPAPM_VERSION : '';

            if ($this->shouldSkipLocale($locale)) {
                $this->rememberAttempt($locale, $version, 'skipped');

                return;
            }

            if (! $this->needsEnsure($locale, $version)) {
                return;
            }

            if ($this->hasLocalTranslation($locale)) {
                $this->rememberAttempt($locale, $version, 'local');

                return;
            }

            if (! $this->canModifyFiles()) {
                $this->rememberAttempt($locale, $version, 'blocked');

                return;
            }

            $downloaded = $this->downloadFromApi($locale, $version);
            $this->rememberAttempt($locale, $version, $downloaded ? 'installed' : 'missing');
        } catch (\Throwable) {
            // Never block activation or admin bootstrap.
        }
    }

    public function shouldSkipLocale(string $locale): bool
    {
        return $locale === '' || $locale === 'en_US';
    }

    /**
     * True when locale or plugin version changed since the last attempt.
     */
    public function needsEnsure(string $locale, string $version): bool
    {
        $stored = get_option(self::OPTION_KEY, null);
        if (! is_array($stored)) {
            return true;
        }

        return ($stored['locale'] ?? '') !== $locale
            || ($stored['version'] ?? '') !== $version;
    }

    /**
     * True when a .mo or .l10n.php exists in WP_LANG_DIR/plugins or plugin languages/.
     */
    public function hasLocalTranslation(string $locale): bool
    {
        $domain = self::DOMAIN;
        $candidates = [];

        if (defined('WP_LANG_DIR')) {
            $candidates[] = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.mo';
            $candidates[] = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.l10n.php';
        }

        if (defined('WPAPM_PLUGIN_DIR')) {
            $candidates[] = WPAPM_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.mo';
            $candidates[] = WPAPM_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.l10n.php';
        }

        foreach ($candidates as $path) {
            if (is_readable($path)) {
                return true;
            }
        }

        return false;
    }

    private function canModifyFiles(): bool
    {
        if (function_exists('wp_is_file_mod_allowed')
            && ! wp_is_file_mod_allowed('download_language_pack')
        ) {
            return false;
        }

        return true;
    }

    private function downloadFromApi(string $locale, string $version): bool
    {
        if (! function_exists('translations_api')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/translation-install.php';
        }

        if (! class_exists(\Language_Pack_Upgrader::class, false)) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        }

        $api = translations_api(
            'plugins',
            [
                'slug' => self::DOMAIN,
                'version' => $version !== '' ? $version : '0.0.0',
            ]
        );

        if (is_wp_error($api) || empty($api['translations']) || ! is_array($api['translations'])) {
            return false;
        }

        $match = null;
        foreach ($api['translations'] as $translation) {
            if (! is_array($translation)) {
                continue;
            }
            if (($translation['language'] ?? '') === $locale
                && ! empty($translation['package'])
            ) {
                $match = $translation;
                break;
            }
        }

        if ($match === null) {
            return false;
        }

        $update = (object) [
            'type' => 'plugin',
            'slug' => self::DOMAIN,
            'language' => $match['language'],
            'version' => $match['version'] ?? $version,
            'updated' => $match['updated'] ?? '',
            'package' => $match['package'],
            'autoupdate' => true,
        ];

        $skin = new \Automatic_Upgrader_Skin();
        $upgrader = new \Language_Pack_Upgrader($skin);
        $results = $upgrader->bulk_upgrade([$update], ['clear_update_cache' => false]);

        if (! is_array($results) || $results === []) {
            return false;
        }

        $result = $results[0];
        if (! $result || is_wp_error($result)) {
            return false;
        }

        return true;
    }

    /**
     * @param 'skipped'|'local'|'installed'|'missing'|'blocked' $status
     */
    private function rememberAttempt(string $locale, string $version, string $status): void
    {
        update_option(
            self::OPTION_KEY,
            [
                'locale' => $locale,
                'version' => $version,
                'status' => $status,
            ],
            false
        );
    }
}
