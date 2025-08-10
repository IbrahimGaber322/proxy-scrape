# Website Profiles - Simple Guide

## Current Structure

The scraper uses a simple abstract class pattern with these core files:

1. **WebsiteProfile.php** - Abstract base class
2. **GenericProfile.php** - Default profile for unknown websites
3. **WebScraperProfile.php** - Profile for webscraper.io test sites
4. **ScrapingService.php** - Main service (203 lines)
5. **HttpFetcher.php** - HTTP client
6. **HtmlUtils.php** - DOM/URL utilities

## Adding a New Website Profile - Complete Steps

### Step 1: Create Your Profile Class

Extend `WebsiteProfile` and implement 2 required methods:

```php
namespace App\Services\Scraper;

class AmazonProfile extends WebsiteProfile
{
    public function getDomain(): string 
    { 
        return 'amazon.com'; 
    }
    
    public function getSelectors(): array
    {
        return [
            'container' => "//div[@data-component-type='s-search-result']",
            'title' => ".//h2//a//span",
            'price' => ".//span[@class='a-price']//span",
            'image' => ".//img[@class='s-image']/@src",
            'rating' => ".//span[@class='a-icon-alt']",
            'description' => ".//div[@class='description']",
            'single' => [
                'title' => ["//span[@id='productTitle']"],
                'price' => ["//span[@class='a-price-whole']"],
                'image_url' => ["//div[@id='imgTagWrapperId']//img/@src"],
                'description' => ["//div[@id='feature-bullets']"],
                'stars' => ["//span[@data-hook='rating-out-of-text']"],
            ]
        ];
    }
}
```

### Step 2: Register Your Profile

```php
// In your controller or where you use ScrapingService:
$service = new ScrapingService();
$service->registerProfile(new AmazonProfile());

// Or register in ScrapingService constructor for permanent registration:
// Edit ScrapingService.php line 26:
$this->registerProfile(new WebScraperProfile());
$this->registerProfile(new AmazonProfile()); // Add this line
```

### Step 3: Adding New Database Fields (if needed)

If you need to add new fields beyond the existing 7 (title, price, image_url, url, description, stars, reviews):

1. **Create a migration:**
```bash
php artisan make:migration add_new_fields_to_products_table
```

2. **Add the field to migration:**
```php
Schema::table('products', function (Blueprint $table) {
    $table->string('brand')->nullable()->after('title');
    $table->boolean('in_stock')->default(true)->after('price');
});
```

3. **Update Product model ($fillable array):**
```php
// In app/Models/Product.php
protected $fillable = [
    'title',
    'brand',      // Add new field
    'price',
    'in_stock',   // Add new field
    'image_url',
    'url',
    'description',
    'stars',
    'reviews'
];
```

4. **Update ScrapingService upsert fields (2 places):**
```php
// Line 78 in scrapeAndStore():
Product::upsert($chunk, ['url'], ['title', 'brand', 'price', 'in_stock', 'image_url', 'description', 'stars', 'reviews']);

// Line 126 in crawlAndStore():
Product::upsert($chunk, ['url'], ['title', 'brand', 'price', 'in_stock', 'image_url', 'description', 'stars', 'reviews']);
```

5. **Update WebsiteProfile sanitize method:**
```php
// In WebsiteProfile.php line 121, add new fields:
$fillable = ['title', 'brand', 'price', 'in_stock', 'image_url', 'url', 'description', 'stars', 'reviews'];

// Add sanitization logic in sanitizeField() method (line 135):
case 'brand':
    return mb_substr(trim($value), 0, 255);
case 'in_stock':
    return (bool) $value;
```

## Selector Structure

- **container**: XPath for product containers on list pages
- **title**: Relative XPath for product title
- **price**: Relative XPath for price
- **image**: Relative XPath for image URL
- **rating**: Relative XPath for rating
- **single**: Array of XPaths for single product pages

## Built-in Profiles

- **GenericProfile**: Default for unknown sites (catches common patterns)
- **WebScraperProfile**: Optimized for webscraper.io test sites

## Scalable Sanitization

The `sanitize()` method in WebsiteProfile is now scalable:

- **Automatic field detection**: Uses Product model's fillable fields
- **Field-specific validation**: Each field has proper constraints (lengths, types)
- **Supports all fields**: Including the `reviews` JSON field
- **Override-friendly**: Profiles can customize sanitization

Example with reviews (see ExampleAmazonProfile.php):

```php
class MyProfile extends WebsiteProfile {
    public function extractProducts($html, $url): array {
        $products = parent::extractProducts($html, $url);
        
        // Add reviews extraction
        $products[0]['reviews'] = [
            ['author' => 'John', 'rating' => 4.5, 'text' => 'Great!'],
            ['author' => 'Jane', 'rating' => 5.0, 'text' => 'Excellent']
        ];
        
        return $products;
    }
    
    // Override sanitize for custom logic
    public function sanitize(array $data): array {
        $sanitized = parent::sanitize($data);
        // Add custom sanitization...
        return $sanitized;
    }
}
```

Field constraints are enforced automatically:
- `title`: max 255 chars
- `description`: max 65535 chars (TEXT field)
- `price`: rounded to 2 decimals
- `stars`: 0-5 range, 2 decimals
- `reviews`: array, limited to 100 items

## Important Notes

### Current Limitations

1. **Field names are semi-hardcoded**: When adding new database fields, you need to update:
   - Product model's `$fillable` array
   - ScrapingService.php upsert calls (2 locations)
   - WebsiteProfile.php sanitize method

2. **JSON-LD parsing**: Uses generic parsing, not profile-specific

3. **Link extraction**: All profiles use the same basic crawling logic

### Quick Reference - Files to Edit

When adding a new field to the database:
1. `database/migrations/` - Create migration
2. `app/Models/Product.php` - Update $fillable array
3. `app/Services/ScrapingService.php` - Update lines 78 & 126 (upsert fields)
4. `app/Services/Scraper/WebsiteProfile.php` - Update line 121 (fillable) & add sanitization case

When adding a new website:
1. Create profile class extending WebsiteProfile
2. Register in ScrapingService constructor or at runtime

That's it! Simple, clean, maintainable, and scalable for most use cases.