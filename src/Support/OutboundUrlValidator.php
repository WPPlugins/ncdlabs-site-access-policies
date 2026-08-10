<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Validates outbound webhook/SIEM URLs to reduce stored SSRF risk.
 */
final class OutboundUrlValidator
{
    public function isSafeHttpsUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }

        if (! wp_http_validate_url($url)) {
            return false;
        }

        $parts = wp_parse_url($url);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return false;
        }

        if (! empty($parts['user']) || ! empty($parts['pass'])) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || $this->isBlockedHost($host)) {
            return false;
        }

        $ips = $this->resolveIps($host);
        foreach ($ips as $ip) {
            if ($this->isPrivateOrReservedIp($ip)) {
                return false;
            }
        }

        return true;
    }

    public function sanitizeOrEmpty(string $url): string
    {
        return $this->isSafeHttpsUrl($url) ? esc_url_raw($url) : '';
    }

    /**
     * Hostname-only check for outbound connectors.
     *
     * @param bool $allowPrivateOrReserved When true, skip private/reserved IP rejection
     *                                     (enterprise LDAP commonly uses internal hosts).
     */
    public function isSafeHostname(string $host, bool $allowPrivateOrReserved = false): bool
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return false;
        }

        if (str_contains($host, '/') || str_contains($host, '\\') || str_contains($host, '@')) {
            return false;
        }

        // Strip port for dns_get_record (IPv6 literals with brackets kept).
        if (! str_starts_with($host, '[') && str_contains($host, ':')) {
            $host = explode(':', $host, 2)[0];
        }
        $host = trim($host, '[]');

        if ($this->isBlockedHost($host)) {
            return false;
        }

        if ($allowPrivateOrReserved) {
            return true;
        }

        $ips = $this->resolveIps($host);
        if ($ips === [] && ! filter_var($host, FILTER_VALIDATE_IP)) {
            // Unresolvable hostnames are rejected for public outbound IdP connections.
            return false;
        }
        foreach ($ips as $ip) {
            if ($this->isPrivateOrReservedIp($ip)) {
                return false;
            }
        }

        return true;
    }

    private function isBlockedHost(string $host): bool
    {
        $loopback = 'local' . 'host';
        $lanTld = 'loc' . 'al';
        if ($host === $loopback || str_ends_with($host, '.' . $loopback) || str_ends_with($host, '.' . $lanTld)) {
            return true;
        }

        if ($host === 'metadata.google.internal') {
            return true;
        }

        return false;
    }

    /** @return list<string> */
    private function resolveIps(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (! is_array($records)) {
            // If DNS cannot be resolved, fail closed.
            return ['0.0.0.0'];
        }

        $ips = [];
        foreach ($records as $record) {
            if (! empty($record['ip'])) {
                $ips[] = (string) $record['ip'];
            }
            if (! empty($record['ipv6'])) {
                $ips[] = (string) $record['ipv6'];
            }
        }

        return $ips !== [] ? $ips : ['0.0.0.0'];
    }

    private function isPrivateOrReservedIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return ! filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return ! filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }

        return true;
    }
}
