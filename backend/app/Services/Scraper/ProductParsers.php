<?php

namespace App\Services\Scraper;

use DOMXPath;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class ProductParsers
{
    /** Parse a product LIST page robustly. */
    public static function parseProductList(string $html, string $baseUrl): array
    {
        $dom = HtmlUtils::dom($html);
        $xp = HtmlUtils::xp($dom);
        $out = [];
        $seen = [];

        // ====== Phase 1: very specific Bootstrap "thumbnail" cards (WebScraper test site uses this) ======
        $thumbs = $xp->query("
            //div[contains(concat(' ', normalize-space(@class), ' '), ' thumbnail ')]
              [not(ancestor::nav or ancestor::header or ancestor::footer or ancestor::aside)]
              [descendant::a[contains(@class,'title')]]
              [descendant::*[contains(concat(' ',translate(@class,'PRICE','price'),' '),' price ')]]
        ");

        if ($thumbs && $thumbs->length) {
            foreach ($thumbs as $node) {
                $a = $xp->query(".//a[contains(@class,'title')][@href and not(starts-with(@href,'#'))][1]", $node)->item(0);
                if (!$a)
                    continue;

                $title = trim((string) ($a->getAttribute('title') ?: $a->textContent));
                if ($title === '' || self::looksLikeNavTitle($title))
                    continue;

                $href = trim((string) $a->getAttribute('href'));
                if ($href === '')
                    continue;

                $url = HtmlUtils::resolveUrl($baseUrl, $href);
                if (self::sameDoc($url, $baseUrl))
                    continue;

                $priceRaw = trim((string) $xp->evaluate("string(.//h4[contains(@class,'price')])", $node));
                $price = $priceRaw !== '' ? HtmlUtils::parsePriceText($priceRaw) : null;

                // Require a price on list pages to reduce noise
                if ($price === null)
                    continue;

                $imgAttr = trim((string) $xp->evaluate("string(.//img/@srcset | .//img/@data-srcset | .//img/@src | .//img/@data-src)", $node));
                $image = $imgAttr !== '' ? HtmlUtils::bestImageUrl($baseUrl, $imgAttr) : null;
                if ($image && self::looksLikeLogoOrIcon($image))
                    $image = null;

                $desc = trim((string) $xp->evaluate("string(.//p[contains(@class,'description')])", $node));
                $desc = $desc !== '' ? $desc : null;

                // Get stars from data-rating attribute or count star elements
                $ratingNode = $xp->query(".//*[@data-rating]", $node)->item(0);
                $stars = null;
                if ($ratingNode) {
                    $stars = (float) $ratingNode->getAttribute('data-rating');
                } else {
                    // Fallback to counting star icons (Bootstrap or custom)
                    $starCount = $xp->evaluate("count(.//span[contains(@class,'star') and not(contains(@class,'empty'))])", $node);
                    $stars = $starCount > 0 ? (float) $starCount : null;
                }

                $key = strtolower($url . '|' . $title);
                if (isset($seen[$key]))
                    continue;
                $seen[$key] = true;

                $out[] = [
                    'title' => $title,
                    'price' => $price,
                    'image_url' => $image,
                    'url' => $url,
                    'description' => $desc,
                    'stars' => $stars,
                ];
            }
            if (!empty($out))
                return array_values($out);
        }

        // ====== Phase 2: generic card detection ======
        // Only run if Phase 1 didn't find products (avoid duplicates)
        // Simplified: look for divs with product-like classes that have links and prices
        $cards = $xp->query("
            //div[contains(@class,'card') or contains(@class,'product') or contains(@class,'item')]
              [not(ancestor::nav or ancestor::header or ancestor::footer or ancestor::aside)]
              [not(ancestor::div[contains(@class,'thumbnail')])]
              [descendant::a[@href and not(starts-with(@href,'#'))]]
              [descendant::*[contains(translate(concat(' ',@class,' '),'PRICE','price'),' price ')]]
        ");

        if ($cards && $cards->length) {
            foreach ($cards as $card) {
                // Prefer <a class="title">; else any <a> whose href looks like a product detail
                $a = $xp->query(".//a[@href and not(starts-with(@href,'#')) and contains(translate(@class,'TITLE','title'),'title')][1]", $card)->item(0);
                if (!$a) {
                    foreach ($xp->query(".//a[@href and not(starts-with(@href,'#'))]", $card) as $cand) {
                        $href = trim((string) $cand->getAttribute('href'));
                        if ($href === '' || $href === '/' || $href === '#')
                            continue;
                        if (!self::hrefLooksProducty($href))
                            continue;
                        $a = $cand;
                        break;
                    }
                }
                if (!$a)
                    continue;

                $title = trim((string) ($a->getAttribute('title') ?: $a->textContent));
                if ($title === '' || self::looksLikeNavTitle($title))
                    continue;

                $url = HtmlUtils::resolveUrl($baseUrl, trim((string) $a->getAttribute('href')));
                if (self::sameDoc($url, $baseUrl))
                    continue;

                // Price strictly from same card
                $priceNode = $xp->query(".//*[contains(translate(@class,'PRICE','price'),'price') or contains(translate(@id,'PRICE','price'),'price')][1]", $card)->item(0);
                $priceRaw = $priceNode ? trim((string) $priceNode->textContent) : '';
                if ($priceRaw === '') {
                    foreach ($xp->query(".//h1|.//h2|.//h3|.//h4|.//span|.//div", $card) as $n) {
                        $t = trim((string) $n->textContent);
                        if ($t !== '' && preg_match('/(\p{Sc}|USD|EUR|GBP|EGP|SAR|AED)?\s*\d[\d\.\,\s]*/u', $t)) {
                            $priceRaw = $t;
                            break;
                        }
                    }
                }
                $price = $priceRaw !== '' ? HtmlUtils::parsePriceText($priceRaw) : null;

                // Require price to avoid “Home” polluting rows
                if ($price === null)
                    continue;

                // Image from the same card
                $imgAttr = trim((string) $xp->evaluate("string(.//img/@srcset | .//img/@data-srcset | .//img/@src | .//img/@data-src)", $card));
                $image = $imgAttr !== '' ? HtmlUtils::bestImageUrl($baseUrl, $imgAttr) : null;
                if ($image && self::looksLikeLogoOrIcon($image))
                    $image = null;

                // Get description
                $descNode = $xp->query(".//p[contains(@class,'description')]", $card)->item(0);
                $description = $descNode ? trim($descNode->textContent) : null;

                // Get stars
                $ratingNode = $xp->query(".//*[@data-rating]", $card)->item(0);
                $stars = null;
                if ($ratingNode) {
                    $stars = (float) $ratingNode->getAttribute('data-rating');
                } else {
                    $starCount = $xp->evaluate("count(.//span[contains(@class,'star') and not(contains(@class,'empty'))])", $card);
                    $stars = $starCount > 0 ? (float) $starCount : null;
                }

                $key = strtolower($url . '|' . $title);
                if (isset($seen[$key]))
                    continue;
                $seen[$key] = true;

                $out[] = [
                    'title' => $title,
                    'price' => $price,
                    'image_url' => $image,
                    'url' => $url,
                    'description' => $description,
                    'stars' => $stars,
                ];
            }
        }

        // Only treat as list if we actually found multiple distinct items
        if (count($out) < 2)
            return [];
        return array_values($out);
    }

    /** Parse a SINGLE product page. */
    public static function parseSingleProduct(string $html, string $baseUrl): ?array
    {
        $dom = HtmlUtils::dom($html);
        $xp = HtmlUtils::xp($dom);

        $title = null;
        foreach ([
            'string(//h1[contains(@class,"product")])',
            'string(//h1[contains(@class,"title")])',
            'string(//h4[contains(@class,"title")])',
            'string(//h2[contains(@class,"title")])',
            'string(//h3[contains(@class,"title")])',
            'string(//h1)',
            'string(//meta[@property="og:title"]/@content)',
            'string(//meta[@name="title"]/@content)',
            'string(//title)',
        ] as $sel) {
            $val = trim((string) $xp->evaluate($sel));
            if ($val !== '' && !self::looksLikeNavTitle($val)) {
                $title = $val;
                break;
            }
        }

        $price = null;
        foreach ([
            'string(//*[@data-testid="price"])',
            'string(//*[contains(@class,"price")])',
            'string(//*[contains(@id,"price")])',
            'string(//meta[@property="product:price:amount"]/@content)',
        ] as $sel) {
            $raw = trim((string) $xp->evaluate($sel));
            if ($raw !== '') {
                $p = HtmlUtils::parsePriceText($raw);
                if ($p !== null) {
                    $price = $p;
                    break;
                }
            }
        }

        $imgAttr = null;
        foreach ([
            'string(//meta[@property="og:image"]/@content)',
            'string(//link[@rel="image_src"]/@href)',
            'string(//img[contains(@class,"product")]/@srcset | //img[contains(@class,"product")]/@src)',
            'string(//img[contains(@class,"main")]/@srcset | //img[contains(@class,"main")]/@src)',
            'string(//img[1]/@srcset | //img[1]/@src)',
        ] as $sel) {
            $a = trim((string) $xp->evaluate($sel));
            if ($a !== '') {
                $imgAttr = $a;
                break;
            }
        }
        $image = $imgAttr ? HtmlUtils::bestImageUrl($baseUrl, $imgAttr) : null;
        if ($image && self::looksLikeLogoOrIcon($image))
            $image = null;

        if ($title && $price !== null) {
            return [
                'title' => $title,
                'price' => $price,
                'image_url' => $image,
                'url' => $baseUrl,
                'description' => trim((string) $xp->evaluate('string(//meta[@name="description"]/@content)')) ?: null,
                'stars' => null,
            ];
        }
        return null;
    }

    /** JSON-LD / Microdata (kept conservative). */
    public static function parseJsonLdOrMicrodata(string $html, string $baseUrl): ?array
    {
        if (!preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m))
            return null;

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
                    foreach ((array) $offers as $o) {
                        $price = $price ?? ($o['price'] ?? null);
                    }

                    $title = $node['name'] ?? $node['title'] ?? null;
                    $image = $node['image'] ?? null;
                    if (is_array($image))
                        $image = $image[0] ?? null;

                    if ($title && $price !== null) {
                        $p = is_numeric($price) ? (float) $price : HtmlUtils::parsePriceText((string) $price);
                        return [
                            [
                                'title' => trim($title),
                                'price' => $p,
                                'image_url' => $image ? HtmlUtils::resolveUrl($baseUrl, $image) : null,
                                'url' => $baseUrl,
                                'description' => $node['description'] ?? null,
                                'stars' => null,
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
                            $url = HtmlUtils::resolveUrl($baseUrl, $url);
                        if ($name && $url) {
                            if (self::sameDoc($url, $baseUrl) || self::looksLikeNavTitle($name))
                                continue;
                            $items[] = [
                                'title' => trim($name),
                                'price' => null,
                                'image_url' => $img ? HtmlUtils::resolveUrl($baseUrl, is_array($img) ? ($img[0] ?? $img) : $img) : null,
                                'url' => $url,
                                'description' => null,
                                'stars' => null,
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

    // ---------------- helpers ----------------

    /** Prevent grabbing nav crumbs like "Home", "Categories", etc. */
    private static function looksLikeNavTitle(string $t): bool
    {
        $t = trim(Str::of($t)->lower());
        if ($t === '')
            return true;
        $bad = ['home', 'categories', 'all products', 'shop', 'store', 'catalog', 'menu', 'search', 'login', 'sign in', 'signup', 'register', 'test sites'];
        
        // Filter out webscraper.io specific navigation titles
        if (str_contains($t, 'web scraper')) {
            return true;
        }
        
        return in_array($t, $bad, true);
    }

    /** Treat as a product-ish href if it contains common product path hints. */
    private static function hrefLooksProducty(string $href): bool
    {
        $h = strtolower($href);
        return (bool) preg_match('~/(product|products|p|item|sku)/~', $h);
    }

    /** Same document or category page (skip). */
    private static function sameDoc(string $a, string $b): bool
    {
        $na = HtmlUtils::normalizeUrl($a);
        $nb = HtmlUtils::normalizeUrl($b);
        return $na === $nb;
    }

    /** Filter out obvious non-product images (logos, icons, sprites). */
    private static function looksLikeLogoOrIcon(string $url): bool
    {
        $u = strtolower($url);
        if (preg_match('~(logo|brand|header|sprite|icon|favicon)~', $u))
            return true;
        // common placeholder on WebScraper test site
        if (str_ends_with($u, '/cart2.png'))
            return true;
        return false;
    }
}
