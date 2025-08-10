<?php

namespace App\Services\Scraper;

use DOMXPath;

abstract class WebsiteProfile
{
    abstract public function getDomain(): string;
    abstract public function getSelectors(): array;
    
    public function extractProducts(string $html, string $url): array
    {
        $dom = HtmlUtils::dom($html);
        $xpath = HtmlUtils::xp($dom);
        $products = [];
        $selectors = $this->getSelectors();
        
        // Try container-based extraction
        if (!empty($selectors['container'])) {
            foreach ($xpath->query($selectors['container']) as $node) {
                if ($product = $this->extractFromNode($node, $xpath, $url, $selectors)) {
                    $products[] = $product;
                }
            }
        }
        
        // Fallback to single product if no list found
        if (empty($products) && !empty($selectors['single'])) {
            if ($product = $this->extractSingle($xpath, $url, $selectors['single'])) {
                $products[] = $product;
            }
        }
        
        return $products;
    }
    
    protected function extractFromNode(\DOMNode $node, DOMXPath $xpath, string $url, array $selectors): ?array
    {
        $product = ['url' => $url];
        
        // Title
        if (!empty($selectors['title'])) {
            $titleNode = $xpath->query($selectors['title'], $node)->item(0);
            if ($titleNode) {
                $product['title'] = trim($titleNode->textContent);
                if ($titleNode->nodeName === 'a' && $href = $titleNode->getAttribute('href')) {
                    $product['url'] = HtmlUtils::resolveUrl($url, $href);
                }
            }
        }
        
        // Price
        if (!empty($selectors['price'])) {
            $priceNode = $xpath->query($selectors['price'], $node)->item(0);
            if ($priceNode) {
                $product['price'] = HtmlUtils::parsePriceText($priceNode->textContent);
            }
        }
        
        // Image
        if (!empty($selectors['image'])) {
            $img = $xpath->evaluate("string({$selectors['image']})", $node);
            if ($img) {
                $product['image_url'] = HtmlUtils::bestImageUrl($url, $img);
            }
        }
        
        // Description
        if (!empty($selectors['description'])) {
            $descNode = $xpath->query($selectors['description'], $node)->item(0);
            if ($descNode) {
                $product['description'] = trim($descNode->textContent);
            }
        }
        
        // Rating
        if (!empty($selectors['rating'])) {
            $rating = $xpath->evaluate("string({$selectors['rating']})", $node);
            if (is_numeric($rating)) {
                $product['stars'] = (float) $rating;
            }
        }
        
        return $this->validate($product) ? $product : null;
    }
    
    protected function extractSingle(DOMXPath $xpath, string $url, array $selectors): ?array
    {
        $product = ['url' => $url];
        
        foreach ($selectors as $field => $paths) {
            foreach ((array) $paths as $path) {
                $value = trim($xpath->evaluate("string($path)"));
                if ($value) {
                    if ($field === 'price') {
                        $product[$field] = HtmlUtils::parsePriceText($value);
                    } elseif ($field === 'image_url') {
                        $product[$field] = HtmlUtils::bestImageUrl($url, $value);
                    } elseif ($field === 'stars' && is_numeric($value)) {
                        $product[$field] = (float) $value;
                    } else {
                        $product[$field] = $value;
                    }
                    break;
                }
            }
        }
        
        return $this->validate($product) ? $product : null;
    }
    
    protected function validate(array $product): bool
    {
        return !empty($product['title']) && !empty($product['price']);
    }
    
    public function sanitize(array $data): array
    {
        // Get fillable fields from Product model dynamically
        $fillable = ['title', 'price', 'image_url', 'url', 'description', 'stars', 'reviews'];
        
        $sanitized = [];
        foreach ($fillable as $field) {
            if (isset($data[$field])) {
                $sanitized[$field] = $this->sanitizeField($field, $data[$field]);
            } else {
                $sanitized[$field] = null;
            }
        }
        
        return $sanitized;
    }
    
    protected function sanitizeField(string $field, $value)
    {
        if ($value === null) {
            return null;
        }
        
        switch ($field) {
            case 'title':
                return mb_substr(trim($value), 0, 255);
                
            case 'price':
                return is_numeric($value) ? round((float)$value, 2) : null;
                
            case 'image_url':
            case 'url':
                return mb_substr(trim($value), 0, 255);
                
            case 'description':
                return mb_substr(trim($value), 0, 65535); // TEXT field limit
                
            case 'stars':
                $stars = is_numeric($value) ? (float)$value : null;
                return ($stars !== null && $stars >= 0 && $stars <= 5) ? round($stars, 2) : null;
                
            case 'reviews':
                return is_array($value) ? array_slice($value, 0, 100) : null; // Limit review count
                
            default:
                return $value;
        }
    }
    
    public function getConfig(): array
    {
        return [
            'timeout' => 45,
            'max_retries' => 3,
            'min_delay' => 200,
            'max_delay' => 600,
        ];
    }
}

// Generic profile for unknown websites
class GenericProfile extends WebsiteProfile
{
    public function getDomain(): string { return '*'; }
    
    public function getSelectors(): array
    {
        return [
            'container' => "//div[contains(@class,'product') or contains(@class,'item') or contains(@class,'card')]",
            'title' => ".//a[contains(@class,'title')] | .//h2 | .//h3 | .//h4",
            'price' => ".//*[contains(@class,'price')]",
            'image' => ".//img/@src | .//img/@data-src",
            'description' => ".//p[contains(@class,'description')]",
            'rating' => ".//*[@data-rating]/@data-rating",
            'single' => [
                'title' => ["//h1", "//meta[@property='og:title']/@content"],
                'price' => ["//*[contains(@class,'price')]", "//meta[@property='product:price:amount']/@content"],
                'image_url' => ["//meta[@property='og:image']/@content", "//img[1]/@src"],
                'description' => ["//meta[@name='description']/@content"],
            ]
        ];
    }
}

// WebScraper.io test site profile
class WebScraperProfile extends WebsiteProfile
{
    public function getDomain(): string { return 'webscraper.io'; }
    
    public function getSelectors(): array
    {
        return [
            'container' => "//div[contains(@class,'thumbnail')]",
            'title' => ".//a[contains(@class,'title')]",
            'price' => ".//h4[contains(@class,'price')]",
            'image' => ".//img/@src",
            'description' => ".//p[contains(@class,'description')]",
            'rating' => ".//*[@data-rating]/@data-rating",
            'single' => [
                'title' => ["//h4[contains(@class,'title')]", "//h1"],
                'price' => ["//h4[contains(@class,'price')]"],
                'image_url' => ["//img[contains(@class,'product')]/@src"],
                'description' => ["//p[contains(@class,'description')]"],
            ]
        ];
    }
    
    public function getConfig(): array
    {
        return [
            'timeout' => 30,
            'max_retries' => 3,
            'min_delay' => 100,
            'max_delay' => 300,
        ];
    }
}