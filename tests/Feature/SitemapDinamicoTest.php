<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\FunnelPage;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SitemapDinamicoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::esquecerMemoria();
        Cache::flush();
        $this->seed();
        Setting::esquecerMemoria();
        Cache::flush();
    }

    public function test_sitemap_xml_retorna_xml_valido_com_rotas_publicas_segmentos_paginas_e_produtos(): void
    {
        $resposta = $this->get('/sitemap.xml');

        $resposta->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8');

        $xml = $resposta->getContent();
        $doc = @simplexml_load_string($xml);

        $this->assertNotFalse($doc, 'O XML gerado para /sitemap.xml não é válido.');
        $this->assertSame('urlset', $doc->getName());

        $locs = [];
        foreach ($doc->url as $url) {
            $locs[] = (string) $url->loc;
        }

        $this->assertContains(rtrim(url('/'), '/').'/', $locs);
        $this->assertContains(url('/solucoes'), $locs);
        $this->assertContains(url('/para-quem'), $locs);
        $this->assertContains(url('/planos'), $locs);
        $this->assertContains(url('/como-funciona'), $locs);
        $this->assertContains(url('/faq'), $locs);
        $this->assertContains(url('/videos'), $locs);
        $this->assertContains(url('/contato'), $locs);
        $this->assertContains(url('/rastreamento'), $locs);
        $this->assertContains(url('/privacidade'), $locs);
        $this->assertContains(url('/loja'), $locs);
        $this->assertContains(url('/p/sobre'), $locs);

        foreach ((array) config('golden.segmentos', []) as $segmento) {
            $this->assertContains(url('/para-quem/'.$segmento['slug']), $locs);
        }

        $produtoAtivo = Product::ativos()->firstOrFail();
        $this->assertContains(url('/loja/'.$produtoAtivo->slug), $locs);

        $this->get('/')
            ->assertOk()
            ->assertSee('<link rel="sitemap" type="application/xml" title="Sitemap" href="'.route('site.sitemap').'">', false);
    }

    public function test_sitemap_exclui_funis_rotas_privadas_paginas_rascunho_e_produtos_inativos(): void
    {
        $paginaRascunho = Page::create([
            'titulo' => 'Rascunho Oculto Sitemap',
            'slug' => 'rascunho-oculto-sitemap',
            'corpo' => '<p>Interno</p>',
            'publicada' => false,
        ]);

        $categoriaVazia = Category::create([
            'nome' => 'Categoria Sem Produtos',
            'slug' => 'categoria-sem-produtos',
            'ativa' => true,
            'ordem' => 99,
        ]);

        $produtoInativo = Product::create([
            'category_id' => $categoriaVazia->id,
            'nome' => 'Produto Desativado Sitemap',
            'slug' => 'produto-desativado-sitemap',
            'preco_cents' => 9900,
            'ativo' => false,
        ]);

        $funil = FunnelPage::firstOrFail();

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringNotContainsString('/p/'.$paginaRascunho->slug, $xml);
        $this->assertStringNotContainsString('/loja/'.$produtoInativo->slug, $xml);
        $this->assertStringNotContainsString('categoria='.$categoriaVazia->slug, $xml);
        $this->assertStringNotContainsString('/c/'.$funil->slug, $xml);
        $this->assertStringNotContainsString('/admin', $xml);
        $this->assertStringNotContainsString('/portal', $xml);
        $this->assertStringNotContainsString('/login', $xml);
    }

    public function test_sitemap_reflete_alteracoes_dinamicas_e_desativacao_da_loja_invalidando_cache(): void
    {
        $inicial = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/loja', $inicial);

        // Cache quente não consulta o banco e respeita o domínio da requisição atual.
        DB::enableQueryLog();
        DB::flushQueryLog();
        $outroHost = $this->get('https://goldenrastreamento.com.br/sitemap.xml')->assertOk()->getContent();
        $queriesQuente = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], $queriesQuente);
        $this->assertStringContainsString('https://goldenrastreamento.com.br/solucoes', $outroHost);

        $paginaNova = Page::create([
            'titulo' => 'Nova Página Dinâmica',
            'slug' => 'nova-pagina-dinamica-sitemap',
            'corpo' => '<p>Conteúdo publicado.</p>',
            'publicada' => true,
        ]);

        $comNovaPagina = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/p/'.$paginaNova->slug, $comNovaPagina);

        Setting::set('loja_ativa', '0');

        $semLoja = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringNotContainsString('<loc>'.url('/loja').'</loc>', $semLoja);
        $this->assertStringNotContainsString(url('/loja/'), $semLoja);
    }

    public function test_robots_txt_dinamico_aponta_para_sitemap_e_protege_areas_privadas(): void
    {
        $resposta = $this->get('/robots.txt');

        $resposta->assertOk();
        $this->assertStringStartsWith('text/plain', (string) $resposta->headers->get('Content-Type'));

        $conteudo = $resposta->getContent();
        $this->assertStringContainsString('Disallow: /admin', $conteudo);
        $this->assertStringContainsString('Disallow: /portal', $conteudo);
        $this->assertStringContainsString('Disallow: /c/', $conteudo);
        $this->assertStringContainsString('Sitemap: '.route('site.sitemap'), $conteudo);
    }
}
