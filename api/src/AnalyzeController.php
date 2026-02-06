<?php
declare(strict_types=1);

namespace App;

final class AnalyzeController
{
    public function handle(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['error' => 'Method not allowed'], 405);
        }

        $raw = file_get_contents('php://input') ?: '';
        $payload = json_decode($raw, true);

        $url = is_array($payload) ? (string)($payload['url'] ?? '') : '';
        $maxPages = is_array($payload) ? (int)($payload['max_pages'] ?? 80) : 80;
        $maxDepth = is_array($payload) ? (int)($payload['max_depth'] ?? 3) : 3;

        $maxPages = max(1, min(300, $maxPages));
        $maxDepth = max(0, min(8, $maxDepth));

        $start = Url::normalize($url);
        if (!$start) {
            $this->json(['error' => 'Некорректный URL. Пример: https://example.com'], 400);
        }
        if (!Url::isSafe($start)) {
            $this->json(['error' => 'URL заблокирован политикой безопасности (локальные/приватные IP или localhost).'], 400);
        }

        $http = new HttpClient();

        $inspector = new SiteInspector($http);
        $checks = $inspector->inspect($start);

        $crawler = new Crawler($http);
        $result = $crawler->crawl($start, $maxPages, $maxDepth);


        // duplicates (by title+description among 2xx)
        $dupGroups = [];
        $dupPages = 0;
        if (isset($result['pages']) && is_array($result['pages'])) {
            foreach ($result['pages'] as $p) {
                $code = (int)($p['status_code'] ?? 0);
                if ($code < 200 || $code >= 300) continue;

                $title = (string)($p['title'] ?? '');
                $desc = (string)($p['description'] ?? '');
                $key = mb_strtolower(trim($title)) . '||' . mb_strtolower(trim($desc));
                if (trim($title) === '' && trim($desc) === '') continue;

                $dupGroups[$key] = $dupGroups[$key] ?? [];
                $dupGroups[$key][] = (string)($p['url'] ?? '');
            }
        }

        $groupCount = 0;
        foreach ($dupGroups as $key => $urls) {
            if (count($urls) >= 2) {
                $groupCount++;
                $dupPages += count($urls);
            } else {
                unset($dupGroups[$key]);
            }
        }

        // attach checks + aggregates from crawl
        $result['checks'] = $checks;
        $result['checks']['images'] = $result['meta']['images'] ?? null;
        $result['checks']['broken_links'] = $result['meta']['broken_links'] ?? null;
        $result['checks']['duplicates'] = [
            'groups' => $groupCount,
            'duplicate_pages' => $dupPages,
        ];

        $this->json($result, 200);
    }

    private function json(array $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }
}
