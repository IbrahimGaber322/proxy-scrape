<?php

namespace App\Services;

use App\Models\Product;
use App\Services\Scraper\Crawler;
use App\Services\Scraper\HttpFetcher;
use App\Services\Scraper\HtmlUtils;
use App\Services\Scraper\ProductParsers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScrapingService
{
    private HttpFetcher $http;

    public function __construct()
    {
        $this->http = new HttpFetcher();
    }

    /** Scrape URL: returns list or single-row array */
    public function scrapeProduct(string $url): ?array
    {
        $html = $this->http->getHtml($url);
        if ($html === null)
            return null;

        // 1) DOM list (precise + generic)
        $list = ProductParsers::parseProductList($html, $url);
        if (!empty($list))
            return $list;

        // 2) Structured data (only if not an obvious list)
        //    Cheap heuristic: look for many product cards
        $isList = $this->looksListy($html);
        if (!$isList) {
            if ($ld = ProductParsers::parseJsonLdOrMicrodata($html, $url))
                return $ld;
        }

        // 3) Single product
        $one = ProductParsers::parseSingleProduct($html, $url);
        return $one ? $one : null;
    }

    /** Scrape + persist */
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
                        Product::upsert($chunk, ['url'], ['title', 'price', 'image_url', 'description', 'stars']);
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

    /**
     * BFS crawl and store.
     */
    public function crawlAndStore(string $startUrl, int $maxPages = 500, ?string $scopePrefix = null): int
    {
        $startHtml = $this->http->getHtml($startUrl);
        if ($startHtml === null)
            return 0;

        $scopePrefix = $scopePrefix ?: Crawler::defaultScopePrefix($startUrl);

        $q = new \SplQueue();
        $visited = [];
        $start = HtmlUtils::normalizeUrl($startUrl);
        $q->enqueue($start);
        $visited[$start] = true;

        $inserted = 0;
        $pages = 0;

        while (!$q->isEmpty() && $pages < $maxPages) {
            $url = $q->dequeue();
            $html = $url === $start ? $startHtml : $this->http->getHtml($url);
            if ($html === null)
                continue;
            $pages++;

            try {
                $list = ProductParsers::parseProductList($html, $url);
                if (!empty($list)) {
                    $rows = array_map(fn($r) => $this->dbSanitize(['url' => $r['url'] ?? $url] + $r), $list);
                    DB::transaction(function () use ($rows) {
                        foreach (array_chunk($rows, 100) as $chunk) {
                            Product::upsert($chunk, ['url'], ['title', 'price', 'image_url', 'description', 'stars']);
                        }
                    });
                    $inserted += count($rows);
                } else {
                    // Try structured or single product
                    $isList = $this->looksListy($html);
                    $data = !$isList
                        ? (ProductParsers::parseJsonLdOrMicrodata($html, $url) ?? ProductParsers::parseSingleProduct($html, $url))
                        : ProductParsers::parseSingleProduct($html, $url);

                    if ($data) {
                        $row = is_array($data) && isset($data[0]) && is_array($data[0])
                            ? $this->dbSanitize(['url' => $data[0]['url'] ?? $url] + $data[0])
                            : $this->dbSanitize(['url' => $data['url'] ?? $url] + $data);
                        Product::updateOrCreate(['url' => $row['url']], $row);
                        $inserted++;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('crawl parse/store failed: ' . $e->getMessage(), ['url' => $url]);
            }

            // Queue links
            foreach (Crawler::extractLinks($html, $url, $scopePrefix) as $lnk) {
                if (!isset($visited[$lnk])) {
                    $visited[$lnk] = true;
                    $q->enqueue($lnk);
                }
            }
        }

        Log::info('crawl done', ['start' => $startUrl, 'pages' => $pages, 'inserted' => $inserted, 'scope' => $scopePrefix]);
        return $inserted;
    }

    // ----------------- helpers -----------------

    private function dbSanitize(array $row): array
    {
        return [
            'title' => $row['title'] ?? null,
            'price' => $row['price'] ?? null,
            'image_url' => $row['image_url'] ?? null,
            'url' => $row['url'] ?? null,
            'description' => $row['description'] ?? null,
            'stars' => $row['stars'] ?? null,
        ];
    }

    private function looksListy(string $html): bool
    {
        // quick heuristic: many <div class="thumbnail"> or many price nodes
        $thumbs = substr_count($html, 'thumbnail');
        if ($thumbs >= 3)
            return true;
        $priceHits = preg_match_all('/class=["\'][^"\']*price[^"\']*["\']/i', $html);
        return $priceHits >= 3;
    }
}
