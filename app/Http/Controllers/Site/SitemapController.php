<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Sitemap;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Entrega o sitemap.xml e o robots.txt dinâmicos para mecanismos de busca.
 */
class SitemapController extends Controller
{
    public function index(Request $request): Response
    {
        return response(Sitemap::xml($request->getSchemeAndHttpHost()), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
    }

    public function robots(): Response
    {
        return response(Sitemap::robots(route('site.sitemap')), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
