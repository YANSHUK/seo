<?php
declare(strict_types=1);

namespace App;

use DOMDocument;
use DOMXPath;

final class Crawler
{
    public function __construct(
        private readonly HttpClient $http
    ) {}

    public function crawl(string $startUrl, int $maxPages, int $maxDepth): array
    {
        $startUrl = Url::stripFragment($startUrl);
        $startParts = parse_url($startUrl);
        $host = strtolower((string)($startParts['host'] ?? ''));

        $queue = [];
        $seen = [];

        $pages = [];
        $internalLinksTotal = 0;

        // aggregates
        $imgTotal = 0;
        $imgMissingAlt = 0;
        

        $enqueue = function(string $url, int $depth) use (&$queue, &$seen, $host): void {
            $url = Url::stripFragment($url);
            $p = parse_url($url);
            $h = strtolower((string)($p['host'] ?? ''));
            if ($h === '' || $h !== $host) return;

            if (!isset($seen[$url])) {
                $seen[$url] = true;
                $queue[] = ['url' => $url, 'depth' => $depth];
            }
        };

        $enqueue($startUrl, 0);

        while (!empty($queue) && count($pages) < $maxPages) {
            $item = array_shift($queue);
            $url = (string)$item['url'];
            $depth = (int)$item['depth'];

            $resp = $this->http->get($url, 15);

            $status = (int)($resp['status'] ?? 0);
            $timeMs = (int)($resp['time_ms'] ?? 0);
            $body = (string)($resp['body'] ?? '');

            $title = null;
            $desc = null;

            $headings = ['h1'=>[], 'h2'=>[], 'h3'=>[], 'h4'=>[], 'h5'=>[], 'h6'=>[]];
            $headingsCount = ['h1'=>0, 'h2'=>0, 'h3'=>0, 'h4'=>0, 'h5'=>0, 'h6'=>0];

            $internalLinks = [];
            $images = ['total'=>0,'missing_alt'=>0];

            if ($body !== '' && $status > 0) {
                $dom = new DOMDocument();
                libxml_use_internal_errors(true);
                $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $body);
                libxml_clear_errors();

                if ($loaded) {
                    $xpath = new DOMXPath($dom);

                    $t = $xpath->query('//title')->item(0);
                    if ($t) $title = $this->norm($t->textContent ?? '');

                    $d = $xpath->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]/@content')->item(0);
                    if ($d) $desc = $this->norm($d->nodeValue ?? '');

                    for ($lvl = 1; $lvl <= 6; $lvl++) {
                        $arr = $this->extractHeadings($xpath, $lvl, 50);
                        $headings['h'.$lvl] = $arr;
                        $headingsCount['h'.$lvl] = count($arr);
                    }

                    // internal links (same host)
                    $aNodes = $xpath->query('//a[@href]');
                    if ($aNodes) {
                        foreach ($aNodes as $a) {
                            $href = trim((string)$a->getAttribute('href'));
                            if ($href === '') continue;

                            $abs = Url::absolutize($url, $href);
                            if (!$abs) continue;

                            $abs = Url::stripFragment($abs);
                            $norm = Url::normalize($abs);
                            if (!$norm) continue;

                            $p = parse_url($norm);
                            $h = strtolower((string)($p['host'] ?? ''));
                            if ($h !== $host) continue;

                            $internalLinks[] = $norm;
                        }
                    }

                    // images
                    $imgNodes = $xpath->query('//img[@src]');
                    if ($imgNodes) {
                        foreach ($imgNodes as $img) {
                            $src = trim((string)$img->getAttribute('src'));
                            if ($src === '') continue;

                            $absImg = Url::absolutize($url, $src);
                            if (!$absImg) continue;

                            $images['total']++;

                            $alt = trim((string)$img->getAttribute('alt'));
                            if ($alt === '') $images['missing_alt']++;

                                                    }
                    }
                }
            }

            $internalLinks = array_values(array_unique($internalLinks));
            $internalLinksTotal += count($internalLinks);

            // BFS enqueue
            if ($depth < $maxDepth) {
                foreach ($internalLinks as $u) {
                    $enqueue($u, $depth + 1);
                }
            }

            // aggregates
            $imgTotal += (int)$images['total'];
            $imgMissingAlt += (int)$images['missing_alt'];
            

            $pages[] = [
                'url' => $url,
                'status_code' => $status,
                'time_ms' => $timeMs,

                'title' => ($title !== null && $title !== '') ? $title : null,
                'description' => ($desc !== null && $desc !== '') ? $desc : null,

                'headings_count' => $headingsCount,
                'headings' => $headings,

                'internal_links_count' => count($internalLinks),
                'internal_links_sample' => array_slice($internalLinks, 0, 50),

                'images' => $images,

                'depth' => $depth,
                'click_depth' => $depth,
                'url_depth' => $this->urlDepth($url),
            ];

            // маленькая пауза, чтобы не долбить сайты
            usleep(120000);
        }

        $pagesOk = 0;
        foreach ($pages as $p) {
            $code = (int)($p['status_code'] ?? 0);
            if ($code >= 200 && $code < 300) $pagesOk++;
        }

        // broken internal links detection based on crawled pages (fast and safe)
        $statusMap = [];
        foreach ($pages as $p) {
            $u = (string)($p['url'] ?? '');
            if ($u !== '') $statusMap[$u] = (int)($p['status_code'] ?? 0);
        }

        $brokenTotal = 0;
        $checkedTotal = 0;

        foreach ($pages as $i => $p) {
            $broken = 0;
            $sample = is_array($p['internal_links_sample'] ?? null) ? $p['internal_links_sample'] : [];
            foreach ($sample as $u) {
                $checkedTotal++;
                if (isset($statusMap[$u]) && $statusMap[$u] >= 400) {
                    $broken++;
                }
            }
            $brokenTotal += $broken;
            $pages[$i]['broken_internal_links_count'] = $broken;
        }

        return [
            'meta' => [
                'host' => $host,
                'pages_total' => count($pages),
                'pages_ok' => $pagesOk,
                'internal_links_total' => $internalLinksTotal,
                'limits' => [
                    'max_pages' => $maxPages,
                    'max_depth' => $maxDepth,
                ],
                'images' => [
                    'total' => $imgTotal,
                    'missing_alt' => $imgMissingAlt,
                ],
                'broken_links' => [
                    'checked_internal' => $checkedTotal,
                    'broken_internal' => $brokenTotal,
                ],
            ],
            'pages' => $pages,
        ];
    }

    private function norm(string $s): string
    {
        $s = trim($s);
        if ($s === '') return '';
        $s = preg_replace('/\s+/u', ' ', $s);
        return trim((string)$s);
    }

    private function extractHeadings(DOMXPath $xpath, int $level, int $limit = 50): array
    {
        $nodes = $xpath->query('//h' . $level);
        $out = [];

        if ($nodes) {
            foreach ($nodes as $n) {
                $t = $this->norm((string)($n->textContent ?? ''));
                if ($t === '') continue;
                $out[] = $t;
                if (count($out) >= $limit) break;
            }
        }

        // unique by lowercase (preserve order)
        $seen = [];
        $uniq = [];
        foreach ($out as $t) {
            $k = mb_strtolower($t);
            if (isset($seen[$k])) continue;
            $seen[$k] = true;
            $uniq[] = $t;
        }

        return $uniq;
    }

    private function urlDepth(string $url): int
    {
        $p = parse_url($url);
        $path = (string)($p['path'] ?? '/');
        $path = trim($path, '/');
        if ($path === '') return 0;
        $parts = array_values(array_filter(explode('/', $path), fn($x) => $x !== ''));
        return count($parts);
    }
}
