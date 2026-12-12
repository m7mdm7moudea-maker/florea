<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * IndexNow: tells Bing (whose index ChatGPT search and Copilot read) and others which store pages changed, instead of
 * waiting for their next crawl. The key only proves control of the site: it is public at `/indexnow.txt` by design.
 */
class IndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';

    public static function key(): string
    {
        return substr(hash('sha256', 'indexnow|'.self::store()), 0, 32);
    }

    /** @param list<string> $urls */
    public static function submit(array $urls): void
    {
        if ($urls === [] || ! app()->isProduction()) {
            return;
        }
        Http::timeout(10)->post(self::ENDPOINT, [
            'host' => parse_url(self::store(), PHP_URL_HOST),
            'key' => self::key(),
            'keyLocation' => self::store().'/indexnow.txt',
            'urlList' => $urls,
        ])->throw();
    }

    private static function store(): string
    {
        return rtrim((string) config('florea.store_url'), '/');
    }
}
