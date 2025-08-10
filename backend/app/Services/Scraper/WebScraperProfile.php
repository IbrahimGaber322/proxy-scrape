<?php

namespace App\Services\Scraper;

class WebScraperProfile extends WebsiteProfile
{
    public function getDomain(): string 
    { 
        return 'webscraper.io'; 
    }
    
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