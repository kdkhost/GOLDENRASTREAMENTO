<?php

namespace Tests\Feature;

use App\Livewire\RsaPreview;
use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\ConhecimentoItem;
use App\Models\Contract;
use App\Models\Conversa;
use App\Models\ConversaMensagem;
use App\Models\Coupon;
use App\Models\CronTarefa;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\Faq;
use App\Models\FunnelPage;
use App\Models\GoogleAdsPlano;
use App\Models\Lead;
use App\Models\Notificacao;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Testimonial;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\Video;
use App\Models\Visit;
use App\Services\Mail\EmailTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Cada página GET do painel precisa abrir para o administrador. É o teste que pega view
 * com nome de rota errado, componente recebendo prop desconhecida ou controller que
 * esqueceu uma variável — nada disso aparece em php artisan view:cache.
 */
class PaginasDoPainelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@golden.com.br')->firstOrFail();

        if (Customer::count() === 0) {
            Customer::create([
                'nome' => 'Cliente Páginas Teste',
                'documento' => '22233344455',
                'tipo' => 'fisica',
                'email' => 'cliente.paginas@exemplo.com.br',
                'status' => 'ativo',
                'owner_id' => $this->admin->id,
            ]);
        }

        if (Order::count() === 0) {
            Order::create([
                'nome' => 'Pedido Páginas Teste',
                'email' => 'pedido.paginas@exemplo.com.br',
                'telefone' => '11999990004',
                'tipo_pessoa' => 'fisica',
                'documento' => '22233344455',
                'entrega' => 'entrega',
                'subtotal_cents' => 19900,
                'total_cents' => 19900,
                'pagamento' => 'pix',
                'status' => 'pendente',
                'consent_given' => true,
            ]);
        }

        $necessarios = itens_por_pagina() + 1;
        while (Lead::count() < $necessarios) {
            $n = Lead::count() + 1;
            Lead::create([
                'name' => 'Lead Paginação '.$n,
                'phone' => '119999'.str_pad((string) $n, 5, '0', STR_PAD_LEFT),
                'status' => 'novo',
                'owner_id' => $this->admin->id,
                'consent_given' => true,
            ]);
        }
    }

    public function test_todas_as_paginas_do_painel_abrem_para_o_admin(): void
    {
        $produtos = Product::orderBy('id')->limit(2)->get();
        $umProduto = $produtos->first();

        // Chamado e contrato vivem sobre a ficha do CRM: sem um registro aberto, as
        // páginas de detalhe do atendimento não teriam o que mostrar.
        $cliente = Customer::firstOrFail();
        $chamado = Ticket::create([
            'customer_id' => $cliente->id,
            'assunto' => 'O rastreador parou de enviar',
            'canal' => 'portal',
            'status' => 'aberto',
            'prioridade' => 'normal',
        ]);
        TicketMessage::create(['ticket_id' => $chamado->id, 'customer_id' => $cliente->id, 'corpo' => 'Não recebo posição desde ontem.']);
        $contrato = Contract::create([
            'customer_id' => $cliente->id,
            'titulo' => 'Termo de adesão da plataforma',
            'tipo' => 'adesao',
            'status' => 'assinado',
        ]);

        // A jornada nasce de uma visita real: o site registra o acesso exatamente como
        // faria no navegador de um visitante vindo de uma conversa com a IA.
        $this->get('/?utm_source=chatgpt.com&utm_medium=ai-search&utm_campaign=teste')->assertOk();

        // A campanha de funil vem semeada: sem ela não haveria bloco nem contador para abrir.
        $funil = FunnelPage::firstOrFail();

        // O assistente também precisa de fila e de base: as duas telas de detalhe (a ficha do
        // que ele sabe e a conversa do visitante) não abrem sem registro.
        ConhecimentoItem::create([
            'titulo' => 'O que faço quando o aparelho fica sem sinal',
            'corpo' => 'Confira o chip e a alimentação; se persistir, abrimos chamado com a operadora.',
            'tags' => 'sinal, plataforma',
            'origem' => 'painel',
            'ativo' => true,
        ]);
        $conversa = Conversa::abrir('site', 'https://goldenrastreamento.com.br/planos');
        ConversaMensagem::create([
            'conversa_id' => $conversa->id,
            'autor' => 'cliente',
            'tipo' => 'texto',
            'corpo' => 'Vocês instalam em caminhão?',
        ]);

        // A agenda já vem semeada pela migration; a ficha da tarefa e a da notificação só
        // precisam existir para as rotas de detalhe terem o que abrir.
        $tarefa = CronTarefa::firstOrFail();
        $aviso = Notificacao::create([
            'tipo' => 'cron_falhou',
            'titulo' => 'A tarefa "'.$tarefa->nome.'" falhou',
            'texto' => 'O comando devolveu erro sem escrever saída.',
            'rota' => 'admin.crons.show',
            'rota_param' => (string) $tarefa->id,
            'dados_json' => ['tarefa_id' => $tarefa->id, 'comando' => $tarefa->comando],
            'user_id' => $this->admin->id,
            'chave' => 'teste:paginas:notificacao',
        ]);

        // A ficha do plano do copiloto só abre com um plano: é a rota de detalhe que a tela
        // do Google Ads gera depois de escrever o briefing.
        $planoDoCopiloto = GoogleAdsPlano::create([
            'user_id' => $this->admin->id,
            'nome' => 'Rastreamento para frotas',
            'status' => GoogleAdsPlano::RASCUNHO,
            'objetivo' => 'leads',
            'orcamento_diario_centavos' => 5000,
            'briefing_json' => ['nome' => 'Rastreamento para frotas', 'objetivo' => 'leads'],
            'plano_json' => [
                'nome' => 'Rastreamento para frotas',
                'objetivo' => 'leads',
                'estrategia_lance' => 'MAXIMIZE_CLICKS',
                'cpc_maximo_centavos' => 250,
                'url' => 'https://goldenrastreamento.com.br/frota',
                'regioes' => ['São Paulo'],
                'idiomas' => ['Português'],
                'grupos' => [[
                    'nome' => 'Rastreamento de frota',
                    'tema' => 'gestão de veículos',
                    'palavras_chave' => [['texto' => 'rastreamento de frota', 'correspondencia' => 'frase']],
                    'negativas' => ['grátis'],
                ]],
                'anuncios' => [
                    'titulos' => ['Rastreie sua frota', 'Gestão de frota 24h', 'Rastreamento veicular'],
                    'descricoes' => [
                        'Plataforma de rastreamento veicular com suporte 24 horas.',
                        'Acompanhe cada veículo da frota em tempo real.',
                    ],
                    'caminhos' => ['frota'],
                ],
                'justificativa' => 'Foco no serviço de frota e na região de atuação.',
                'orcamento_diario_centavos' => 5000,
            ],
            'validacao_json' => ['problemas' => [], 'avisos' => [], 'forca' => []],
            'modelo' => 'gemini/gemini-3-flash-preview',
        ]);

        $cupom = Coupon::first() ?? Coupon::create([
            'codigo' => 'PAGINAS10',
            'descricao' => 'Cupom teste rotas do painel',
            'tipo' => 'percentual',
            'valor' => 10,
            'ativo' => true,
        ]);

        app(EmailTemplateService::class)->garantirPadroes();
        $templateEmail = EmailTemplate::firstOrFail();

        $pedido = Order::firstOrFail();
        if (! $pedido->codigo_rastreio) {
            $pedido->update([
                'transportadora' => 'correios_sedex',
                'codigo_rastreio' => 'QB123456789BR',
                'status' => 'enviado',
            ]);
        }

        $parametros = [
            'admin.assistente.conhecimento.edit' => ['item' => ConhecimentoItem::firstOrFail()],
            'admin.assistente.conversas.show' => ['conversa' => $conversa],
            'admin.atribuicao.show' => ['visita' => Visit::latest('id')->firstOrFail()],
            'admin.campanhas.edit' => ['campaign' => Campaign::firstOrFail()],
            'admin.catalogo.categorias.edit' => ['category' => Category::firstOrFail()],
            'admin.catalogo.cupons.edit' => ['cupom' => $cupom],
            'admin.catalogo.fornecedores.edit' => ['fornecedor' => Supplier::firstOrFail()],
            'admin.catalogo.produtos.edit' => ['produto' => $umProduto],
            'admin.catalogo.produtos.estoque.show' => ['produto' => $umProduto],
            'admin.chamados.show' => ['chamado' => $chamado],
            'admin.clientes.show' => ['cliente' => Customer::firstOrFail()],
            'admin.clientes.edit' => ['cliente' => Customer::firstOrFail()],
            'admin.contratos.edit' => ['contrato' => $contrato],
            'admin.conteudo.depoimentos.edit' => ['depoimento' => Testimonial::firstOrFail()],
            'admin.conteudo.faqs.edit' => ['faq' => Faq::firstOrFail()],
            'admin.conteudo.paginas.edit' => ['pagina' => Page::firstOrFail()],
            'admin.conteudo.videos.edit' => ['video' => Video::firstOrFail()],
            'admin.crons.edit' => ['tarefa' => $tarefa],
            'admin.crons.show' => ['tarefa' => $tarefa],
            'admin.erros.edit' => ['code' => 404],
            'admin.erros.preview' => ['code' => 404],
            'admin.funil.blocos.create' => ['pagina' => $funil],
            'admin.funil.blocos.edit' => ['pagina' => $funil, 'bloco' => $funil->blocks()->firstOrFail()],
            'admin.funil.edit' => ['pagina' => $funil],
            'admin.funil.show' => ['pagina' => $funil],
            'admin.google-ads.copiloto.show' => ['plano' => $planoDoCopiloto],
            'admin.google-ads.copiloto.editar' => ['plano' => $planoDoCopiloto],
            'admin.leads.show' => ['lead' => Lead::firstOrFail()],
            'admin.notificacoes.show' => ['notificacao' => $aviso],
            'admin.pedidos.show' => ['pedido' => $pedido],
            'admin.pedidos.rastreio.consultar' => ['pedido' => $pedido],
            'admin.templates-email.edit' => ['chave' => $templateEmail->chave],
            'admin.usuarios.edit' => ['user' => $this->admin],
        ];

        $this->actingAs($this->admin);
        $abertas = 0;

        foreach (Route::getRoutes() as $rota) {
            $nome = $rota->getName();

            if (! $nome || ! str_starts_with($nome, 'admin.') || ! in_array('GET', $rota->methods(), true) || $nome === 'admin.') {
                continue;
            }

            // A exportação é download, não página, e as telas vivas de campanha/asset exigem uma
            // conta do Google Ads conectada e leitura da API — já cobertas em ConexaoGoogleAdsTest
            // e CopilotoDoGoogleAdsTest.
            if (
                $nome === 'admin.google-ads.relatorio.exportar'
                || $nome === 'admin.google-ads.asset.imagem'
                || str_starts_with($nome, 'admin.google-ads.campanhas.')
            ) {
                continue;
            }

            $url = route($nome, $parametros[$nome] ?? []);
            $resposta = $this->get($url);

            $this->assertSame(200, $resposta->getStatusCode(), "A página {$nome} ({$url}) não abriu.");
            $abertas++;
        }

        $this->assertGreaterThanOrEqual(41, $abertas, 'O painel tem menos páginas GET do que o esperado — algo sumiu do menu.');
    }

    public function test_as_paginas_de_lista_respeitam_os_filtros(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('admin.leads.index', ['status' => 'novo', 'campanha' => Campaign::firstOrFail()->id, 'busca' => 'a']))->assertOk();
        $this->get(route('admin.clientes.index', ['status' => 'ativo', 'busca' => 'a']))->assertOk();
        $this->get(route('admin.pedidos.index', ['status' => 'pendente', 'busca' => 'GR']))->assertOk();
        $this->get(route('admin.catalogo.produtos.index', ['estoque' => 'baixo', 'categoria' => Category::firstOrFail()->id]))->assertOk();
        $this->get(route('admin.activities.index', ['acao' => 'lead_recebido']))->assertOk();
    }

    public function test_a_paginacao_e_do_painel_e_nao_do_framework(): void
    {
        // O view default do Laravel é o do Tailwind: dentro do Bootstrap ele sai como caixa
        // sem estilo, em inglês, e com um SVG de ícone sem largura — desenhado do tamanho da
        // tela. Um único view, registrado no provider, atende painel e portal.
        $this->actingAs($this->admin);

        $listas = [
            'leads' => route('admin.leads.index'),
            'vídeos' => route('admin.conteudo.videos.index'),
        ];

        foreach ($listas as $tela => $url) {
            $conteudo = $this->get($url)->assertOk()->getContent();

            foreach (['class="paginacao"', 'pagination pagination-sm', 'de <strong>', 'aria-label="Próxima página"'] as $esperado) {
                $this->assertStringContainsString($esperado, $conteudo, "A paginação não chegou na lista de {$tela}.");
            }

            foreach (['Showing', 'px-4 py-2', 'dark:bg-gray-800', 'text-gray-700'] as $rastro) {
                $this->assertStringNotContainsString($rastro, $conteudo, "A lista de {$tela} carregou a paginação '{$rastro}' do framework.");
            }
        }
    }

    public function test_o_painel_do_vendedor_abre_sem_as_areas_restritas(): void
    {
        $vendedor = User::where('email', 'vendedor@golden.com.br')->firstOrFail();

        $this->actingAs($vendedor);

        foreach (['admin/dashboard', 'admin/leads', 'admin/clientes', 'admin/campanhas', 'admin/pedidos'] as $pagina) {
            $this->get($pagina)->assertOk();
        }

        // A caixa de entrada é de operação — quem atende é a equipe inteira, como no chamado.
        Conversa::abrir('site', 'https://goldenrastreamento.com.br/planos');
        $this->get('admin/assistente/conversas')->assertOk();

        foreach (['admin/configuracoes', 'admin/usuarios', 'admin/catalogo/produtos', 'admin/conteudo/paginas', 'admin/auditoria', 'admin/funil', 'admin/assistente', 'admin/assistente/conhecimento', 'admin/crons'] as $pagina) {
            $this->get($pagina)->assertForbidden();
        }
    }

    public function test_auditoria_filtra_por_nome_da_acao_e_rsa_nao_ativa_summernote(): void
    {
        $this->actingAs($this->admin);

        Activity::create([
            'user_id' => $this->admin->id,
            'user_name' => $this->admin->name,
            'action' => 'login_dispositivo_novo',
            'description' => 'Autenticação reconhecida em novo navegador.',
            'ip' => '127.0.0.1',
        ]);

        $this->get(route('admin.activities.index', ['busca' => 'dispositivo']))
            ->assertOk()
            ->assertSee('Login dispositivo novo')
            ->assertDontSee('Sem registros de auditoria.');

        Livewire::test(RsaPreview::class)
            ->assertSee('data-summernote="false"', false);

        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Logo, Favicon e Identidade Visual')
            ->assertSee('href="#medicao"', false);
    }
}
