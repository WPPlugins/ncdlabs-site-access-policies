<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Detects common non-production hostnames for no-index recommendations.
 */
final class StagingHostDetector
{
    public const HINTS = ['staging', 'dev', 'test', 'preview', 'qa', 'uat', 'beta', 'sandbox'];

    public function isNonProductionHost(?string $host = null): bool
    {
        $host = strtolower($host ?? RequestVars::server('HTTP_HOST'));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;

        foreach (explode('.', $host) as $label) {
            foreach (self::HINTS as $hint) {
                if (preg_match('/(?:^|[-_])' . preg_quote($hint, '/') . '(?:[0-9]+)?(?:[-_]|$)/', $label)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<array{id:string,severity:string,message:string}>
     */
    public function recommendations(?string $host = null): array
    {
        $host = strtolower($host ?? RequestVars::server('HTTP_HOST'));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        $tips = [];

        if ($this->isNonProductionHost($host)) {
            $tips[] = [
                'id' => 'staging_host',
                'severity' => 'info',
                'message' => sprintf(
                    /* translators: %s: hostname */
                    __('Hostname "%s" looks like a non-production environment. Enable no-index on protecting policies and keep search engines out.', 'ncdlabs-site-access-policies'),
                    $host
                ),
            ];
        }

        if (! is_ssl() && wp_get_environment_type() !== 'local') {
            $tips[] = [
                'id' => 'https',
                'severity' => 'warning',
                'message' => __('HTTPS is required for passkeys and secure session cookies in production.', 'ncdlabs-site-access-policies'),
            ];
        }

        $blogPublic = (string) get_option('blog_public', '1');
        if ($this->isNonProductionHost($host) && $blogPublic === '1') {
            $tips[] = [
                'id' => 'blog_public',
                'severity' => 'warning',
                'message' => __('WordPress “Search engine visibility” is still set to allow indexing. Discourage search engines in Settings → Reading for staging sites.', 'ncdlabs-site-access-policies'),
            ];
        }

        if ($tips === []) {
            $tips[] = [
                'id' => 'ok',
                'severity' => 'success',
                'message' => __('No staging-specific recommendations right now.', 'ncdlabs-site-access-policies'),
            ];
        }

        return $tips;
    }
}
