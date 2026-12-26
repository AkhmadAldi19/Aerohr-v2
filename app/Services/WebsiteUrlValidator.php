<?php

namespace App\Services;

class WebsiteUrlValidator
{
    /**
     * Validate a user-configurable destination URL.
     * Allows:
     * - Safe internal path starting with single '/' (e.g. '/careers', '/resources/blog')
     * - Safe in-page anchor starting with '#' followed by identifier (e.g. '#features', '#pricing')
     * - External http:// or https:// URL when $allowExternal is true
     *
     * Rejects:
     * - Empty / bare '#'
     * - Control characters or whitespace-obfuscated schemes
     * - javascript:, data:, vbscript:, file:, blob:
     * - Protocol-relative URLs (//evil.example)
     */
    public static function isSafe(?string $url, bool $allowExternal = true, bool $allowAnchor = true): bool
    {
        if (! is_string($url)) {
            return false;
        }

        // Reject any ASCII control characters (including CR, LF, TAB, NUL)
        if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || $trimmed === '#') {
            return false;
        }

        // Reject protocol-relative URLs
        if (str_starts_with($trimmed, '//')) {
            return false;
        }

        // Reject backslashes (browser normalization bypasses like /\evil.com)
        if (str_contains($trimmed, '\\')) {
            return false;
        }

        // Internal fragment anchor (#features, #pricing, etc.)
        if (str_starts_with($trimmed, '#')) {
            return $allowAnchor && preg_match('/^#[A-Za-z][A-Za-z0-9_-]{0,63}$/', $trimmed) === 1;
        }

        // Internal relative path (/careers, /#pricing, /resources/abc)
        if (str_starts_with($trimmed, '/')) {
            return ! str_contains($trimmed, '..') && ! str_contains(strtolower($trimmed), 'javascript:');
        }

        if (! $allowExternal) {
            return false;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        $host = parse_url($trimmed, PHP_URL_HOST);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        return is_string($host) && $host !== '' && filter_var($trimmed, FILTER_VALIDATE_URL) !== false;
    }

    public static function sanitize(?string $url, string $fallback = '/', bool $allowExternal = true, bool $allowAnchor = true): string
    {
        if (self::isSafe($url, $allowExternal, $allowAnchor)) {
            return trim((string) $url);
        }

        return $fallback;
    }

    public static function isExternal(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $host !== '' && $host !== $appHost && ! in_array($host, ['localhost', '127.0.0.1'], true);
    }
}
