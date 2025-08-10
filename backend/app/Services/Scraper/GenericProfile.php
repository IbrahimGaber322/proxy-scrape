<?php

namespace App\Services\Scraper;

class GenericProfile extends WebsiteProfile
{
    public function getDomain(): string 
    { 
        return '*'; 
    }
    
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