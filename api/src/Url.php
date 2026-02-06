<?php
declare(strict_types=1);

namespace App;

final class Url
{
    public static function normalize(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') return null;

        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }

        $parts = @parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) return null;

        $scheme = strtolower((string)$parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') return null;

        $host = strtolower((string)$parts['host']);
        $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        if ($path === '') $path = '/';
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';

        return $scheme . '://' . $host . $port . $path . $query;
    }

    public static function stripFragment(string $url): string
    {
        $p = parse_url($url);
        if (!$p) return $url;

        $scheme = $p['scheme'] ?? 'https';
        $host = $p['host'] ?? '';
        $port = isset($p['port']) ? ':' . (int)$p['port'] : '';
        $path = $p['path'] ?? '/';
        $query = isset($p['query']) ? '?' . $p['query'] : '';

        return $scheme . '://' . $host . $port . $path . $query;
    }

    public static function absolutize(string $baseUrl, string $href): ?string
    {
        $href = trim($href);
        if ($href === '') return null;

        if (preg_match('~^(mailto:|tel:|javascript:|viber:|whatsapp:|tg:|telegram:|skype:|sms:)~i', $href)) {
            return null;
        }

        if (preg_match('~^https?://~i', $href)) return $href;

        if (str_starts_with($href, '//')) {
            $b = parse_url($baseUrl);
            $scheme = $b['scheme'] ?? 'https';
            return $scheme . ':' . $href;
        }

        $b = parse_url($baseUrl);
        if (!$b || empty($b['scheme']) || empty($b['host'])) return null;

        $scheme = $b['scheme'];
        $host = $b['host'];
        $port = isset($b['port']) ? ':' . (int)$b['port'] : '';

        $basePath = $b['path'] ?? '/';
        $dir = preg_replace('~/[^/]*$~', '/', $basePath);

        $path = str_starts_with($href, '/') ? $href : ($dir . $href);

        $segments = explode('/', $path);
        $out = [];
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') { array_pop($out); continue; }
            $out[] = $seg;
        }
        $normPath = '/' . implode('/', $out);

        return $scheme . '://' . $host . $port . $normPath;
    }

    public static function isSafe(string $url): bool
    {
        $p = @parse_url($url);
        if (!$p || empty($p['host']) || empty($p['scheme'])) return false;

        $scheme = strtolower((string)$p['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') return false;

        $host = strtolower((string)$p['host']);
        if ($host === 'localhost') return false;

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return !self::isLocalOrPrivateIp($host);
        }

        $ips = self::resolveIps($host);
        if (!$ips) return false;

        foreach ($ips as $ip) {
            if (self::isLocalOrPrivateIp($ip)) return false;
        }

        return true;
    }

    private static function resolveIps(string $host): array
    {
        $ips = [];

        $a = @dns_get_record($host, DNS_A);
        if (is_array($a)) {
            foreach ($a as $rec) {
                if (!empty($rec['ip'])) $ips[] = $rec['ip'];
            }
        }

        $aaaa = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $rec) {
                if (!empty($rec['ipv6'])) $ips[] = $rec['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    private static function isLocalOrPrivateIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            if ($long === false) return true;

            $ranges = [
                ['0.0.0.0', '0.255.255.255'],
                ['10.0.0.0', '10.255.255.255'],
                ['127.0.0.0', '127.255.255.255'],
                ['169.254.0.0', '169.254.255.255'],
                ['172.16.0.0', '172.31.255.255'],
                ['192.168.0.0', '192.168.255.255'],
                ['224.0.0.0', '239.255.255.255'],
                ['240.0.0.0', '255.255.255.255'],
            ];

            foreach ($ranges as [$s, $e]) {
                if ($long >= ip2long($s) && $long <= ip2long($e)) return true;
            }
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $lower = strtolower($ip);
            if ($lower === '::1') return true;
            if (str_starts_with($lower, 'fe80:')) return true;
            if (str_starts_with($lower, 'fc') || str_starts_with($lower, 'fd')) return true;
            return false;
        }

        return true;
    }
}
