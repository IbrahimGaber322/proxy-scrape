<?php

namespace App\Services;

use App\Models\Product;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

class ScrapingService
{
    private Client $client;
    private array $userAgents;
    private array $acceptLangs;
    private int $uaIdx = 0;
    private int $alIdx = 0;

    private static array $hostLastHitAt = [];
    private static array $proxyScores = [];

    // Tunables
    private int $timeout;
    private int $connectTimeout;
    private int $maxRetries;
    private int $maxConcurrency;
    private int $minDelayMs;
    private int $maxDelayMs;
    private bool $respectRobots;
    private ?string $proxyServiceUrl;
    private int $maxRedirects;
    private int $cacheTtlMinutes;

    public function __construct()
    {
        $this->timeout = (int) env('SCRAPER_TIMEOUT', 30);
        $this->connectTimeout = (int) env('SCRAPER_CONNECT_TIMEOUT', 10);
        $this->maxRetries = (int) env('SCRAPER_MAX_RETRIES', 3);
        $this->maxConcurrency = (int) env('SCRAPER_MAX_CONCURRENCY', 6);
        $this->minDelayMs = (int) env('SCRAPER_MIN_DELAY_MS', 250);
        $this->maxDelayMs = (int) env('SCRAPER_MAX_DELAY_MS', 700);
        $this->respectRobots = (bool) env('SCRAPER_RESPECT_ROBOTS', false);
        $this->proxyServiceUrl = env('PROXY_API_URL', 'http://localhost:8081/api/v1/proxy/random');
        $this->maxRedirects = (int) env('SCRAPER_MAX_REDIRECTS', 5);
        $this->cacheTtlMinutes = (int) env('SCRAPER_CACHE_MINUTES', 360);

        $stack = HandlerStack::create();

        // Retry (429, 5xx, connect errors, 408/425) with exponential backoff + jitter
        $stack->push(Middleware::retry(
            function ($retries, RequestInterface $request, ?ResponseInterface $response = null, ?RequestException $exception = null) {
                if ($retries >= $this->maxRetries)
                    return false;

                if ($exception instanceof ConnectException)
                    return true;

                $code = $response?->getStatusCode();
                if ($code) {
                    if ($code === 429 || $code === 408 || $code === 425 || ($code >= 500 && $code < 600))
                        return true;
                }
                return false;
            },
            function ($retries) {
                return (int) (500 * (2 ** $retries) + random_int(0, 400));
            }
        ));

        // Apply UA/AL + per-request polite delay even for async calls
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
                'Sec-Fetch-Site' => 'none',
                'Sec-Fetch-Mode' => 'navigate',
                'Sec-Fetch-User' => '?1',
                'Sec-Fetch-Dest' => 'document',
                'Accept-Encoding' => 'gzip, deflate, br',
                'Upgrade-Insecure-Requests' => '1',
                'DNT' => '1',
            ],
        ]);

        $this->userAgents = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 13_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
            'Mozilla/5.0 (X11; Linux x86_64; rv:127.0) Gecko/20100101 Firefox/127.0',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:127.0) Gecko/20100101 Firefox/127.0',
        ];

        $this->acceptLangs = [
            'en-US,en;q=0.9',
            'en-GB,en;q=0.9',
            'ar-EG,ar;q=0.9,en;q=0.8',
        ];
    }

    /** Scrape a URL; returns either a single product or a list (array of products). */
    public function scrapeProduct(string $url): ?array
    {
        try {
            $html = $this->fetchHtmlSmart($url);
            if ($html === null)
                return null;

            $fromLD = $this->parseFromJsonLd($html, $url);
            if ($fromLD)
                return $fromLD;

            $fromMicro = $this->parseFromMicrodata($html, $url);
            if ($fromMicro)
                return $fromMicro;

            $list = $this->parseProductList($html, $url);
            if (!empty($list))
                return $list;

            return $this->parseProduct($html, $url) ?: null;
        } catch (\Throwable $e) {
            Log::error('scrapeProduct error: ' . $e->getMessage(), ['url' => $url]);
            return null;
        }
    }

    /** Scrape + persist (bulk-aware, idempotent via url). */
    public function scrapeAndStore(string $url): bool
    {
        $data = $this->scrapeProduct($url);
        if (!$data)
            return false;

        $isList = is_array($data) && isset($data[0]) && is_array($data[0]);

        try {
            if ($isList) {
                $rows = array_map(function ($r) use ($url) {
                    $r['url'] = $r['url'] ?? $url;
                    return $this->dbSanitize($r);
                }, $data);

                DB::transaction(function () use ($rows) {
                    foreach (array_chunk($rows, 100) as $chunk) {
                        Product::upsert($chunk, ['url'], ['title', 'price', 'image_url', 'description', 'stars', 'currency']);
                    }
                });
            } else {
                $row = $this->dbSanitize($data);
                $row['url'] = $row['url'] ?? $url;
                Product::updateOrCreate(['url' => $row['url']], $row);
            }
            return true;
        } catch (\Throwable $e) {
            Log::error('DB upsert failed: ' . $e->getMessage(), ['url' => $url]);
            return false;
        }
    }

    /** Concurrent scrape+store across many URLs. */
    public function scrapeMultipleProducts(array $urls, ?int $concurrency = null): array
    {
        $concurrency = $concurrency ?? $this->maxConcurrency;
        $out = [];

        $requests = function ($urls) {
            foreach ($urls as $u) {
                yield function () use ($u) {
                    return $this->client->getAsync($u, $this->requestOptionsFor($u, true));
                };
            }
        };

        $pool = new Pool($this->client, $requests($urls), [
            'concurrency' => $concurrency,
            'fulfilled' => function (ResponseInterface $response, $index) use ($urls, &$out) {
                $url = $urls[$index];
                $html = $this->coerceHtml($response);
                if ($html === null) {
                    $out[$url] = false;
                    return;
                }

                try {
                    $data = $this->parseFromJsonLd($html, $url)
                        ?? $this->parseFromMicrodata($html, $url)
                        ?? $this->parseProductList($html, $url)
                        ?? $this->parseProduct($html, $url);

                    if (!$data) {
                        $out[$url] = false;
                        return;
                    }

                    $isList = is_array($data) && isset($data[0]) && is_array($data[0]);
                    if ($isList) {
                        $rows = array_map(fn($r) => $this->dbSanitize(['url' => $r['url'] ?? $url] + $r), $data);
                        DB::transaction(function () use ($rows) {
                            foreach (array_chunk($rows, 100) as $chunk) {
                                Product::upsert($chunk, ['url'], ['title', 'price', 'image_url', 'description', 'stars', 'currency']);
                            }
                        });
                    } else {
                        $row = $this->dbSanitize(['url' => $data['url'] ?? $url] + $data);
                        Product::updateOrCreate(['url' => $row['url']], $row);
                    }
                    $out[$url] = true;
                } catch (\Throwable $e) {
                    Log::error('scrapeMultiple handler failed: ' . $e->getMessage(), ['url' => $url]);
                    $out[$url] = false;
                }
            },
            'rejected' => function ($reason, $index) use ($urls, &$out) {
                $url = $urls[$index];
                Log::warning('Request rejected', ['url' => $url, 'reason' => (string) $reason]);
                $out[$url] = false;
            },
        ]);

        $pool->promise()->wait();
        return $out;
    }

    /**
     * BFS crawl within a scope (optional) and persist.
     * @param string $startUrl
     * @param int $maxPages
     * @param string|null $scopePrefix  If provided, only visit URLs under this path.
     * @param callable|null $shouldVisit function(string $absUrl): bool  Additional filter.
     */
    public function crawlAndStore(string $startUrl, int $maxPages = 500, ?string $scopePrefix = null, ?callable $shouldVisit = null): int
    {
        $startHtml = $this->fetchHtmlSmart($startUrl);
        if ($startHtml === null)
            return 0;

        $path = parse_url($startUrl, PHP_URL_PATH) ?: '/';
        if ($scopePrefix === null) {
            $prefix = '/test-sites/e-commerce/allinone';
            if (!str_starts_with($path, $prefix)) {
                $pos = strpos($path, '/allinone');
                $prefix = $pos !== false ? substr($path, 0, $pos + strlen('/allinone')) : rtrim($path, '/');
            }
        } else {
            $prefix = $scopePrefix;
        }

        $q = new \SplQueue();
        $visited = [];
        $normStart = $this->normalizeUrl($startUrl);
        $q->enqueue($normStart);
        $visited[$normStart] = true;

        $inserted = 0;
        $pages = 0;

        while (!$q->isEmpty() && $pages < $maxPages) {
            $url = $q->dequeue();
            $html = $url === $normStart ? $startHtml : $this->fetchHtmlSmart($url);
            if ($html === null)
                continue;
            $pages++;

            $list = $this->parseProductList($html, $url);
            if (!empty($list)) {
                $rows = array_map(fn($r) => $this->dbSanitize(['url' => $r['url'] ?? $url] + $r), $list);
                try {
                    DB::transaction(function () use ($rows) {
                        foreach (array_chunk($rows, 100) as $chunk) {
                            Product::upsert($chunk, ['url'], ['title', 'price', 'image_url', 'description', 'stars', 'currency']);
                        }
                    });
                    $inserted += count($rows);
                } catch (\Throwable $e) { /* ignore */
                }
            } else {
                if ($one = $this->parseProduct($html, $url)) {
                    try {
                        $row = $this->dbSanitize(['url' => $one['url'] ?? $url] + $one);
                        Product::updateOrCreate(['url' => $row['url']], $row);
                        $inserted++;
                    } catch (\Throwable $e) { /* ignore */
                    }
                }
            }

            foreach ($this->extractLinks($html, $url, $prefix) as $link) {
                $n = $this->normalizeUrl($link);
                if (isset($visited[$n]))
                    continue;
                if ($shouldVisit && !$shouldVisit($n))
                    continue;
                $visited[$n] = true;
                $q->enqueue($n);
            }

            $this->politeDelay($url);
        }

        Log::info('Crawl completed', ['start' => $startUrl, 'pages' => $pages, 'inserted' => $inserted]);
        return $inserted;
    }

    // -------- Fetching / Networking --------

    private function requestOptionsFor(string $url, bool $conditional = true): array
    {
        $opts = [];

        if ($conditional) {
            $etag = Cache::get($this->ck($url, 'etag'));
            $lm = Cache::get($this->ck($url, 'lastmod'));
            if ($etag)
                $opts['headers']['If-None-Match'] = $etag;
            if ($lm)
                $opts['headers']['If-Modified-Since'] = $lm;
        }

        if ($proxy = $this->getProxyFromService()) {
            if ($proxyUrl = $this->buildProxyUrl($proxy)) {
                $opts['proxy'] = ['http' => $proxyUrl, 'https' => $proxyUrl];
            }
        }

        return $opts;
    }

    private function fetchHtmlSmart(string $url): ?string
    {
        if ($this->respectRobots && !$this->robotsAllow($url)) {
            Log::info('Blocked by robots.txt', ['url' => $url]);
            return null;
        }

        $opts = $this->requestOptionsFor($url, true);

        $res = $this->client->get($url, $opts);

        if ($res->getStatusCode() === 304) {
            $cached = Cache::get($this->ck($url, 'body'));
            if ($cached)
                return $cached;
            $res = $this->client->get($url, $this->requestOptionsFor($url, false));
        }

        if ($etag = $res->getHeaderLine('ETag')) {
            Cache::put($this->ck($url, 'etag'), $etag, now()->addMinutes($this->cacheTtlMinutes));
        }
        if ($lm = $res->getHeaderLine('Last-Modified')) {
            Cache::put($this->ck($url, 'lastmod'), $lm, now()->addMinutes($this->cacheTtlMinutes));
        }

        $code = $res->getStatusCode();
        $body = (string) $res->getBody();
        if ($code === 403 || $code === 429 || $this->looksLikeCaptcha($body)) {
            $this->punishCurrentProxy();
        }

        if ($code !== 200) {
            Log::warning('Non-200', ['status' => $code, 'url' => $url]);
            return null;
        }

        $ct = strtolower($res->getHeaderLine('Content-Type'));
        if ($ct && !str_contains($ct, 'text/html') && !str_contains($ct, 'application/xhtml')) {
            Log::warning('Unexpected content-type', ['ct' => $ct, 'url' => $url]);
            return null;
        }

        $html = $this->ensureUtf8($body);
        Cache::put($this->ck($url, 'body'), $html, now()->addMinutes($this->cacheTtlMinutes));
        return $html;
    }

    private function coerceHtml(ResponseInterface $res): ?string
    {
        if ($res->getStatusCode() !== 200)
            return null;
        $ct = strtolower($res->getHeaderLine('Content-Type'));
        if ($ct && !str_contains($ct, 'text/html') && !str_contains($ct, 'application/xhtml'))
            return null;
        return $this->ensureUtf8((string) $res->getBody());
    }

    private function politeDelay(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST) ?? 'unknown';
        $now = microtime(true);
        $last = self::$hostLastHitAt[$host] ?? 0.0;
        $elapsedMs = (int) (($now - $last) * 1000);

        $delay = random_int($this->minDelayMs, $this->maxDelayMs);
        if ($elapsedMs < $delay) {
            usleep(($delay - $elapsedMs) * 1000);
        }
        self::$hostLastHitAt[$host] = microtime(true);
    }

    // -------- Proxy --------

    private function getProxyFromService(): ?array
    {
        if (!$this->proxyServiceUrl)
            return null;
        try {
            $res = $this->client->get($this->proxyServiceUrl, ['timeout' => 5]);
            $data = json_decode((string) $res->getBody(), true);
            if (!empty($data['success']) && !empty($data['data'])) {
                return $data['data'];
            }
        } catch (\Throwable $e) {
            Log::debug('Proxy service failed: ' . $e->getMessage());
        }
        return null;
    }

    private function punishCurrentProxy(): void
    {
        // Wire up if you track proxy IDs per-request; left as a hook.
    }

    private function buildProxyUrl(?array $proxy): ?string
    {
        if (!$proxy || empty($proxy['host']) || empty($proxy['port']))
            return null;
        $scheme = $proxy['scheme'] ?? 'http';
        $user = $proxy['username'] ?? null;
        $pass = $proxy['password'] ?? null;
        $auth = ($user !== null && $pass !== null)
            ? rawurlencode($user) . ':' . rawurlencode($pass) . '@'
            : '';
        $host = $proxy['host'];
        $port = (int) $proxy['port'];
        return sprintf('%s://%s%s:%d', $scheme, $auth, $host, $port);
    }

    // -------- Parsing helpers --------

    private function parseFromJsonLd(string $html, string $baseUrl): ?array
    {
        if (!preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m)) {
            return null;
        }
        foreach ($m[1] as $json) {
            $json = html_entity_decode($json, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $data = json_decode($json, true);
            if (!$data)
                continue;

            $nodes = is_array($data) && Arr::isAssoc($data) ? [$data] : (array) $data;
            foreach ($nodes as $node) {
                $type = $node['@type'] ?? $node['type'] ?? null;
                if (is_array($type))
                    $type = $type[0] ?? null;
                if (!$type)
                    continue;

                if (Str::lower($type) === 'product') {
                    $offers = $node['offers'] ?? [];
                    if (isset($offers['@type']))
                        $offers = [$offers];

                    $price = null;
                    $currency = null;
                    foreach ((array) $offers as $o) {
                        $price = $price ?? ($o['price'] ?? null);
                        $currency = $currency ?? ($o['priceCurrency'] ?? null);
                    }

                    $title = $node['name'] ?? $node['title'] ?? null;
                    $image = $node['image'] ?? null;
                    if (is_array($image))
                        $image = $image[0] ?? null;

                    if ($title && $price !== null) {
                        return [
                            [
                                'title' => trim($title),
                                'price' => $this->normalizeNumber((string) $price),
                                'image_url' => $image ? $this->resolveUrl($baseUrl, $image) : null,
                                'url' => $this->canonicalFromHtml($html, $baseUrl) ?: $baseUrl,
                                'description' => $node['description'] ?? null,
                                'stars' => isset($node['aggregateRating']['ratingValue'])
                                    ? (float) $node['aggregateRating']['ratingValue'] : null,
                                'currency' => $this->cleanCurrency($currency) ?? $this->inferCurrencyFromHost($baseUrl),
                            ]
                        ];
                    }
                }

                if (Str::endsWith(Str::lower($type), 'itemlist') && !empty($node['itemListElement'])) {
                    $items = [];
                    foreach ((array) $node['itemListElement'] as $elt) {
                        $it = $elt['item'] ?? $elt;
                        $name = $it['name'] ?? null;
                        $img = $it['image'] ?? null;
                        $url = $it['url'] ?? null;
                        if ($url)
                            $url = $this->resolveUrl($baseUrl, $url);
                        if ($name && $url) {
                            $items[] = [
                                'title' => trim($name),
                                'price' => null,
                                'image_url' => $img ? $this->resolveUrl($baseUrl, is_array($img) ? ($img[0] ?? $img) : $img) : null,
                                'url' => $url,
                            ];
                        }
                    }
                    if ($items)
                        return $items;
                }
            }
        }
        return null;
    }

    private function parseFromMicrodata(string $html, string $baseUrl): ?array
    {
        if (!str_contains($html, 'itemscope'))
            return null;

        $dom = $this->dom($html);
        $xp = new \DOMXPath($dom);

        $nodes = $xp->query("//*[@itemscope and contains(@itemtype,'schema.org/Product')]");
        if ($nodes && $nodes->length) {
            $n = $nodes->item(0);
            $title = $this->xstring($xp, ".//*[@itemprop='name']/@content | .//*[@itemprop='name']", $n);
            $price = $this->xstring($xp, ".//*[@itemprop='price']/@content | .//*[@itemprop='price']", $n);
            $curr = $this->xstring($xp, ".//*[@itemprop='priceCurrency']/@content | .//*[@itemprop='priceCurrency']", $n);
            $img = $this->xstring($xp, ".//*[@itemprop='image']/@content | .//*[@itemprop='image']/@src | .//*[@itemprop='image']/@srcset", $n);

            if ($title && $price !== '') {
                return [
                    [
                        'title' => $title,
                        'price' => $this->parsePriceText($price) ?? $this->normalizeNumber($price),
                        'image_url' => $img ? $this->bestImageUrl($baseUrl, $img) : null,
                        'url' => $this->canonicalFromHtml($html, $baseUrl) ?: $baseUrl,
                        'currency' => $this->cleanCurrency($curr) ?? $this->inferCurrencyFromHost($baseUrl),
                    ]
                ];
            }
        }

        $list = [];
        $cards = $xp->query("//*[@itemscope and contains(@itemtype,'schema.org/Product')]");
        foreach ($cards as $c) {
            $title = $this->xstring($xp, ".//*[@itemprop='name']/@content | .//*[@itemprop='name']", $c);
            $url = $this->xstring($xp, ".//*[@itemprop='url']/@href | .//*[@itemprop='url']/@content", $c);
            $price = $this->xstring($xp, ".//*[@itemprop='price']/@content | .//*[@itemprop='price']", $c);
            $img = $this->xstring($xp, ".//*[@itemprop='image']/@content | .//*[@itemprop='image']/@src | .//*[@itemprop='image']/@srcset", $c);
            if ($title && $url) {
                $list[] = [
                    'title' => $title,
                    'price' => $price !== '' ? ($this->parsePriceText($price) ?? $this->normalizeNumber($price)) : null,
                    'image_url' => $img ? $this->bestImageUrl($baseUrl, $img) : null,
                    'url' => $this->resolveUrl($baseUrl, $url),
                ];
            }
        }
        return $list ?: null;
    }

    private function parseProduct(string $html, string $baseUrl): ?array
    {
        $dom = $this->dom($html);
        $xp = new \DOMXPath($dom);

        $title = $this->extractTitle($xp);
        $price = $this->extractPrice($xp);
        $image = $this->extractImage($xp, $baseUrl);

        if ($title && $price !== null) {
            $currency = $this->detectCurrencyFromText($html) ?? $this->inferCurrencyFromHost($baseUrl);
            return [
                'title' => $title,
                'price' => $price,
                'image_url' => $image,
                'url' => $this->canonicalFromHtml($html, $baseUrl) ?: $baseUrl,
                'description' => $this->xstring($xp, "string(//meta[@name='description']/@content)"),
                'currency' => $currency,
            ];
        }
        return null;
    }

    private function parseProductList(string $html, string $baseUrl): array
    {
        $dom = $this->dom($html);
        $xp = new \DOMXPath($dom);
        $out = [];

        // WebScraper test site thumbnails
        $nodes = $xp->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' thumbnail ') and .//a[contains(@class,'title')]]");
        foreach ($nodes as $node) {
            $title = trim((string) $xp->evaluate("string(.//a[contains(@class,'title')]/@title | .//a[contains(@class,'title')])", $node));
            $priceRaw = trim((string) $xp->evaluate("string(.//h4[contains(@class,'price')])", $node));
            $desc = trim((string) $xp->evaluate("string(.//p[contains(@class,'description')])", $node));
            $imgAttr = trim((string) $xp->evaluate("string(.//img/@srcset | .//img/@data-srcset | .//img/@src | .//img/@data-src)", $node));
            $href = trim((string) $xp->evaluate("string(.//a[contains(@class,'title')]/@href)", $node));

            if ($title !== '') {
                $out[] = [
                    'title' => $title,
                    'price' => $this->parsePriceText($priceRaw),
                    'image_url' => $imgAttr !== '' ? $this->bestImageUrl($baseUrl, $imgAttr) : null,
                    'url' => $href !== '' ? $this->resolveUrl($baseUrl, $href) : null,
                    'description' => $desc !== '' ? $desc : null,
                    'stars' => (float) $xp->evaluate("count(.//span[contains(@class,'glyphicon-star') and not(contains(@class,'-empty'))])", $node) ?: null,
                ];
            }
        }

        if (empty($out)) {
            $cards = $xp->query("//article|//li[contains(@class,'product')]|//div[contains(@class,'product-card')]");
            foreach ($cards as $c) {
                $title = $this->xstring($xp, "string(.//h2|.//h3|.//*[contains(@class,'title')])", $c);
                $price = $this->xstring($xp, "string(.//*[contains(@class,'price') or contains(@id,'price')])", $c);
                $href = $this->xstring($xp, "string(.//a[@href][contains(.,'$title')]/@href | .//a[@href][1]/@href)", $c);
                $img = $this->xstring($xp, "string(.//img/@srcset | .//img/@data-srcset | .//img/@src | .//img/@data-src)", $c);

                if ($title) {
                    $out[] = [
                        'title' => trim($title),
                        'price' => $price !== '' ? $this->parsePriceText($price) : null,
                        'image_url' => $img ? $this->bestImageUrl($baseUrl, $img) : null,
                        'url' => $href ? $this->resolveUrl($baseUrl, $href) : null,
                    ];
                }
            }
        }

        return array_values(array_filter($out, fn($r) => $r['title'] !== ''));
    }

    private function extractTitle(\DOMXPath $xp): ?string
    {
        $selectors = [
            'string(//meta[@property="og:title"]/@content)',
            'string(//meta[@name="title"]/@content)',
            'string(//*[@id="productTitle"])',
            'string(//h1[contains(@class,"product")])',
            'string(//h1[contains(@class,"title")])',
            'string(//h1)',
            'string(//title)',
        ];
        foreach ($selectors as $sel) {
            $val = trim((string) $xp->evaluate($sel));
            if ($val !== '')
                return $val;
        }
        return null;
    }

    private function extractPrice(\DOMXPath $xp): ?float
    {
        $selectors = [
            'string(//*[@data-testid="price"])',
            'string(//*[@class="a-price-whole"])',
            'string(//*[contains(@class,"price")])',
            'string(//*[contains(@class,"amount")])',
            'string(//*[contains(@class,"cost")])',
            'string(//*[contains(@id,"price")])',
            'string(//meta[@property="product:price:amount"]/@content)',
        ];
        foreach ($selectors as $sel) {
            $raw = trim((string) $xp->evaluate($sel));
            if ($raw !== '') {
                $p = $this->parsePriceText($raw);
                if ($p !== null)
                    return $p;
            }
        }
        return null;
    }

    private function extractImage(\DOMXPath $xp, string $baseUrl): ?string
    {
        $selectors = [
            'string(//meta[@property="og:image"]/@content)',
            'string(//link[@rel="image_src"]/@href)',
            'string(//img[@id="landingImage"]/@srcset | //img[@id="landingImage"]/@src)',
            'string(//img[contains(@class,"product")]/@srcset | //img[contains(@class,"product")]/@src)',
            'string(//img[contains(@class,"main")]/@srcset | //img[contains(@class,"main")]/@src)',
            'string(//img[@data-testid="product-image"]/@srcset | //img[@data-testid="product-image"]/@src)',
            'string(//img[1]/@srcset | //img[1]/@src)',
        ];
        foreach ($selectors as $sel) {
            $attr = trim((string) $xp->evaluate($sel));
            if ($attr !== '')
                return $this->bestImageUrl($baseUrl, $attr);
        }
        return null;
    }

    private function extractLinks(string $html, string $baseUrl, string $scopePrefix): array
    {
        $dom = $this->dom($html);
        $xp = new \DOMXPath($dom);

        $found = [];

        foreach ($xp->query("//a[@href]") as $a) {
            $href = trim($a->getAttribute('href'));
            if ($href === '' || $href[0] === '#')
                continue;

            $abs = $this->resolveUrl($baseUrl, $href);
            $p = parse_url($abs);
            $pb = parse_url($baseUrl);
            if (!$p || !$pb)
                continue;
            if (($p['host'] ?? '') !== ($pb['host'] ?? ''))
                continue;

            $path = $p['path'] ?? '/';
            if (!str_starts_with($path, $scopePrefix))
                continue;

            $found[] = $this->normalizeUrl($abs);
        }

        foreach ($xp->query("//link[@rel='next']/@href") as $n) {
            $found[] = $this->normalizeUrl($this->resolveUrl($baseUrl, $n->nodeValue));
        }

        foreach ($xp->query("//ul[contains(@class,'pagination')]//a[@href]") as $a) {
            $found[] = $this->normalizeUrl($this->resolveUrl($baseUrl, $a->getAttribute('href')));
        }

        return array_values(array_unique($found));
    }

    // -------- Utilities --------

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

    private function ensureUtf8(string $html): string
    {
        if (!str_contains($html, '<meta charset=')) {
            $html = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />' . $html;
        }
        return $html;
    }

    private function dom(string $html): \DOMDocument
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($this->ensureUtf8($html));
        libxml_clear_errors();
        return $dom;
    }

    private function xstring(\DOMXPath $xp, string $expr, \DOMNode $ctx = null): string
    {
        return trim((string) ($ctx ? $xp->evaluate($expr, $ctx) : $xp->evaluate($expr)));
    }

    private function resolveUrl(string $base, string $maybeRelative): string
    {
        if (str_starts_with($maybeRelative, '//')) {
            $scheme = parse_url($base, PHP_URL_SCHEME) ?: 'https';
            return $scheme . ':' . $maybeRelative;
        }
        $baseUri = Utils::uriFor($base);
        $relUri = Utils::uriFor($maybeRelative);
        return (string) UriResolver::resolve($baseUri, $relUri);
    }

    private function normalizeUrl(string $url): string
    {
        $p = parse_url($url);
        if (!$p)
            return $url;

        $scheme = strtolower($p['scheme'] ?? 'http');
        $host = strtolower($p['host'] ?? '');
        $path = $p['path'] ?? '/';
        $query = $p['query'] ?? '';
        $port = $p['port'] ?? null;

        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        if ($query !== '') {
            parse_str($query, $q);
            // strip common tracking params
            $q = array_filter($q, function ($v, $k) {
                return !preg_match('/^(utm_|fbclid$|gclid$|mc_eid$|spm$|yclid$|_hsenc$|_hsmi$)/i', $k);
            }, ARRAY_FILTER_USE_BOTH);
            ksort($q);
            $query = http_build_query($q);
        }

        // remove default ports
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            $port = null;
        }

        $out = $scheme . '://' . $host . ($port ? ':' . $port : '') . $path;
        if ($query !== '')
            $out .= '?' . $query;
        return $out;
    }

    private function canonicalFromHtml(string $html, string $baseUrl): ?string
    {
        if (preg_match('#<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)#i', $html, $m)) {
            $href = trim($m[1]);
            return $href !== '' ? $this->resolveUrl($baseUrl, $href) : null;
        }
        return null;
    }

    private function parsePriceText(string $txt): ?float
    {
        $txt = trim(preg_replace('/\s+/', ' ', $txt));
        // capture currency for later
        $currency = $this->detectCurrencyFromText($txt);
        // remove common currency tokens/symbols for parsing numbers
        $txt = preg_replace('/[A-Z]{2,3}\b|EGP|USD|EUR|SAR|AED|GBP|\$|€|£|ر\.?س|ج\.?م/u', ' ', $txt);
        $txt = trim(preg_replace('/\s+/', ' ', $txt));

        if (!preg_match('/([0-9][0-9\.\,\s]*)/', $txt, $m))
            return null;
        $num = trim($m[1]);

        $lastComma = strrpos($num, ',');
        $lastDot = strrpos($num, '.');

        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                $num = str_replace('.', '', $num);
                $num = str_replace(',', '.', $num);
            } else {
                $num = str_replace(',', '', $num);
            }
        } elseif ($lastComma !== false && $lastDot === false) {
            $parts = explode(',', $num);
            if (strlen(end($parts)) === 3) {
                $num = str_replace(',', '', $num);
            } else {
                $num = str_replace(',', '.', $num);
            }
        } else {
            $parts = explode('.', $num);
            if (count($parts) > 2) {
                $last = array_pop($parts);
                $num = implode('', $parts) . '.' . $last;
            }
        }

        $num = preg_replace('/\s+/', '', $num);
        return is_numeric($num) ? (float) $num : null;
    }

    private function normalizeNumber(string $n): ?float
    {
        $n = trim($n);
        if ($n === '')
            return null;
        $n = str_replace([',', ' '], ['', ''], $n);
        return is_numeric($n) ? (float) $n : null;
    }

    private function bestImageUrl(string $baseUrl, string $attr): ?string
    {
        // If it's a srcset, pick the largest width candidate
        if (str_contains($attr, ' ')) {
            // format: "url1 320w, url2 640w, url3 1024w"
            $best = null;
            $bestW = -1;
            foreach (explode(',', $attr) as $part) {
                $part = trim($part);
                if ($part === '')
                    continue;
                [$u, $w] = array_pad(preg_split('/\s+/', $part), 2, null);
                $width = 0;
                if ($w && preg_match('/(\d+)w/', $w, $m))
                    $width = (int) $m[1];
                if ($width >= $bestW) {
                    $bestW = $width;
                    $best = $u;
                }
            }
            return $best ? $this->resolveUrl($baseUrl, $best) : null;
        }
        return $this->resolveUrl($baseUrl, $attr);
    }

    private function dbSanitize(array $row): array
    {
        return [
            'title' => Arr::get($row, 'title'),
            'price' => Arr::get($row, 'price'),
            'image_url' => Arr::get($row, 'image_url'),
            'url' => Arr::get($row, 'url'),
            'description' => Arr::get($row, 'description'),
            'stars' => Arr::get($row, 'stars'),
            'currency' => Arr::get($row, 'currency'),
        ];
    }

    private function looksLikeCaptcha(string $body): bool
    {
        $b = Str::lower($body);
        return str_contains($b, 'captcha') || str_contains($b, 'are you a human') || str_contains($b, 'cloudflare');
    }

    // -------- robots.txt (minimal) --------

    private function robotsAllow(string $url): bool
    {
        try {
            $p = parse_url($url);
            if (!$p)
                return true;
            $scheme = $p['scheme'] ?? 'https';
            $host = $p['host'] ?? '';
            $path = $p['path'] ?? '/';

            $key = "robots:$host";
            $rules = Cache::get($key);
            if (!$rules) {
                $robUrl = "$scheme://$host/robots.txt";
                $res = $this->client->get($robUrl, ['timeout' => 5]);
                if ($res->getStatusCode() !== 200)
                    return true;
                $rules = $this->parseRobots((string) $res->getBody());
                Cache::put($key, $rules, now()->addMinutes($this->cacheTtlMinutes));
            }

            foreach ($rules['disallow'] as $dis) {
                if ($dis === '/')
                    return false;
                if ($dis !== '' && str_starts_with($path, $dis))
                    return false;
            }
            if ($cd = $rules['crawl_delay']) {
                $ms = max((int) ($cd * 1000), $this->minDelayMs);
                $this->minDelayMs = max($this->minDelayMs, $ms);
            }
            return true;
        } catch (\Throwable $e) {
            return true;
        }
    }

    private function parseRobots(string $txt): array
    {
        $lines = preg_split('/\r?\n/', $txt);
        $uaSection = false;
        $disallow = [];
        $crawlDelay = null;

        foreach ($lines as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '')
                continue;

            if (stripos($line, 'User-agent:') === 0) {
                $ua = trim(substr($line, 11));
                $uaSection = ($ua === '*' || stripos($ua, 'scraper') !== false);
            } elseif ($uaSection && stripos($line, 'Disallow:') === 0) {
                $path = trim(substr($line, 9));
                $disallow[] = $path;
            } elseif ($uaSection && stripos($line, 'Crawl-delay:') === 0) {
                $val = trim(substr($line, 12));
                $crawlDelay = is_numeric($val) ? (float) $val : null;
            }
        }

        return ['disallow' => $disallow, 'crawl_delay' => $crawlDelay];
    }

    // -------- Currency helpers --------

    private function detectCurrencyFromText(string $txt): ?string
    {
        $map = [
            '$' => 'USD',
            '€' => 'EUR',
            '£' => 'GBP',
            'ج.م' => 'EGP',
            'جنيه' => 'EGP',
            'ريال' => 'SAR',
            'ر.س' => 'SAR',
            'درهم' => 'AED',
        ];
        foreach ($map as $sym => $code) {
            if (Str::contains($txt, $sym))
                return $code;
        }
        if (preg_match('/\b(USD|EUR|GBP|EGP|SAR|AED)\b/i', $txt, $m)) {
            return strtoupper($m[1]);
        }
        return null;
    }

    private function cleanCurrency(?string $code): ?string
    {
        if (!$code)
            return null;
        $code = strtoupper(trim($code));
        return preg_match('/^(USD|EUR|GBP|EGP|SAR|AED)$/', $code) ? $code : null;
    }

    private function inferCurrencyFromHost(string $baseUrl): ?string
    {
        $host = parse_url($baseUrl, PHP_URL_HOST) ?? '';
        // Add your domain heuristics here if needed
        return null;
    }

    // -------- Cache keys --------

    private function ck(string $url, string $suffix): string
    {
        return 'scraper:' . md5($url) . ":$suffix";
    }
}
