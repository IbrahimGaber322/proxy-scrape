<?php

namespace App\Services\Scraper;

use DOMXPath;

/**
 * Example Amazon profile showing how to extract reviews
 * This demonstrates the scalability of the sanitize method
 */
class ExampleAmazonProfile extends WebsiteProfile
{
    public function getDomain(): string 
    { 
        return 'amazon.com'; 
    }
    
    public function getSelectors(): array
    {
        return [
            'container' => "//div[@data-component-type='s-search-result']",
            'title' => ".//h2//span",
            'price' => ".//span[@class='a-price-whole']",
            'image' => ".//img[@class='s-image']/@src",
            'rating' => ".//span[@class='a-icon-alt']",
            'single' => [
                'title' => ["//span[@id='productTitle']"],
                'price' => ["//span[@class='a-price-whole']"],
                'image_url' => ["//img[@id='landingImage']/@src"],
                'description' => ["//div[@id='feature-bullets']"],
                'stars' => ["//span[@data-hook='rating-out-of-text']"],
            ]
        ];
    }
    
    /**
     * Override to extract reviews from product detail pages
     */
    public function extractProducts(string $html, string $url): array
    {
        $products = parent::extractProducts($html, $url);
        
        // If single product page, try to extract reviews
        if (count($products) === 1 && str_contains($url, '/dp/')) {
            $dom = HtmlUtils::dom($html);
            $xpath = HtmlUtils::xp($dom);
            
            $reviews = [];
            $reviewNodes = $xpath->query("//div[@data-hook='review']");
            
            foreach ($reviewNodes as $reviewNode) {
                $author = $xpath->evaluate("string(.//span[@class='a-profile-name'])", $reviewNode);
                $rating = $xpath->evaluate("string(.//i[@data-hook='review-star-rating']//span)", $reviewNode);
                $text = $xpath->evaluate("string(.//span[@data-hook='review-body'])", $reviewNode);
                
                if ($author && $text) {
                    $reviews[] = [
                        'author' => trim($author),
                        'rating' => $this->parseStarRating($rating),
                        'text' => trim($text)
                    ];
                }
                
                // Limit to first 10 reviews
                if (count($reviews) >= 10) {
                    break;
                }
            }
            
            if (!empty($reviews)) {
                $products[0]['reviews'] = $reviews;
            }
        }
        
        return $products;
    }
    
    private function parseStarRating(string $text): ?float
    {
        if (preg_match('/(\d+(?:\.\d+)?)\s*out\s*of\s*5/i', $text, $matches)) {
            return (float) $matches[1];
        }
        return null;
    }
    
    /**
     * Override sanitize to handle Amazon-specific data cleaning
     */
    public function sanitize(array $data): array
    {
        $sanitized = parent::sanitize($data);
        
        // Amazon-specific: Clean up price format
        if (isset($sanitized['price']) && is_string($sanitized['price'])) {
            $sanitized['price'] = $this->cleanAmazonPrice($sanitized['price']);
        }
        
        // Amazon-specific: Clean up image URLs
        if (isset($sanitized['image_url'])) {
            $sanitized['image_url'] = $this->cleanAmazonImageUrl($sanitized['image_url']);
        }
        
        return $sanitized;
    }
    
    private function cleanAmazonPrice($price): ?float
    {
        // Remove currency symbols and convert to float
        $price = preg_replace('/[^0-9.]/', '', $price);
        return is_numeric($price) ? (float) $price : null;
    }
    
    private function cleanAmazonImageUrl($url): ?string
    {
        if (!$url) return null;
        
        // Remove size constraints to get high-res image
        return preg_replace('/\._[^.]+_\./', '.', $url);
    }
}