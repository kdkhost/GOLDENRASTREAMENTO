<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Faq;
use App\Models\Page;
use App\Models\Product;
use App\Models\Video;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Monta e armazena em cache as URLs públicas indexáveis para sitemap.xml e robots.txt.
 *
 * Guarda caminhos relativos para que cache compartilhado funcione em qualquer domínio
 * (localhost, homologação ou produção), mantendo zero consultas SQL com cache quente.
 * Gravações em páginas, produtos, categorias, FAQs, vídeos ou configurações invalidam
 * a chave `golden.sitemap_entradas`.
 */
class Sitemap
{
    public const CACHE_KEY = 'golden.sitemap_entradas';

    /**
     * Lista estruturada de rotas indexáveis já deduplicadas.
     *
     * @return array<int, array{path: string, lastmod: ?string, changefreq: string, priority: string}>
     */
    public static function entradas(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $itens = [];
            $vistos = [];

            $adicionar = static function (
                string $path,
                string $changefreq,
                string $priority,
                ?string $lastmod = null
            ) use (&$itens, &$vistos): void {
                if (isset($vistos[$path])) {
                    return;
                }

                $vistos[$path] = true;
                $itens[] = [
                    'path' => $path,
                    'lastmod' => $lastmod,
                    'changefreq' => $changefreq,
                    'priority' => $priority,
                ];
            };

            $ultimoProduto = self::dataIso(Product::ativos()->max('updated_at'));
            $ultimaPagina = self::dataIso(Page::publicadas()->max('updated_at'));
            $ultimoFaq = self::dataIso(Faq::ativas()->max('updated_at'));
            $ultimoVideo = self::dataIso(Video::ativas()->max('updated_at'));
            $ultimaHome = self::maiorData([$ultimoProduto, $ultimaPagina, $ultimoFaq, $ultimoVideo]);

            // Páginas institucionais e rotas principais do site público.
            $adicionar('/', 'daily', '1.0', $ultimaHome);
            $adicionar('/solucoes', 'weekly', '0.9');
            $adicionar('/para-quem', 'weekly', '0.9');

            foreach ((array) config('golden.segmentos', []) as $segmento) {
                $slug = trim((string) ($segmento['slug'] ?? ''));
                if ($slug !== '') {
                    $adicionar('/para-quem/'.$slug, 'weekly', '0.8');
                }
            }

            $adicionar('/planos', 'weekly', '0.9');
            $adicionar('/como-funciona', 'monthly', '0.8');
            $adicionar('/faq', 'weekly', '0.8', $ultimoFaq);
            $adicionar('/videos', 'weekly', '0.7', $ultimoVideo);
            $adicionar('/contato', 'monthly', '0.8');
            $adicionar('/rastreamento', 'monthly', '0.6');
            $adicionar('/privacidade', 'yearly', '0.3');

            // Páginas dinâmicas publicadas pelo CMS (/p/{slug}). Páginas de funil (/c/{slug}) são noindex.
            Page::publicadas()
                ->get(['slug', 'updated_at'])
                ->each(function (Page $pagina) use ($adicionar): void {
                    $adicionar(
                        '/p/'.$pagina->slug,
                        'weekly',
                        '0.7',
                        $pagina->updated_at?->toAtomString()
                    );
                });

            // Vitrine, categorias ativas e produtos ativos (apenas quando a loja está ligada).
            if (loja_ativa()) {
                $adicionar('/loja', 'daily', '0.9', $ultimoProduto);

                Category::ativas()
                    ->whereHas('products', fn ($q) => $q->where('ativo', true))
                    ->get(['slug', 'updated_at'])
                    ->each(function (Category $categoria) use ($adicionar): void {
                        $adicionar(
                            '/loja?categoria='.$categoria->slug,
                            'daily',
                            '0.8',
                            $categoria->updated_at?->toAtomString()
                        );
                    });

                Product::ativos()
                    ->orderByDesc('destaque')
                    ->orderBy('ordem')
                    ->get(['slug', 'updated_at'])
                    ->each(function (Product $produto) use ($adicionar): void {
                        $adicionar(
                            '/loja/'.$produto->slug,
                            'weekly',
                            '0.8',
                            $produto->updated_at?->toAtomString()
                        );
                    });
            }

            return $itens;
        });
    }

    /**
     * Serializa o documento XML no padrão Sitemaps 0.9 usando o host base informado.
     */
    public static function xml(string $baseUrl): string
    {
        $base = rtrim($baseUrl, '/');
        $linhas = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach (self::entradas() as $entrada) {
            $loc = $entrada['path'] === '/' ? $base.'/' : $base.$entrada['path'];

            $linhas[] = '  <url>';
            $linhas[] = '    <loc>'.self::escaparXml($loc).'</loc>';

            if ($entrada['lastmod'] !== null) {
                $linhas[] = '    <lastmod>'.self::escaparXml($entrada['lastmod']).'</lastmod>';
            }

            $linhas[] = '    <changefreq>'.self::escaparXml($entrada['changefreq']).'</changefreq>';
            $linhas[] = '    <priority>'.self::escaparXml($entrada['priority']).'</priority>';
            $linhas[] = '  </url>';
        }

        $linhas[] = '</urlset>';

        return implode("\n", $linhas)."\n";
    }

    /**
     * Gera o robots.txt dinâmico apontando para o sitemap XML e protegendo rotas privadas.
     */
    public static function robots(string $sitemapUrl): string
    {
        return implode("\n", [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /portal',
            'Disallow: /login',
            'Disallow: /esqueci-senha',
            'Disallow: /redefinir-senha',
            'Disallow: /dois-fatores',
            'Disallow: /loja/carrinho',
            'Disallow: /loja/checkout',
            'Disallow: /loja/pedido',
            'Disallow: /c/',
            '',
            'Sitemap: '.$sitemapUrl,
            '',
        ]);
    }

    private static function escaparXml(string $valor): string
    {
        return htmlspecialchars($valor, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    private static function dataIso(mixed $valor): ?string
    {
        if (! $valor) {
            return null;
        }

        try {
            return Carbon::parse($valor)->toAtomString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, ?string>  $datas
     */
    private static function maiorData(array $datas): ?string
    {
        $validas = array_values(array_filter($datas));

        if ($validas === []) {
            return null;
        }

        usort($validas, static fn (string $a, string $b): int => strcmp($b, $a));

        return $validas[0];
    }
}
