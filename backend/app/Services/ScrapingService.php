<?php

namespace App\Services;

use App\Models\Product;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;

class ScrapingService
{
    private $client;
    private $userAgents;
    private $currentUserAgentIndex = 0;

    public function __construct()
    {
        $this->client = new Client([
            'timeout' => 30,
            'verify' => false,
        ]);

        $this->userAgents = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:89.0) Gecko/20100101 Firefox/89.0',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:89.0) Gecko/20100101 Firefox/89.0',
        ];
    }

    private function getProxyFromService(): ?array
    {
        try {
            $response = $this->client->get('http://localhost:8081/api/v1/proxy/random', [
                'timeout' => 5,
            ]);
            
            $data = json_decode($response->getBody()->getContents(), true);
            
            if ($data['success'] && isset($data['data'])) {
                return $data['data'];
            }
        } catch (\Exception $e) {
            Log::warning('Failed to get proxy from service: ' . $e->getMessage());
        }
        
        return null;
    }

    private function getRandomUserAgent(): string
    {
        $userAgent = $this->userAgents[$this->currentUserAgentIndex];
        $this->currentUserAgentIndex = ($this->currentUserAgentIndex + 1) % count($this->userAgents);
        return $userAgent;
    }

    public function scrapeProduct(string $url): ?array
    {
        try {
            $options = [
                'headers' => [
                    'User-Agent' => $this->getRandomUserAgent(),
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.5',
                    'Accept-Encoding' => 'gzip, deflate',
                    'Connection' => 'keep-alive',
                ]
            ];

            // Try to get a proxy from the proxy service
            $proxy = $this->getProxyFromService();
            if ($proxy) {
                $options['proxy'] = [
                    'http' => sprintf('%s:%d', $proxy['host'], $proxy['port']),
                    'https' => sprintf('%s:%d', $proxy['host'], $proxy['port']),
                ];
                
                if (isset($proxy['username']) && isset($proxy['password'])) {
                    $options['auth'] = [$proxy['username'], $proxy['password']];
                }
                
                Log::info('Using proxy for scraping', ['proxy' => $proxy['host'] . ':' . $proxy['port']]);
            }

            $response = $this->client->get($url, $options);
            $html = $response->getBody()->getContents();
            return $this->parseProductData($html, $url);

        } catch (RequestException $e) {
            Log::error('Failed to scrape product: ' . $e->getMessage());
            return null;
        }
    }

    private function parseProductData(string $html, string $url): ?array
    {
        // Create a DOM document
        $dom = new \DOMDocument();
        
        // Suppress warnings for malformed HTML
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);

        // Extract product data based on common eCommerce patterns
        $title = $this->extractTitle($xpath);
        $price = $this->extractPrice($xpath);
        $imageUrl = $this->extractImageUrl($xpath, $url);

        if ($title && $price) {
            return [
                'title' => $title,
                'price' => $price,
                'image_url' => $imageUrl,
            ];
        }

        return null;
    }

    private function extractTitle(\DOMXPath $xpath): ?string
    {
        // Common title selectors for eCommerce sites
        $titleSelectors = [
            '//title',
            '//h1[@class="product-title"]',
            '//h1[@id="productTitle"]',
            '//h1[contains(@class, "product")]',
            '//h1[contains(@class, "title")]',
            '//span[@id="productTitle"]',
            '//*[@data-testid="product-title"]',
            '//h1',
        ];

        foreach ($titleSelectors as $selector) {
            $nodes = $xpath->query($selector);
            if ($nodes->length > 0) {
                $title = trim($nodes->item(0)->textContent);
                if (!empty($title)) {
                    return $title;
                }
            }
        }

        return null;
    }

    private function extractPrice(\DOMXPath $xpath): ?float
    {
        // Common price selectors for eCommerce sites
        $priceSelectors = [
            '//*[contains(@class, "price")]',
            '//*[@class="a-price-whole"]',
            '//*[@data-testid="price"]',
            '//*[contains(@class, "amount")]',
            '//*[contains(@class, "cost")]',
            '//*[contains(@id, "price")]',
        ];

        foreach ($priceSelectors as $selector) {
            $nodes = $xpath->query($selector);
            if ($nodes->length > 0) {
                $priceText = trim($nodes->item(0)->textContent);
                
                // Extract numeric value from price text
                $price = $this->parsePrice($priceText);
                if ($price !== null) {
                    return $price;
                }
            }
        }

        return null;
    }

    private function extractImageUrl(\DOMXPath $xpath, string $baseUrl): ?string
    {
        // Common image selectors for eCommerce sites
        $imageSelectors = [
            '//img[@id="landingImage"]/@src',
            '//img[contains(@class, "product")]/@src',
            '//img[contains(@class, "main")]/@src',
            '//img[@data-testid="product-image"]/@src',
            '//img[contains(@alt, "product")]/@src',
        ];

        foreach ($imageSelectors as $selector) {
            $nodes = $xpath->query($selector);
            if ($nodes->length > 0) {
                $imageUrl = trim($nodes->item(0)->nodeValue);
                if (!empty($imageUrl)) {
                    // Convert relative URLs to absolute
                    if (strpos($imageUrl, 'http') !== 0) {
                        $parsedUrl = parse_url($baseUrl);
                        $imageUrl = $parsedUrl['scheme'] . '://' . $parsedUrl['host'] . $imageUrl;
                    }
                    return $imageUrl;
                }
            }
        }

        return null;
    }

    private function parsePrice(string $priceText): ?float
    {
        // Remove currency symbols and extract numeric value
        $priceText = preg_replace('/[^\d.,]/', '', $priceText);
        $priceText = str_replace(',', '', $priceText);
        
        if (is_numeric($priceText)) {
            return (float) $priceText;
        }

        return null;
    }

    public function scrapeAndStore(string $url): bool
    {
        $productData = $this->scrapeProduct($url);
        
        if ($productData) {
            try {
                Product::create($productData);
                Log::info('Product scraped and stored successfully', $productData);
                return true;
            } catch (\Exception $e) {
                Log::error('Failed to store product: ' . $e->getMessage());
                return false;
            }
        }

        Log::warning('Failed to scrape product data from URL: ' . $url);
        return false;
    }

    public function scrapeMultipleProducts(array $urls): array
    {
        $results = [];
        
        foreach ($urls as $url) {
            sleep(1); // Rate limiting
            $results[$url] = $this->scrapeAndStore($url);
        }

        return $results;
    }
}
