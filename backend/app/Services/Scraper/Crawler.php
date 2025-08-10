<?php

namespace App\Services\Scraper;

use Illuminate\Support\Facades\Log;

final class Crawler
{
    public static function defaultScopePrefix(string $startUrl): string
    {
        $path = parse_url($startUrl, PHP_URL_PATH) ?: '/';
        $pos = strpos($path, '/allinone');
        if ($pos !== false)
            return substr($path, 0, $pos + strlen('/allinone'));
        // directory of start path
        $pref = rtrim($path, '/');
        return $pref === '' ? '/' : $pref;
    }

    public static function extractLinks(string $html, string $baseUrl, string $scopePrefix): array
    {
        $dom = HtmlUtils::dom($html);
        $xp = HtmlUtils::xp($dom);
        $found = [];

        $pb = parse_url($baseUrl);
        $host = strtolower($pb['host'] ?? '');

        foreach ($xp->query("//a[@href]") as $a) {
            $href = trim($a->getAttribute('href'));
            if ($href === '' || $href[0] === '#')
                continue;

            $abs = HtmlUtils::resolveUrl($baseUrl, $href);
            $p = parse_url($abs);
            if (!$p)
                continue;
            if (strtolower($p['host'] ?? '') !== $host)
                continue;

            $path = $p['path'] ?? '/';
            if (!str_starts_with($path, $scopePrefix))
                continue;

            $found[] = HtmlUtils::normalizeUrl($abs);
        }

        foreach ($xp->query("//link[@rel='next']/@href") as $n) {
            $found[] = HtmlUtils::normalizeUrl(HtmlUtils::resolveUrl($baseUrl, $n->nodeValue));
        }
        foreach ($xp->query("//ul[contains(@class,'pagination')]//a[@href]") as $a) {
            $found[] = HtmlUtils::normalizeUrl(HtmlUtils::resolveUrl($baseUrl, $a->getAttribute('href')));
        }

        return array_values(array_unique($found));
    }
}
