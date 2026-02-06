<?php
declare(strict_types=1);

namespace App;

final class SiteInspector
{
    public function __construct(
        private readonly HttpClient $http
    ) {}

    public function inspect(string $startUrl): array
    {
        $p = parse_url($startUrl);
        $scheme = (string)($p['scheme'] ?? 'https');
        $host = (string)($p['host'] ?? '');
        $port = isset($p['port']) ? ':' . (int)$p['port'] : '';
        $base = $scheme . '://' . $host . $port;

        $httpsBase = 'https://' . $host . $port;
        $httpBase = 'http://' . $host . $port;

        $robots = $this->checkTextFile($httpsBase . '/robots.txt', 200_000);
        // если robots на https не найден, пробуем на текущей схеме
        if (!$robots['exists'] && $base !== $httpsBase) {
            $robots = $this->checkTextFile($base . '/robots.txt', 200_000);
        }

        $sitemap = $this->checkSitemap($httpsBase . '/sitemap.xml', 500_000);
        if (!$sitemap['exists'] && $base !== $httpsBase) {
            $sitemap = $this->checkSitemap($base . '/sitemap.xml', 500_000);
        }

        $ssl = $this->checkSsl($httpsBase . '/');
        $redirect = $this->checkHttpToHttpsRedirect($httpBase . '/', $httpsBase);

        return [
            'robots' => $robots,
            'sitemap' => $sitemap,
            'ssl' => $ssl,
            'redirect' => $redirect,
        ];
    }

    private function checkTextFile(string $url, int $maxBytes): array
    {
        $res = $this->http->get($url, 12);
        $status = (int)($res['status'] ?? 0);
        $body = (string)($res['body'] ?? '');
        $size = strlen($body);

        return [
            'url' => $url,
            'exists' => ($status >= 200 && $status < 300),
            'status' => $status,
            'size_bytes' => $size,
            'truncated' => $size > $maxBytes,
        ];
    }

    private function checkSitemap(string $url, int $maxBytes): array
    {
        $res = $this->http->get($url, 12);
        $status = (int)($res['status'] ?? 0);
        $body = (string)($res['body'] ?? '');
        $size = strlen($body);

        $count = 0;
        if ($status >= 200 && $status < 300 && $body !== '') {
            $sample = ($size > $maxBytes) ? substr($body, 0, $maxBytes) : $body;
            $count = preg_match_all('/<loc>\s*[^<]+\s*<\/loc>/i', $sample) ?: 0;
        }

        return [
            'url' => $url,
            'exists' => ($status >= 200 && $status < 300),
            'status' => $status,
            'size_bytes' => $size,
            'url_count' => $count,
            'truncated' => $size > $maxBytes,
        ];
    }

    private function checkSsl(string $httpsUrl): array
    {
        $res = $this->http->get($httpsUrl, 12);
        $status = (int)($res['status'] ?? 0);

        return [
            'https_url' => $httpsUrl,
            'https_ok' => ($status >= 200 && $status < 400),
            'https_status' => $status,
        ];
    }

    private function checkHttpToHttpsRedirect(string $httpUrl, string $httpsBase): array
    {
        $res = $this->http->get($httpUrl, 12);
        $status = (int)($res['status'] ?? 0);
        $headers = is_array($res['headers'] ?? null) ? $res['headers'] : [];

        $loc = $headers['location'] ?? null;
        $ok = false;

        if (in_array($status, [301, 302, 303, 307, 308], true) && is_string($loc) && $loc !== '') {
            // absolute or relative
            $abs = $loc;
            if (str_starts_with($loc, '/')) {
                $abs = $httpsBase . $loc;
            }
            // accept redirect to https (same host) or httpsBase prefix
            $ok = (stripos($abs, $httpsBase) === 0) || (stripos($abs, 'https://') === 0);
        }

        return [
            'http_url' => $httpUrl,
            'http_status' => $status,
            'location' => $loc,
            'ok' => $ok,
        ];
    }
}
