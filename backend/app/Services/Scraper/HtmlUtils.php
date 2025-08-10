<?php

namespace App\Services\Scraper;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;

final class HtmlUtils
{
    public static function dom(string $html): DOMDocument
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();
        return $dom;
    }

    public static function xp(DOMDocument $dom): DOMXPath
    {
        return new DOMXPath($dom);
    }

    public static function resolveUrl(string $base, string $maybeRelative): string
    {
        if (str_starts_with($maybeRelative, '//')) {
            $scheme = parse_url($base, PHP_URL_SCHEME) ?: 'https';
            return $scheme . ':' . $maybeRelative;
        }
        $baseUri = Utils::uriFor($base);
        $relUri = Utils::uriFor($maybeRelative);
        return (string) UriResolver::resolve($baseUri, $relUri);
    }

    public static function normalizeUrl(string $url): string
    {
        $p = parse_url($url);
        if (!$p)
            return $url;
        $scheme = strtolower($p['scheme'] ?? 'http');
        $host = strtolower($p['host'] ?? '');
        $path = $p['path'] ?? '/';
        $query = $p['query'] ?? '';
        $port = $p['port'] ?? null;

        if ($path !== '/' && str_ends_with($path, '/'))
            $path = rtrim($path, '/');
        if ($query !== '') {
            parse_str($query, $q);
            $q = array_filter($q, fn($v, $k) => !preg_match('/^(utm_|fbclid$|gclid$|mc_eid$|spm$|yclid$|_hsenc$|_hsmi$)/i', $k), ARRAY_FILTER_USE_BOTH);
            ksort($q);
            $query = http_build_query($q);
        }
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))
            $port = null;

        $out = $scheme . '://' . $host . ($port ? ":$port" : "") . $path;
        if ($query !== '')
            $out .= '?' . $query;
        return $out;
    }

    public static function parsePriceText(string $txt): ?float
    {
        $txt = trim(preg_replace('/\s+/', ' ', $txt));
        $txt = preg_replace('/[A-Z]{2,3}\b|EGP|USD|EUR|SAR|AED|GBP|\$|€|£|ر\.?س|ج\.?م/u', ' ', $txt);
        $txt = trim(preg_replace('/\s+/', ' ', $txt));
        if (!preg_match('/([0-9][0-9\.\,\s]*)/', $txt, $m))
            return null;
        $num = trim($m[1]);

        $lastComma = strrpos($num, ',');
        $lastDot = strrpos($num, '.');
        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                $num = str_replace('.', '', $num);
                $num = str_replace(',', '.', $num);
            } else {
                $num = str_replace(',', '', $num);
            }
        } elseif ($lastComma !== false && $lastDot === false) {
            $parts = explode(',', $num);
            $num = strlen(end($parts)) === 3 ? str_replace(',', '', $num) : str_replace(',', '.', $num);
        } else {
            $parts = explode('.', $num);
            if (count($parts) > 2) {
                $last = array_pop($parts);
                $num = implode('', $parts) . '.' . $last;
            }
        }
        $num = preg_replace('/\s+/', '', $num);
        return is_numeric($num) ? (float) $num : null;
    }

    public static function bestImageUrl(string $baseUrl, string $attr): ?string
    {
        if (str_contains($attr, ' ')) {
            $best = null;
            $bestW = -1;
            foreach (explode(',', $attr) as $part) {
                $part = trim($part);
                if ($part === '')
                    continue;
                [$u, $w] = array_pad(preg_split('/\s+/', $part), 2, null);
                $width = 0;
                if ($w && preg_match('/(\d+)w/', $w, $m))
                    $width = (int) $m[1];
                if ($width >= $bestW) {
                    $bestW = $width;
                    $best = $u;
                }
            }
            return $best ? self::resolveUrl($baseUrl, $best) : null;
        }
        return self::resolveUrl($baseUrl, $attr);
    }
}
