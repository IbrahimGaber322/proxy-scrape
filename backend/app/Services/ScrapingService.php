<?php

namespace App\Services;

use App\Models\Product;
use App\Services\Scraper\HttpFetcher;
use App\Services\Scraper\HtmlUtils;
use App\Services\Scraper\WebsiteProfile;
use App\Services\Scraper\GenericProfile;
use App\Services\Scraper\WebScraperProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScrapingService
{
    private HttpFetcher $http;
    private array $profiles = [];
    private WebsiteProfile $defaultProfile;

    public function __construct()
    {
        $this->http = new HttpFetcher();
        $this->defaultProfile = new GenericProfile();
        
        // Register known profiles
        $this->registerProfile(new WebScraperProfile());
    }

    public function registerProfile(WebsiteProfile $profile): void
    {
        $this->profiles[] = $profile;
    }

    private function getProfile(string $url): WebsiteProfile
    {
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
        
        foreach ($this->profiles as $profile) {
            if (str_contains($host, strtolower($profile->getDomain()))) {
                return $profile;
            }
        }
        
        return $this->defaultProfile;
    }

    public function scrapeProduct(string $url): ?array
    {
        $html = $this->http->getHtml($url);
        if (!$html) {
            return null;
        }

        $profile = $this->getProfile($url);
        $products = $profile->extractProducts($html, $url);
        
        // Try JSON-LD if no products found
        if (empty($products)) {
            $products = $this->parseJsonLd($html, $url);
        }
        
        return !empty($products) ? $products : null;
    }

    public function scrapeAndStore(string $url): bool
    {
        $products = $this->scrapeProduct($url);
        if (!$products) {
            return false;
        }

        try {
            $profile = $this->getProfile($url);
            $rows = array_map(fn($p) => $profile->sanitize($p), $products);
            
            DB::transaction(function () use ($rows) {
                foreach (array_chunk($rows, 100) as $chunk) {
                    Product::upsert($chunk, ['url'], ['title', 'price', 'image_url', 'description', 'stars', 'reviews']);
                }
            });
            
            return true;
        } catch (\Throwable $e) {
            Log::error('Store failed: ' . $e->getMessage(), ['url' => $url]);
            return false;
        }
    }

    public function crawlAndStore(string $startUrl, int $maxPages = 500): int
    {
        $html = $this->http->getHtml($startUrl);
        if (!$html) {
            return 0;
        }

        $queue = new \SplQueue();
        $visited = [];
        $queue->enqueue($startUrl);
        $visited[$startUrl] = true;
        
        $totalInserted = 0;
        $pagesProcessed = 0;

        while (!$queue->isEmpty() && $pagesProcessed < $maxPages) {
            $url = $queue->dequeue();
            $html = $url === $startUrl ? $html : $this->http->getHtml($url);
            
            if (!$html) {
                continue;
            }
            
            $pagesProcessed++;
            $profile = $this->getProfile($url);
            
            // Extract products
            $products = $profile->extractProducts($html, $url);
            if (empty($products)) {
                $products = $this->parseJsonLd($html, $url);
            }
            
            if (!empty($products)) {
                try {
                    $rows = array_map(fn($p) => $profile->sanitize($p), $products);
                    DB::transaction(function () use ($rows) {
                        foreach (array_chunk($rows, 100) as $chunk) {
                            Product::upsert($chunk, ['url'], ['title', 'price', 'image_url', 'description', 'stars', 'reviews']);
                        }
                    });
                    $totalInserted += count($rows);
                } catch (\Throwable $e) {
                    Log::warning('Crawl store failed: ' . $e->getMessage());
                }
            }
            
            // Extract links
            $dom = HtmlUtils::dom($html);
            $xpath = HtmlUtils::xp($dom);
            $baseHost = parse_url($url, PHP_URL_HOST);
            
            foreach ($xpath->query("//a[@href]") as $link) {
                $href = $link->getAttribute('href');
                if ($href && $href !== '#') {
                    $absUrl = HtmlUtils::resolveUrl($url, $href);
                    $linkHost = parse_url($absUrl, PHP_URL_HOST);
                    
                    if ($linkHost === $baseHost && !isset($visited[$absUrl])) {
                        $visited[$absUrl] = true;
                        $queue->enqueue($absUrl);
                    }
                }
            }
        }

        Log::info("Crawl done: $totalInserted products from $pagesProcessed pages");
        return $totalInserted;
    }

    private function parseJsonLd(string $html, string $url): array
    {
        if (!preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $matches)) {
            return [];
        }

        $products = [];
        
        foreach ($matches[1] as $json) {
            $data = json_decode(html_entity_decode($json, ENT_QUOTES | ENT_HTML5), true);
            if (!$data) continue;
            
            $nodes = isset($data['@type']) ? [$data] : $data;
            
            foreach ((array) $nodes as $node) {
                $type = $node['@type'] ?? '';
                
                if (strtolower($type) === 'product') {
                    $price = null;
                    if (isset($node['offers'])) {
                        $offers = isset($node['offers']['@type']) ? [$node['offers']] : $node['offers'];
                        foreach ((array) $offers as $offer) {
                            if (isset($offer['price'])) {
                                $price = is_numeric($offer['price']) ? (float) $offer['price'] : HtmlUtils::parsePriceText($offer['price']);
                                break;
                            }
                        }
                    }
                    
                    if (!empty($node['name']) && $price !== null) {
                        $products[] = [
                            'title' => $node['name'],
                            'price' => $price,
                            'image_url' => isset($node['image']) ? HtmlUtils::resolveUrl($url, is_array($node['image']) ? $node['image'][0] : $node['image']) : null,
                            'url' => $url,
                            'description' => $node['description'] ?? null,
                            'stars' => null,
                        ];
                    }
                }
            }
        }
        
        return $products;
    }
}