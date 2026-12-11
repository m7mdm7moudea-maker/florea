<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function show(): Response
    {
        $store = rtrim((string) config('florea.store_url'), '/');
        $e = fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $products = Product::query()
            ->where('visible', true)
            ->whereHas('category', fn ($q) => $q->where('visible', true))
            ->orderBy('sort')->orderBy('id')
            ->get(['id', 'updated_at']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        $xml .= '  <url><loc>'.$e($store.'/').'</loc></url>'."\n";
        foreach ($products as $p) {
            $xml .= '  <url><loc>'.$e($store.'/product.html?id='.rawurlencode($p->id)).'</loc>'
                .($p->updated_at ? '<lastmod>'.$p->updated_at->toDateString().'</lastmod>' : '').'</url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
