<?php

namespace App\Services;

use App\Models\Product;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;

class ScrapingService
{
    private Client $client;
    private array $userAgents;
    private int $uaIdx = 0;

    public function __construct()
    {
        // Retry middleware (handles 429 & 5xx and network hiccups)
        $stack = HandlerStack::create();
        $stack->push(Middleware::retry(
            function ($retries, RequestInterface $request, ?ResponseInterface $response = null, ?RequestException $exception = null) {
                if ($retries >= 3)
                    return false;

                if ($exception instanceof ConnectException)
                    return true;

                if ($response) {
                    $code = $response->getStatusCode();
                    if ($code === 429 || ($code >= 500 && $code < 600))
                        return true;
                }
                return false;
            },
            function ($retries) {
                // exponential backoff + jitter
                return (int) (1000 * pow(2, $retries) + random_int(0, 250));
            }
        ));

        $this->client = new Client([
            'timeout' => 30,
            'connect_timeout' => 10,
            'handler' => $stack,
            'http_errors' => false, // don’t throw on 4xx/5xx; we’ll check codes
            // 'verify'       => false, // avoid disabling TLS in prod; pass CA if needed
            'headers' => [
                // Guzzle auto-sets Accept-Encoding and decodes gzip by default
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9',
                'Cache-Control' => 'no-cache',
            ],
        ]);

        $this->userAgents = [
            // keep these fresh; rotate round-robin
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 13_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15',
            'Mozilla/5.0 (X11; Linux x86_64; rv:126.0) Gecko/20100101 Firefox/126.0',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:126.0) Gecko/20100101 Firefox/126.0',
        ];
    }

    private function nextUA(): string
    {
        $ua = $this->userAgents[$this->uaIdx];
        $this->uaIdx = ($this->uaIdx + 1) % count($this->userAgents);
        return $ua;
    }

    private function getProxyFromService(): ?array
    {
        try {
            $res = $this->client->get('http://localhost:8081/api/v1/proxy/random', ['timeout' => 5]);
            $data = json_decode((string) $res->getBody(), true);
            if (!empty($data['success']) && !empty($data['data'])) {
                return $data['data']; // expected: host, port, username?, password?, scheme?
            }
        } catch (\Throwable $e) {
            Log::warning('Proxy service failed: ' . $e->getMessage());
        }
        return null;
    }

    private function buildProxyUrl(?array $proxy): ?string
    {
        if (!$proxy || empty($proxy['host']) || empty($proxy['port']))
            return null;

        $scheme = $proxy['scheme'] ?? 'http';
        $auth = (!empty($proxy['username']) && !empty($proxy['password']))
            ? $proxy['username'] . ':' . $proxy['password'] . '@'
            : '';

        return sprintf('%s://%s%s:%d', $scheme, $auth, $proxy['host'], (int) $proxy['port']);
    }

    public function scrapeProduct(string $url): ?array
    {
        try {
            $opts = [
                'headers' => [
                    'User-Agent' => $this->nextUA(),
                    // some sites look at these:
                    'Sec-Fetch-Site' => 'none',
                    'Sec-Fetch-Mode' => 'navigate',
                    'Sec-Fetch-User' => '?1',
                    'Sec-Fetch-Dest' => 'document',
                ],
            ];

            // proxy (use URL format for proxy auth, not 'auth' option which targets the origin)
            if ($proxy = $this->getProxyFromService()) {
                if ($proxyUrl = $this->buildProxyUrl($proxy)) {
                    // Apply to both http & https
                    $opts['proxy'] = [
                        'http' => $proxyUrl,
                        'https' => $proxyUrl,
                    ];
                    Log::info('Using proxy', ['proxy' => $proxyUrl]);
                }
            }

            $res = $this->client->get($url, $opts);
            $code = $res->getStatusCode();
            if ($code !== 200) {
                Log::warning('Non-200 response', ['status' => $code, 'url' => $url]);
                return null;
            }

            $html = (string) $res->getBody();
            return $this->parseProduct($html, $url);

        } catch (RequestException $e) {
            Log::error('Scrape failed: ' . $e->getMessage(), ['url' => $url]);
            return null;
        }
    }

    private function parseProduct(string $html, string $baseUrl): ?array
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        // Better charset handling
        if (!str_contains($html, '<meta charset=')) {
            $html = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />' . $html;
        }
        $dom->loadHTML($html);
        libxml_clear_errors();

        $xp = new \DOMXPath($dom);

        $title = $this->extractTitle($xp);
        $price = $this->extractPrice($xp);
        $image = $this->extractImage($xp, $baseUrl);

        if ($title && $price !== null) {
            return [
                'title' => $title,
                'price' => $price,
                'image_url' => $image,
            ];
        }
        return null;
    }

    private function extractTitle(\DOMXPath $xp): ?string
    {
        $selectors = [
            'string(//meta[@property="og:title"]/@content)',
            'string(//meta[@name="title"]/@content)',
            'string(//h1[@id="productTitle"])',
            'string(//h1[contains(@class,"product")])',
            'string(//h1[contains(@class,"title")])',
            'string(//span[@id="productTitle"])',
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
                if (($p = $this->parsePriceText($raw)) !== null)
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
            'string(//img[@id="landingImage"]/@src)',
            'string(//img[contains(@class,"product")]/@src)',
            'string(//img[contains(@class,"main")]/@src)',
            'string(//img[@data-testid="product-image"]/@src)',
            'string(//img[contains(translate(@alt,"PRODUCT","product"),"product")]/@src)',
            'string(//img[1]/@src)',
        ];

        foreach ($selectors as $sel) {
            $src = trim((string) $xp->evaluate($sel));
            if ($src !== '') {
                return $this->resolveUrl($baseUrl, $src);
            }
        }
        return null;
    }

    private function resolveUrl(string $base, string $maybeRelative): string
    {
        // Handle protocol-relative (//cdn...) quickly
        if (str_starts_with($maybeRelative, '//')) {
            $scheme = parse_url($base, PHP_URL_SCHEME) ?: 'https';
            return $scheme . ':' . $maybeRelative;
        }

        $baseUri = Utils::uriFor($base);
        $relUri = Utils::uriFor($maybeRelative);
        return (string) UriResolver::resolve($baseUri, $relUri);
    }

    private function parsePriceText(string $txt): ?float
    {
        // normalize whitespace
        $txt = trim(preg_replace('/\s+/', ' ', $txt));

        // Extract number-ish part (handles EGP, $, etc.)
        if (!preg_match('/([0-9][0-9\.\,\s]*)/', $txt, $m)) {
            return null;
        }
        $num = trim($m[1]);

        // Two common formats: "1,234.56" and "1.234,56"
        $lastComma = strrpos($num, ',');
        $lastDot = strrpos($num, '.');

        if ($lastComma !== false && $lastDot !== false) {
            // whichever comes last is decimal separator
            if ($lastComma > $lastDot) {
                // decimal comma => remove dots (thousands), replace comma with dot
                $num = str_replace('.', '', $num);
                $num = str_replace(',', '.', $num);
            } else {
                // decimal dot => remove commas (thousands)
                $num = str_replace(',', '', $num);
            }
        } elseif ($lastComma !== false && $lastDot === false) {
            // likely decimal comma OR thousands comma
            // If there are 3 digits after comma, likely thousands separator
            $parts = explode(',', $num);
            if (strlen(end($parts)) === 3) {
                $num = str_replace(',', '', $num);
            } else {
                $num = str_replace(',', '.', $num);
            }
        } else {
            // only dots or plain digits: remove thousand dots
            $parts = explode('.', $num);
            if (count($parts) > 2) {
                $last = array_pop($parts);
                $num = implode('', $parts) . '.' . $last;
            }
        }

        $num = preg_replace('/\s+/', '', $num);
        return is_numeric($num) ? (float) $num : null;
    }

    public function scrapeAndStore(string $url): bool
    {
        $data = $this->scrapeProduct($url);

        if (!$data) {
            Log::warning('No product data', ['url' => $url]);
            return false;
        }

        try {
            // Ensure Product::$fillable includes: title, price, image_url
            Product::create($data);
            Log::info('Stored product', ['url' => $url, 'title' => $data['title']]);
            return true;
        } catch (\Throwable $e) {
            Log::error('DB insert failed: ' . $e->getMessage(), ['url' => $url]);
            return false;
        }
    }

    public function scrapeMultipleProducts(array $urls): array
    {
        $out = [];
        foreach ($urls as $url) {
            // light rate-limit with jitter
            usleep(random_int(400_000, 900_000));
            $out[$url] = $this->scrapeAndStore($url);
        }
        return $out;
    }
}
