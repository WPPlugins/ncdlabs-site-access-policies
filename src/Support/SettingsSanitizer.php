<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Sanitizes plugin settings that affect WebAuthn RP identity and similar trust surfaces.
 */
final class SettingsSanitizer
{
    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function sanitize(array $settings): array
    {
        $clean = [];

        if (array_key_exists('rp_name', $settings)) {
            $clean['rp_name'] = sanitize_text_field((string) $settings['rp_name']);
        }

        if (array_key_exists('rp_id', $settings)) {
            $rpId = $this->sanitizeRpId((string) $settings['rp_id']);
            if ($rpId !== null) {
                $clean['rp_id'] = $rpId;
            }
        }

        if (array_key_exists('allowed_origins', $settings)) {
            $clean['allowed_origins'] = $this->sanitizeOrigins($settings['allowed_origins']);
        }

        return $clean;
    }

    public function sanitizeRpId(string $rpId): ?string
    {
        $rpId = strtolower(trim($rpId));
        $rpId = preg_replace('/:\d+$/', '', $rpId) ?? '';
        if ($rpId === '' || str_contains($rpId, '/') || str_contains($rpId, ' ')) {
            return null;
        }

        $siteHost = strtolower((string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: ''));
        $siteHost = preg_replace('/:\d+$/', '', $siteHost) ?? '';
        if ($siteHost === '') {
            return null;
        }

        // RP ID must be the registrable domain or an exact host match / parent of the site host.
        if ($rpId === $siteHost || str_ends_with($siteHost, '.' . $rpId)) {
            return $rpId;
        }

        return null;
    }

    /**
     * @param mixed $origins
     * @return list<string>
     */
    public function sanitizeOrigins(mixed $origins): array
    {
        if (! is_array($origins)) {
            return [home_url()];
        }

        $siteHost = strtolower((string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: ''));
        $clean = [];
        foreach ($origins as $origin) {
            if (! is_string($origin)) {
                continue;
            }
            $origin = esc_url_raw(trim($origin));
            if ($origin === '') {
                continue;
            }
            $parts = wp_parse_url($origin);
            if (! is_array($parts)) {
                continue;
            }
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            if (! in_array($scheme, ['https', 'http'], true)) {
                continue;
            }
            // Production must be https; allow http only for local environments.
            if ($scheme === 'http' && wp_get_environment_type() !== 'local') {
                continue;
            }
            $host = strtolower((string) ($parts['host'] ?? ''));
            if ($host === '' || ($siteHost !== '' && $host !== $siteHost && ! str_ends_with($host, '.' . $siteHost))) {
                continue;
            }
            if (! empty($parts['user']) || ! empty($parts['pass'])) {
                continue;
            }
            $normalized = $scheme . '://' . $host;
            if (! empty($parts['port'])) {
                $normalized .= ':' . (int) $parts['port'];
            }
            $clean[] = $normalized;
        }

        return $clean !== [] ? array_values(array_unique($clean)) : [home_url()];
    }
}
