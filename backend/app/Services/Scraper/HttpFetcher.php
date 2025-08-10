<?php

namespace App\Services\Scraper;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class HttpFetcher
{
    private Client $client;
    private int $timeout;
    private int $connectTimeout;
    private int $maxRetries;
    private int $maxRedirects;
    private int $cacheTtlMinutes;
    private array $userAgents;
    private array $acceptLangs;
    private int $uaIdx = 0;
    private int $alIdx = 0;

    /** host => last-hit microtime */
    private static array $hostLastHitAt = [];
    private int $minDelayMs;
    private int $maxDelayMs;

    private bool $respectRobots;
    private ?string $proxyServiceUrl;

    public function __construct()
    {
        $this->timeout = (int) env('SCRAPER_TIMEOUT', 45); // Increased from 30 to 45
        $this->connectTimeout = (int) env('SCRAPER_CONNECT_TIMEOUT', 15); // Increased from 10 to 15
        $this->maxRetries = (int) env('SCRAPER_MAX_RETRIES', 3);
        $this->maxRedirects = (int) env('SCRAPER_MAX_REDIRECTS', 5);
        $this->cacheTtlMinutes = (int) env('SCRAPER_CACHE_MINUTES', 360);
        $this->minDelayMs = (int) env('SCRAPER_MIN_DELAY_MS', 200);
        $this->maxDelayMs = (int) env('SCRAPER_MAX_DELAY_MS', 600);
        $this->respectRobots = (bool) env('SCRAPER_RESPECT_ROBOTS', false);
        $this->proxyServiceUrl = env('PROXY_API_URL', null);

        $this->userAgents = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 13_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
            'Mozilla/5.0 (X11; Linux x86_64; rv:127.0) Gecko/20100101 Firefox/127.0',
        ];
        $this->acceptLangs = [
            'en-US,en;q=0.9',
            'en-GB,en;q=0.9',
            'ar-EG,ar;q=0.9,en;q=0.8',
        ];

        $stack = HandlerStack::create();
        // retries
        $stack->push(Middleware::retry(
            function ($retries, RequestInterface $request, ?ResponseInterface $response = null, ?RequestException $exception = null) {
                if ($retries >= $this->maxRetries)
                    return false;
                if ($exception instanceof ConnectException)
                    return true;
                $code = $response?->getStatusCode();
                if ($code && ($code === 429 || $code === 408 || $code === 425 || ($code >= 500 && $code < 600)))
                    return true;
                return false;
            },
            function ($retries) {
                return (int) (400 * (2 ** $retries) + random_int(0, 250)); }
        ));
        // polite delay + headers
        $stack->push(Middleware::mapRequest(function (RequestInterface $request) {
            $this->politeDelay((string) $request->getUri());
            if (!$request->hasHeader('User-Agent')) {
                $request = $request->withHeader('User-Agent', $this->nextUA());
            }
            if (!$request->hasHeader('Accept-Language')) {
                $request = $request->withHeader('Accept-Language', $this->nextAL());
            }
            return $request;
        }));

        $this->client = new Client([
            'timeout' => $this->timeout,
            'connect_timeout' => $this->connectTimeout,
            'handler' => $stack,
            'http_errors' => false,
            'allow_redirects' => ['max' => $this->maxRedirects, 'track_redirects' => true],
            'headers' => [
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Cache-Control' => 'no-cache',
                'Upgrade-Insecure-Requests' => '1',
                'DNT' => '1',
            ],
        ]);
    }

    public function getHtml(string $url, bool $useCacheHeaders = true): ?string
    {
        if ($this->respectRobots && !$this->robotsAllow($url)) {
            Log::info('robots disallow', ['url' => $url]);
            return null;
        }

        $opts = [];
        if ($useCacheHeaders) {
            if ($etag = Cache::get($this->ck($url, 'etag')))
                $opts['headers']['If-None-Match'] = $etag;
            if ($lm = Cache::get($this->ck($url, 'lastmod')))
                $opts['headers']['If-Modified-Since'] = $lm;
        }
        if ($proxy = $this->getProxy()) {
            $opts['proxy'] = ['http' => $proxy, 'https' => $proxy];
        }

        $res = $this->client->get($url, $opts);

        if ($res->getStatusCode() === 304) {
            if ($cached = Cache::get($this->ck($url, 'body')))
                return $cached;
            $res = $this->client->get($url); // unconditional
        }

        if ($etag = $res->getHeaderLine('ETag'))
            Cache::put($this->ck($url, 'etag'), $etag, now()->addMinutes($this->cacheTtlMinutes));
        if ($lm = $res->getHeaderLine('Last-Modified'))
            Cache::put($this->ck($url, 'lastmod'), $lm, now()->addMinutes($this->cacheTtlMinutes));

        if ($res->getStatusCode() !== 200) {
            Log::warning('fetch non-200', ['code' => $res->getStatusCode(), 'url' => $url]);
            return null;
        }
        $ct = strtolower($res->getHeaderLine('Content-Type'));
        if ($ct && !str_contains($ct, 'text/html') && !str_contains($ct, 'application/xhtml')) {
            Log::warning('bad content-type', ['ct' => $ct, 'url' => $url]);
            return null;
        }

        $html = (string) $res->getBody();
        // normalize encoding guard
        if (!str_contains($html, '<meta charset=')) {
            $html = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />' . $html;
        }
        Cache::put($this->ck($url, 'body'), $html, now()->addMinutes($this->cacheTtlMinutes));
        return $html;
    }

    private function ck(string $url, string $suf): string
    {
        return 'scraper:' . md5($url) . ":$suf";
    }

    private function nextUA(): string
    {
        $ua = $this->userAgents[$this->uaIdx];
        $this->uaIdx = ($this->uaIdx + 1) % count($this->userAgents);
        return $ua;
    }
    private function nextAL(): string
    {
        $al = $this->acceptLangs[$this->alIdx];
        $this->alIdx = ($this->alIdx + 1) % count($this->acceptLangs);
        return $al;
    }
    private function politeDelay(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST) ?? 'unknown';
        $now = microtime(true);
        $last = self::$hostLastHitAt[$host] ?? 0.0;
        $elapsed = (int) (($now - $last) * 1000);
        $delay = random_int($this->minDelayMs, $this->maxDelayMs);
        if ($elapsed < $delay)
            usleep(($delay - $elapsed) * 1000);
        self::$hostLastHitAt[$host] = microtime(true);
    }

    private function robotsAllow(string $url): bool
    {
        try {
            $p = parse_url($url);
            if (!$p)
                return true;
            $host = $p['host'] ?? '';
            $scheme = $p['scheme'] ?? 'https';
            $key = "robots:$host";
            $rules = Cache::get($key);
            if (!$rules) {
                $res = $this->client->get("$scheme://$host/robots.txt", ['timeout' => 5]);
                if ($res->getStatusCode() !== 200)
                    return true;
                $rules = $this->parseRobots((string) $res->getBody());
                Cache::put($key, $rules, now()->addMinutes($this->cacheTtlMinutes));
            }
            $path = $p['path'] ?? '/';
            foreach ($rules['disallow'] as $dis) {
                if ($dis === '/' || ($dis !== '' && str_starts_with($path, $dis)))
                    return false;
            }
            return true;
        } catch (\Throwable $e) {
            return true;
        }
    }
    private function parseRobots(string $txt): array
    {
        $uaSection = false;
        $dis = [];
        $cd = null;
        foreach (preg_split('/\r?\n/', $txt) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '')
                continue;
            if (stripos($line, 'User-agent:') === 0) {
                $ua = trim(substr($line, 11));
                $uaSection = ($ua === '*');
            } elseif ($uaSection && stripos($line, 'Disallow:') === 0) {
                $dis[] = trim(substr($line, 9));
            } elseif ($uaSection && stripos($line, 'Crawl-delay:') === 0) {
                $v = trim(substr($line, 12));
                $cd = is_numeric($v) ? (float) $v : null;
            }
        }
        return ['disallow' => $dis, 'crawl_delay' => $cd];
    }

    private function getProxy(): ?string
    {
        if (!$this->proxyServiceUrl)
            return null;
        try {
            $res = $this->client->get($this->proxyServiceUrl, ['timeout' => 5]);
            $j = json_decode((string) $res->getBody(), true);
            if (!empty($j['success']) && !empty($j['data'])) {
                $p = $j['data'];
                $auth = (isset($p['username'], $p['password'])) ? rawurlencode($p['username']) . ':' . rawurlencode($p['password']) . '@' : '';
                $scheme = $p['scheme'] ?? 'http';
                return sprintf('%s://%s%s:%d', $scheme, $auth, $p['host'], (int) $p['port']);
            }
        } catch (\Throwable $e) {
            Log::debug('proxy api failed: ' . $e->getMessage());
        }
        return null;
    }
}
