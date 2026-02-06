<?php
declare(strict_types=1);

namespace App;

final class HttpClient
{
    public function get(string $url, int $timeoutSeconds = 15): array
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'User-Agent: SEOAnalyzer/1.0',
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language: ru,en;q=0.8',
                'Connection: close',
            ],
        ]);

        $start = microtime(true);
        $raw = curl_exec($ch);
        $timeMs = (int)round((microtime(true) - $start) * 1000);

        $errNo = curl_errno($ch);
        $err = curl_error($ch);

        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        if ($raw === false || $errNo) {
            return ['ok' => false, 'status' => 0, 'headers' => [], 'body' => '', 'time_ms' => $timeMs, 'error' => $err ?: 'curl error'];
        }

        $headerRaw = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);

        $blocks = preg_split("/\r\n\r\n/", trim($headerRaw));
        $last = end($blocks);
        $lines = preg_split("/\r\n/", (string)$last);

        $headers = [];
        foreach ($lines as $line) {
            $pos = strpos($line, ':');
            if ($pos === false) continue;
            $k = strtolower(trim(substr($line, 0, $pos)));
            $v = trim(substr($line, $pos + 1));
            if (!isset($headers[$k])) $headers[$k] = $v;
        }

        return [
            'ok' => $status >= 200 && $status < 400,
            'status' => $status,
            'headers' => $headers,
            'body' => (string)$body,
            'time_ms' => $timeMs,
            'error' => null,
        ];
    }
}
