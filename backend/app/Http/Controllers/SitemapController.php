<?php

namespace App\Http\Controllers;

use App\Services\StorePages;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /** The store's sitemap, always current: the store serves the same content as a generated file. */
    public function show(StorePages $pages): Response
    {
        return response($pages->sitemap(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
