<?php

/**
 * The request, as the redirect needs it: method, path, query, headers. Built from the
 * superglobals once, or by hand in tests.
 */

declare(strict_types=1);

namespace QrRedirect\Redirect;

final class Request
{
    /**
     * @param array<string,mixed>  $query   The query string, as PHP parsed it.
     * @param array<string,string> $headers Lower-case names.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $uri,
        public readonly array $query,
        public readonly array $headers,
        public readonly string $remote_addr,
    ) {
    }

    public static function from_globals(): self
    {
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification -- read-only: the path is matched against known slugs, headers are classified, nothing is printed or stored raw.
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_') && is_scalar($value)) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        $query = wp_unslash($_GET);
        $request = new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            is_array($query) ? $query : [],
            $headers,
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        );
        // phpcs:enable
        return $request;
    }

    public function header(string $name): string
    {
        return trim((string) ($this->headers[strtolower($name)] ?? ''));
    }

    public function user_agent(): string
    {
        return mb_substr($this->header('user-agent'), 0, 512);
    }

    /** Sec-Purpose: prefetch (Chrome), Purpose: prefetch (Safari, older Chrome), X-Moz: prefetch (Firefox). */
    public function is_prefetch(): bool
    {
        foreach (['sec-purpose', 'purpose', 'x-purpose', 'x-moz'] as $name) {
            if (str_contains(strtolower($this->header($name)), 'prefetch') || str_contains(strtolower($this->header($name)), 'prerender')) {
                return true;
            }
        }
        return false;
    }

    /**
     * The value of ?src=…, whatever its case (?SRC=CARD from an upper-case QR): lower case,
     * letters, digits, dash and underscore, up to 40.
     */
    public function src(): ?string
    {
        foreach ($this->query as $key => $value) {
            if (strtolower((string) $key) === 'src' && is_scalar($value)) {
                $src = substr((string) preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)), 0, 40);
                return $src === '' ? null : $src;
            }
        }
        return null;
    }

    /**
     * The path relative to the site's home, lower case, without slashes at the ends, query
     * or fragment: "/blog/QR/?x=1" on a site at /blog → "qr". Null when the request is
     * outside the site's folder.
     */
    public function relative_path(string $home_path): ?string
    {
        $path = $this->uri;
        $cut = strcspn($path, '?#');
        $path = rawurldecode(substr($path, 0, $cut));
        $path = strtolower(trim((string) preg_replace('#/+#', '/', $path), '/'));
        $home = strtolower(trim($home_path, '/'));
        if ($home !== '') {
            if ($path === $home) {
                return '';
            }
            if (!str_starts_with($path, $home . '/')) {
                return null;
            }
            $path = substr($path, strlen($home) + 1);
        }
        // "Almost pretty" permalinks: /index.php/qr.
        if (str_starts_with($path, 'index.php/')) {
            $path = substr($path, 10);
        }
        return $path;
    }

    /** @return array<string,mixed> What filters receive: method, path, query, headers. */
    public function to_array(): array
    {
        return ['method' => $this->method, 'uri' => $this->uri, 'query' => $this->query, 'headers' => $this->headers];
    }
}
