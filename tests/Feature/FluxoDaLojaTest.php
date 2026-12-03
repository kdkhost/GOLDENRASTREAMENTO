<?php

namespace Tests\Feature;

use App\Mail\PedidoNovoEquipe;
use App\Mail\PedidoRecebido;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Carrinho;
use Database\Seeders\OrdersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Fluxo comercial completo da loja: vitrine → carrinho → checkout com documento e entrega
 * → pedido com numeração e token → linha do tempo → status público.
 */
class FluxoDaLojaTest extends TestCase
{
    use RefreshDatabase;

    private Product $produto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Setting::esquecerMemoria();
        Cache::flush();

        $this->produto = Product::where('slug', 'rastreador-j16-4g')->firstOrFail();
    }

    private function dadosCheckout(array $extra = []): array
    {
        return array_merge([
            'nome' => 'Marcelo da Golden',
            'email' => 'comprador@exemplo.com.br',
            'telefone' => '(35) 99888-7766',
            'tipo_pessoa' => 'fisica',
            'documento' => '12345678901',
            'entrega' => 'entrega',
            'cep' => '37160000',
            'endereco' => 'Av. Brasil, 1200',
            'bairro' => 'Centro',
            'complemento' => 'Galpão 2',
            'cidade' => 'Três Pontas',
            'uf' => 'MG',
            'pagamento' => 'pix',
            'notas' => 'Instalar na matriz',
            'consent' => '1',
        ], $extra);
    }

    private function encherSacola(int $quantidade = 2): void
    {
        $this->post('/loja/carrinho', [
            'produto' => $this->produto->id,
            'quantidade' => $quantidade,
        ])->assertRedirect(route('site.loja.carrinho'));
    }

    /** O pedido mais recente registrado por este teste pelo checkout da loja. */
    private function ultimoPedido(): Order
    {
        return Order::where('email', 'comprador@exemplo.com.br')->latest('id')->firstOrFail();
    }

    private function pedidosDaLoja(): int
    {
        return Order::where('email', 'comprador@exemplo.com.br')->count();
    }

    public function test_vitrine_mostra_o_catalogo_e_os_filtros_de_categoria(): void
    {
        $this->get('/loja')->assertOk()
            ->assertSee('Rastreador veicular J16 4G/2G')
            ->assertSee('Chips M2M');
    }

    public function test_cliente_percorre_a_loja_ate_registrar_o_pedido(): void
    {
        Mail::fake();
        $estoqueAntes = (int) $this->produto->estoque;

        $this->get(route('site.loja.produto', $this->produto->slug))->assertOk()
            ->assertSee('Comprar agora');

        $this->encherSacola();
        $this->get('/loja/carrinho')->assertOk()->assertSee('Rastreador veicular J16 4G/2G');
        $this->get('/loja/checkout')->assertOk()->assertSee('Finalizar pedido');

        $resposta = $this->post('/loja/pedido', $this->dadosCheckout());
        $pedido = $this->ultimoPedido();

        $this->assertNotNull($pedido);
        $resposta->assertRedirect($pedido->registroUrl());

        $this->assertSame('pendente', $pedido->status);
        $this->assertSame(2, (int) $pedido->items()->first()->quantidade);
        $this->assertSame($this->produto->preco() * 2, (int) $pedido->subtotal_cents);
        $this->assertMatchesRegularExpression('/^GR\d{2}-\d{5}$/', $pedido->numero);
        $this->assertSame(32, strlen((string) $pedido->token));
        $this->assertTrue($pedido->consent_given);
        $this->assertSame('12345678901', $pedido->documento);

        // Estoque baixou e ficou registrado no razão.
        $this->assertSame($estoqueAntes - 2, (int) $this->produto->fresh()->estoque);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $this->produto->id, 'order_id' => $pedido->id, 'tipo' => 'saida']);

        // Cliente novo entrou no CRM e a trilha do pedido começou.
        $this->assertDatabaseHas('customers', ['email' => 'comprador@exemplo.com.br', 'documento' => '12345678901']);
        $this->assertDatabaseHas('order_histories', ['order_id' => $pedido->id, 'status' => 'pendente']);

        Mail::assertQueued(PedidoRecebido::class);
        Mail::assertQueued(PedidoNovoEquipe::class, 0);

        // A sacola esvazia e a página pública do pedido responde pelo token.
        $this->get('/loja/carrinho')->assertDontSee('Rastreador veicular J16 4G/2G');
        $this->get($pedido->registroUrl())->assertOk()
            ->assertSee($pedido->numero)
            ->assertSee('Linha do tempo')
            ->assertSee('Pix');
    }

    public function test_o_link_publico_exige_o_token(): void
    {
        $pedido = Order::create(['nome' => 'Quem viu', 'status' => 'pendente', 'total_cents' => 100]);

        $this->get(route('site.loja.pedido', ['numero' => $pedido->numero, 'token' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa']))->assertNotFound();
        $this->get('/loja/pedido/'.$pedido->numero)->assertNotFound();
        $this->get($pedido->registroUrl())->assertOk()->assertSee($pedido->numero);
    }

    public function test_documento_quantidade_e_consentimento_sao_barreiras_reais(): void
    {
        $this->encherSacola();

        $this->from('/loja/checkout')
            ->post('/loja/pedido', $this->dadosCheckout(['documento' => '123']))
            ->assertSessionHasErrors('documento');

        $this->post('/loja/carrinho', ['produto' => $this->produto->id, 'quantidade' => 1]);
        $this->from('/loja/checkout')
            ->post('/loja/pedido', $this->dadosCheckout(['consent' => null]))
            ->assertSessionHasErrors('consent');

        // Honeypot preenchido: nada é gravado, sem erro na tela.
        $this->from('/loja/checkout')
            ->post('/loja/pedido', $this->dadosCheckout(['website' => 'http://spam.test']))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $this->pedidosDaLoja());
    }

    public function test_o_carrinho_limita_a_prateleira_e_o_pedido_confere_o_estoque_real(): void
    {
        $estoque = (int) $this->produto->estoque;

        $this->post('/loja/carrinho', ['produto' => $this->produto->id, 'quantidade' => $estoque + 50])->assertRedirect();
        $this->assertSame($estoque, (int) session(Carrinho::CHAVE)[$this->produto->id]);

        // A prateleira esvaziou por fora do painel (balanço, venda em paralelo): a vitrine
        // ainda anuncia o antigo volume e é o banco, dentro da transação, que barra a venda.
        Product::where('id', $this->produto->id)->update(['estoque' => 0]);

        $this->from('/loja/checkout')->post('/loja/pedido', $this->dadosCheckout())->assertSessionHasErrors('carrinho');

        $this->assertSame(0, $this->pedidosDaLoja());
        $this->assertSame(0, (int) $this->produto->fresh()->estoque);
    }

    public function test_regras_de_frete_do_painel_chegam_no_pedido(): void
    {
        Mail::fake();
        Setting::set('loja_livre', '1');
        $this->encherSacola(1);
        $this->post('/loja/pedido', $this->dadosCheckout());
        $this->assertSame(0, (int) $this->ultimoPedido()->frete_cents);

        // Frete fixo cobrado quando o painel desliga o "frete grátis / combinar entrega".
        Setting::set('loja_livre', '0');
        Setting::set('loja_frete_cents', '1500');
        Setting::set('loja_frete_gratis_acima_cents', '90000');

        $this->encherSacola(1);
        $this->post('/loja/pedido', $this->dadosCheckout())->assertRedirect();
        $this->assertSame(1500, (int) $this->ultimoPedido()->frete_cents);

        // Acima do piso configurado o frete zera.
        $this->encherSacola(4);
        $this->post('/loja/pedido', $this->dadosCheckout());
        $this->assertSame(0, (int) $this->ultimoPedido()->frete_cents);

        // Retirada na loja só entra no fluxo quando o painel liga, e nunca paga frete.
        $this->encherSacola(1);
        $this->get('/loja/checkout')->assertOk()->assertDontSee('Retirada na loja');
        Setting::set('loja_retirada', '1');
        $this->get('/loja/checkout')->assertOk()->assertSee('Retirada na loja');

        $this->post('/loja/pedido', $this->dadosCheckout(['entrega' => 'retira', 'pagamento' => 'retirada']));
        $ultimo = $this->ultimoPedido();
        $this->assertSame('retira', $ultimo->entrega);
        $this->assertSame(0, (int) $ultimo->frete_cents);
    }

    public function test_mudar_status_no_painel_alimenta_a_linha_do_tempo(): void
    {
        $admin = User::where('email', 'admin@golden.com.br')->firstOrFail();
        $pedido = Order::create(['nome' => 'Marcelo', 'status' => 'pendente', 'total_cents' => 29900, 'email' => 'x@y.z']);

        $this->actingAs($admin)
            ->from(route('admin.pedidos.show', $pedido))
            ->post(route('admin.pedidos.status', $pedido), [
                'status' => 'enviado',
                'pagamento' => 'pix',
                'notas' => 'Separado e postado',
                'observacao' => 'Saiu dos Correios hoje.',
            ])
            ->assertRedirect(route('admin.pedidos.show', $pedido));

        $pedido->refresh();
        $this->assertSame('enviado', $pedido->status);
        $this->assertNotNull($pedido->enviado_em);

        $marco = OrderHistory::where('order_id', $pedido->id)->where('status', 'enviado')->first();
        $this->assertNotNull($marco);
        $this->assertSame($admin->id, (int) $marco->user_id);
        $this->assertSame('Saiu dos Correios hoje.', $marco->observacao);

        $etapas = collect($pedido->jornada());
        $this->assertTrue($etapas->firstWhere('status', 'enviado')['atual']);
        $this->assertContains('separando', $etapas->pluck('status')->all());

        $this->get($pedido->registroUrl())->assertOk()->assertSee('Saiu dos Correios hoje.');
    }

    public function test_desligar_a_loja_tira_a_sacola_do_ar(): void
    {
        $this->encherSacola();
        Setting::set('loja_ativa', '0');

        $this->get('/loja')->assertNotFound();
        $this->get('/loja/carrinho')->assertNotFound();
        $this->post('/loja/pedido', $this->dadosCheckout())->assertNotFound();
    }

    public function test_sacola_vazia_devolve_para_a_loja_em_vez_de_quebrar_o_checkout(): void
    {
        $this->get('/loja/checkout')
            ->assertRedirect(route('site.loja.index'))
            ->assertSessionHas('error');

        $this->post('/loja/pedido', $this->dadosCheckout())->assertRedirect(route('site.loja.index'));
        $this->assertSame(0, $this->pedidosDaLoja());
    }

    public function test_cliente_existente_reaproveita_o_cadastro_do_crm(): void
    {
        Mail::fake();
        $cliente = Customer::create(['nome' => 'Frota Antiga', 'documento' => '12345678901', 'email' => 'velho@exemplo.com']);

        $this->encherSacola();
        $this->post('/loja/pedido', $this->dadosCheckout());

        $this->assertSame($cliente->id, (int) $this->ultimoPedido()->customer_id);
        $this->assertSame(1, Customer::where('documento', '12345678901')->count());
    }

    public function test_todo_status_do_pedido_sobrevive_ida_e_volta_no_banco(): void
    {
        // 'aguardando_pagamento' tem 20 caracteres e o MySQL truncava em 16: o
        // pedido morria no meio do fluxo. O SQLite aceita qualquer tamanho, então
        // é no banco real (MySQL em produção) que este teste vira barreira.
        $this->seed(OrdersSeeder::class);
        $this->seed(OrdersSeeder::class);
        $pedido = Order::firstOrFail();

        foreach (array_keys(Order::STATUS) as $status) {
            $pedido->update(['status' => $status]);
            OrderHistory::create(['order_id' => $pedido->id, 'status' => $status]);

            $this->assertSame($status, $pedido->refresh()->status);
            $this->assertSame($status, OrderHistory::latest('id')->firstOrFail()->status);
            $this->assertNotSame('', $pedido->statusLabel());
        }
    }

    public function test_adicionar_no_carrinho_via_ajax_retorna_json_sem_redirect_e_frete_retorna_localidade(): void
    {
        $produto = Product::where('ativo', true)->firstOrFail();

        $this->postJson(route('site.loja.carrinho.adicionar'), [
            'produto' => $produto->id,
            'quantidade' => 2,
            'ir' => 'carrinho',
        ])
            ->assertOk()
            ->assertJson([
                'sucesso' => true,
                'carrinho_itens' => 2,
            ]);

        Http::fake([
            'https://viacep.com.br/ws/01001000/json/' => Http::response([
                'cep' => '01001-000',
                'logradouro' => 'Praça da Sé',
                'bairro' => 'Sé',
                'localidade' => 'São Paulo',
                'uf' => 'SP',
            ]),
        ]);

        $this->postJson(route('site.loja.frete.calcular'), [
            'cep' => '01001-000',
            'produto_id' => $produto->id,
            'quantidade' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('sucesso', true)
            ->assertJsonPath('endereco_cep.resumo', 'Praça da Sé, Sé — São Paulo/SP');
    }

    public function test_carrinho_nao_exibe_frete_gratis_sem_cep_e_atualiza_quantidade_via_ajax(): void
    {
        $produto = Product::where('ativo', true)->firstOrFail();

        $this->postJson(route('site.loja.carrinho.adicionar'), [
            'produto' => $produto->id,
            'quantidade' => 3,
        ])->assertOk();

        $this->get(route('site.loja.carrinho'))
            ->assertOk()
            ->assertSee('Calcule pelo CEP')
            ->assertDontSee('id="cartFreteDisplay">Grátis');

        $this->postJson(route('site.loja.carrinho.atualizar'), [
            'quantidades' => [$produto->id => 1],
        ])
            ->assertOk()
            ->assertJsonPath('sucesso', true)
            ->assertJsonPath('total_unidades', 1)
            ->assertJsonPath('frete_formatado', 'Calcule pelo CEP');

        $this->postJson(route('site.loja.carrinho.atualizar'), [
            'quantidades' => [$produto->id => 0],
        ])
            ->assertOk()
            ->assertJsonPath('sucesso', true)
            ->assertJsonPath('vazio', true)
            ->assertJsonPath('total_unidades', 0);
    }

    public function test_melhor_envio_retorna_opcoes_e_faz_fallback_se_api_falhar(): void
    {
        Setting::set('melhor_envio_ativo', '1');
        Setting::set('melhor_envio_sandbox', '0');
        Setting::set('melhor_envio_token', 'token-melhor-envio');
        Setting::set('melhor_envio_cep_origem', '35500-000');
        Setting::set('melhor_envio_prazo_adicional', '1');

        $produto = Product::where('ativo', true)->firstOrFail();

        Http::fake([
            'https://viacep.com.br/ws/01001000/json/' => Http::response([
                'cep' => '01001-000',
                'logradouro' => 'Praça da Sé',
                'bairro' => 'Sé',
                'localidade' => 'São Paulo',
                'uf' => 'SP',
            ]),
            'https://melhorenvio.com.br/api/v2/me/shipment/calculate' => Http::response([
                [
                    'id' => 3,
                    'name' => '.Package',
                    'price' => '17.50',
                    'delivery_time' => 3,
                    'company' => ['name' => 'Jadlog'],
                ],
                [
                    'id' => 99,
                    'name' => 'Indisponível',
                    'error' => 'Trecho não atendido',
                    'company' => ['name' => 'Outra'],
                ],
            ]),
        ]);

        $this->postJson(route('site.loja.frete.calcular'), [
            'cep' => '01001-000',
            'produto_id' => $produto->id,
            'quantidade' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('sucesso', true)
            ->assertJsonFragment([
                'id' => 'melhor_envio_3',
                'nome' => 'Jadlog - .Package',
                'valor_cents' => 1750,
                'prazo_dias' => 4,
                'tipo' => 'melhor_envio',
            ])
            ->assertJsonMissing(['id' => 'melhor_envio_99']);

        // Agora simula falha na API do Melhor Envio com outro CEP e garante fallback para Correios
        Http::fake([
            'https://viacep.com.br/ws/30130010/json/' => Http::response([
                'cep' => '30130-010',
                'logradouro' => 'Praça Sete',
                'bairro' => 'Centro',
                'localidade' => 'Belo Horizonte',
                'uf' => 'MG',
            ]),
            'https://melhorenvio.com.br/api/v2/me/shipment/calculate' => Http::response(['message' => 'Server Error'], 500),
        ]);

        $this->postJson(route('site.loja.frete.calcular'), [
            'cep' => '30130-010',
            'produto_id' => $produto->id,
            'quantidade' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('sucesso', true)
            ->assertJsonFragment(['id' => 'correios_sedex']);
    }

    public function test_fluxo_adicionar_multiplos_produtos_mantem_consistencia_e_quantidades(): void
    {
        $produtos = Product::where('ativo', true)->take(2)->get();
        $this->assertCount(2, $produtos);
        $p1 = $produtos[0];
        $p2 = $produtos[1];

        // 1. Visitante entra no produto 1 e adiciona 2 unidades via AJAX
        $res1 = $this->postJson(route('site.loja.carrinho.adicionar'), [
            'produto' => $p1->id,
            'quantidade' => 2,
            'modo' => 'somar',
            'ir' => 'carrinho',
        ]);

        $res1->assertOk()
            ->assertJson([
                'sucesso' => true,
                'carrinho_itens' => 2,
                'itens_count' => 1,
                'produto_id' => $p1->id,
                'produto_quantidade_carrinho' => 2,
            ]);

        // 2. Visita a página do produto 1: deve informar que já tem 2 no carrinho
        $resShowP1 = $this->get(route('site.loja.produto', $p1->slug));
        $resShowP1->assertOk();
        $this->assertEquals(2, $resShowP1->viewData('quantidadeNoCarrinho'));
        $resShowP1->assertSee('Item já adicionado na sua sacola:');
        $resShowP1->assertSee('value="2"', false);

        // 3. Navega para o produto 2 e adiciona 3 unidades
        $res2 = $this->postJson(route('site.loja.carrinho.adicionar'), [
            'produto' => $p2->id,
            'quantidade' => 3,
            'modo' => 'somar',
            'ir' => 'carrinho',
        ]);

        $res2->assertOk()
            ->assertJson([
                'sucesso' => true,
                'carrinho_itens' => 5, // 2 do p1 + 3 do p2
                'itens_count' => 2,
                'produto_id' => $p2->id,
                'produto_quantidade_carrinho' => 3,
            ]);

        // 4. Volta na página do produto 1: a quantidade no carrinho continua 2
        $resShowP1Novamente = $this->get(route('site.loja.produto', $p1->slug));
        $resShowP1Novamente->assertOk();
        $this->assertEquals(2, $resShowP1Novamente->viewData('quantidadeNoCarrinho'));

        // 5. Atualiza a quantidade do produto 1 usando modo 'definir' para 4 unidades
        $resUpdateP1 = $this->postJson(route('site.loja.carrinho.adicionar'), [
            'produto' => $p1->id,
            'quantidade' => 4,
            'modo' => 'definir',
            'ir' => 'carrinho',
        ]);

        $resUpdateP1->assertOk()
            ->assertJson([
                'sucesso' => true,
                'carrinho_itens' => 7, // 4 do p1 + 3 do p2
                'itens_count' => 2,
                'produto_id' => $p1->id,
                'produto_quantidade_carrinho' => 4,
            ]);

        // Verifica que o produto 2 não foi alterado indevidamente
        $carrinho = session(Carrinho::CHAVE);
        $this->assertEquals(4, $carrinho[$p1->id]);
        $this->assertEquals(3, $carrinho[$p2->id]);

        // 6. Visita a página do carrinho
        $resCart = $this->get(route('site.loja.carrinho'));
        $resCart->assertOk();
        $this->assertStringContainsString('no-store', (string) $resCart->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', (string) $resCart->headers->get('Cache-Control'));
        $resCart->assertSee('2 produtos na sua sacola (7 unidades no total).');
        $resCart->assertSee('Subtotal (7 unidades)');

        // 7. Envia atualização de carrinho indo para checkout (ir=checkout)
        $resFinalizar = $this->post(route('site.loja.carrinho.atualizar'), [
            'quantidades' => [
                $p1->id => 4,
                $p2->id => 3,
            ],
            'ir' => 'checkout',
        ]);
        $resFinalizar->assertRedirect(route('site.loja.checkout'));
    }

    public function test_carrinho_e_checkout_somam_aparelho_e_primeira_mensalidade_no_total_a_pagar_hoje(): void
    {
        Mail::fake();
        Setting::set('loja_livre', '1'); // Sem frete para focar no cálculo

        // Cria produto com aparelho de R$ 59,90 e mensalidade de R$ 59,90
        $produtoRastreador = Product::create([
            'nome' => 'Rastreador Teste Com Recorrência',
            'slug' => 'rastreador-teste-recorrencia',
            'preco_cents' => 5990,
            'mensalidade_cents' => 5990,
            'ativo' => true,
            'controle_estoque' => false,
            'estoque' => 10,
        ]);
        Cache::flush();

        // 1. Adiciona 1 unidade ao carrinho
        $this->post(route('site.loja.carrinho.adicionar'), [
            'produto' => $produtoRastreador->id,
            'quantidade' => 1,
            'modo' => 'definir',
        ])->assertRedirect(route('site.loja.carrinho'));

        // 2. Visita a tela do carrinho: deve somar aparelho (59,90) + 1ª mensalidade (59,90) = Total R$ 119,80
        $resCart = $this->get(route('site.loja.carrinho'));
        $resCart->assertOk()
            ->assertSee('R$ 59,90') // Subtotal aparelho
            ->assertSee('1ª Mensalidade')
            ->assertSee('R$ 119,80') // Total a pagar hoje
            ->assertSee('Recorrência: R$ 59,90/mês')
            ->assertSee('a partir do 2º mês');

        // 3. Verifica resposta AJAX do resumo do carrinho
        $resAjax = $this->postJson(route('site.loja.carrinho.atualizar'), [
            'quantidades' => [$produtoRastreador->id => 1],
        ]);
        $resAjax->assertOk()
            ->assertJson([
                'sucesso' => true,
                'subtotal_cents' => 5990,
                'mensalidade_total_cents' => 5990,
                'total_sem_frete_cents' => 11980,
                'total_formatado' => 'R$ 119,80',
            ]);

        // 4. Visita a tela do checkout
        $resCheckout = $this->get(route('site.loja.checkout'));
        $resCheckout->assertOk()
            ->assertSee('1ª Mensalidade antecipada')
            ->assertSee('R$ 119,80');

        // 5. Finaliza o pedido
        $this->post('/loja/pedido', $this->dadosCheckout())->assertRedirect();

        $pedido = $this->ultimoPedido();
        $this->assertSame(5990, (int) $pedido->subtotal_cents);
        $this->assertSame(5990, (int) $pedido->mensalidade_total_cents);
        $this->assertSame(11980, (int) $pedido->total_cents);

        $item = $pedido->items()->where('product_id', $produtoRastreador->id)->first();
        $this->assertNotNull($item);
        $this->assertSame(5990, (int) $item->preco_unit_cents);
        $this->assertSame(5990, (int) $item->mensalidade_cents);
        $this->assertSame(5990, (int) $item->subtotal_cents);

        // 6. Teste com aparelho grátis (comodato) e apenas mensalidade
        $produtoComodato = Product::create([
            'nome' => 'Rastreador Adesão Grátis',
            'slug' => 'rastreador-adesao-gratis',
            'preco_cents' => 0,
            'mensalidade_cents' => 5990,
            'ativo' => true,
            'controle_estoque' => false,
            'estoque' => 10,
        ]);
        Cache::flush();

        $this->post(route('site.loja.carrinho.adicionar'), [
            'produto' => $produtoComodato->id,
            'quantidade' => 1,
            'modo' => 'definir',
        ])->assertRedirect(route('site.loja.carrinho'));

        // No carrinho, total a pagar hoje deve ser R$ 59,90 (da 1ª mensalidade), e NUNCA R$ 0,00!
        $resAjaxComodato = $this->postJson(route('site.loja.carrinho.atualizar'), [
            'quantidades' => [$produtoComodato->id => 1],
        ]);
        $resAjaxComodato->assertOk()
            ->assertJson([
                'sucesso' => true,
                'subtotal_cents' => 0,
                'mensalidade_total_cents' => 5990,
                'total_sem_frete_cents' => 5990,
                'total_formatado' => 'R$ 59,90',
            ]);
    }

    public function test_consulta_de_cep_retorna_endereco_para_preenchimento_automatico(): void
    {
        Http::fake([
            'https://viacep.com.br/ws/37160000/json/' => Http::response([
                'cep' => '37160-000',
                'logradouro' => '',
                'bairro' => '',
                'localidade' => 'Três Pontas',
                'uf' => 'MG',
            ], 200),
            'https://viacep.com.br/ws/01310100/json/' => Http::response([
                'cep' => '01310-100',
                'logradouro' => 'Avenida Paulista',
                'bairro' => 'Bela Vista',
                'localidade' => 'São Paulo',
                'uf' => 'SP',
            ], 200),
        ]);

        $res1 = $this->getJson('/loja/cep/01310100');
        $res1->assertOk()
            ->assertJson([
                'sucesso' => true,
                'cep' => '01310-100',
                'endereco' => [
                    'logradouro' => 'Avenida Paulista',
                    'bairro' => 'Bela Vista',
                    'cidade' => 'São Paulo',
                    'uf' => 'SP',
                ],
            ]);

        $res2 = $this->getJson('/loja/cep/37160-000');
        $res2->assertOk()
            ->assertJson([
                'sucesso' => true,
                'cep' => '37160-000',
                'endereco' => [
                    'cidade' => 'Três Pontas',
                    'uf' => 'MG',
                ],
            ]);
    }

    public function test_cliente_escolhe_operadora_do_chip_e_grava_no_item_do_pedido(): void
    {
        Mail::fake();

        $this->produto->update([
            'permite_escolha_chip' => true,
            'operadoras_chip' => ['algar', 'vivo', 'claro'],
            'chip_padrao' => 'algar',
            'mensalidade_cents' => 5990,
            'cobrar_primeira_mensalidade' => true,
        ]);
        Cache::flush();

        // Adiciona ao carrinho escolhendo Vivo M2M
        $this->post('/loja/carrinho', [
            'produto' => $this->produto->id,
            'quantidade' => 1,
            'operadora' => 'vivo',
        ])->assertRedirect(route('site.loja.carrinho'));

        // Verifica se a tela do carrinho exibe Vivo M2M
        $this->get('/loja/carrinho')->assertOk()
            ->assertSee('Vivo M2M');

        // Altera para Claro M2M via rota AJAX
        $res = $this->postJson('/loja/carrinho/operadora', [
            'produto' => $this->produto->id,
            'operadora' => 'claro',
        ]);
        $res->assertOk()
            ->assertJson([
                'sucesso' => true,
                'linhas' => [
                    [
                        'id' => $this->produto->id,
                        'operadora_codigo' => 'claro',
                    ],
                ],
            ]);

        // Registra o pedido
        $this->post('/loja/pedido', $this->dadosCheckout());
        $pedido = $this->ultimoPedido();
        $item = $pedido->items()->first();

        $this->assertSame('claro', $item->chip_operadora);
        $this->assertTrue((bool) $item->cobrar_mensalidade_hoje);
    }

    public function test_produto_com_mensalidade_pos_paga_nao_cobra_primeira_mensalidade_hoje(): void
    {
        Mail::fake();

        $this->produto->update([
            'preco_cents' => 19900,
            'mensalidade_cents' => 5990,
            'cobrar_primeira_mensalidade' => false, // Pós-paga (faturar após 30 dias)
        ]);
        Cache::flush();

        $this->post('/loja/carrinho', [
            'produto' => $this->produto->id,
            'quantidade' => 1,
        ])->assertRedirect(route('site.loja.carrinho'));

        // Carrinho não deve somar a mensalidade no total a pagar hoje
        $res = $this->get('/loja/carrinho');
        $res->assertOk();
        $res->assertSee('Faturada após 30 dias');

        // Realiza o checkout e confere os totais
        $this->post('/loja/pedido', $this->dadosCheckout());
        $pedido = $this->ultimoPedido();
        $item = $pedido->items()->first();

        $this->assertFalse((bool) $item->cobrar_mensalidade_hoje);
        // O total do pedido deve ser apenas o aparelho (199,00) + frete, sem somar os 59,90 hoje
        $this->assertSame(19900 + $pedido->frete_cents, (int) $pedido->total_cents);
    }

    public function test_cada_chip_possui_seu_proprio_valor_e_aparece_incluso_no_beneficio(): void
    {
        Mail::fake();

        $this->produto->update([
            'preco_cents' => 10000,
            'mensalidade_cents' => 5990, // Padrão 59,90
            'permite_escolha_chip' => true,
            'operadoras_chip' => ['algar', 'vivo'],
            'precos_chip' => [
                'algar' => 5990, // Algar custa 59,90/mês
                'vivo' => 4990,  // Vivo individual custa 49,90/mês
            ],
            'chip_padrao' => 'algar',
            'cobrar_primeira_mensalidade' => true,
        ]);
        Cache::flush();

        // Adiciona ao carrinho escolhendo Vivo (49,90)
        $this->post('/loja/carrinho', [
            'produto' => $this->produto->id,
            'quantidade' => 1,
            'operadora' => 'vivo',
        ])->assertRedirect(route('site.loja.carrinho'));

        $res = $this->get('/loja/carrinho');
        $res->assertOk();
        // O benefício do chip deve estar explícito
        $res->assertSee('Benefício: Chip incluso');
        // A mensalidade cobrada para a Vivo deve ser 49,90
        $res->assertSee('49,90');

        // Finaliza o pedido
        $this->post('/loja/pedido', $this->dadosCheckout());
        $pedido = $this->ultimoPedido();
        $item = $pedido->items()->first();

        // Verifica se gravou o valor de 49,90 no item para o chip Vivo
        $this->assertSame('vivo', $item->chip_operadora);
        $this->assertSame(4990, (int) $item->mensalidade_cents);
        // Total a pagar hoje: 100,00 (aparelho) + 49,90 (1ª mensalidade da Vivo) + frete
        $this->assertSame(10000 + 4990 + $pedido->frete_cents, (int) $pedido->total_cents);
    }

    public function test_marcar_preco_sob_consulta_preserva_todos_os_valores_do_produto(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'ativo',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.catalogo.produtos.update', $this->produto), [
                'nome' => $this->produto->nome,
                'preco' => '299,00',
                'preco_promocional' => '249,00',
                'mensalidade' => '59,90',
                'sob_consulta' => '1',
                'precos_chip' => [
                    'algar' => '69,90',
                    'vivo' => '49,90',
                ],
                'estoque' => 10,
                'ativo' => '1',
            ])
            ->assertRedirect(route('admin.catalogo.produtos.index'));

        $this->produto->refresh();

        $this->assertTrue((bool) $this->produto->sob_consulta);
        $this->assertSame(29900, (int) $this->produto->preco_cents);
        $this->assertSame(24900, (int) $this->produto->preco_promocional_cents);
        $this->assertSame(5990, (int) $this->produto->mensalidade_cents);
        $this->assertSame(['algar' => 6990, 'vivo' => 4990], $this->produto->precos_chip);

        Cache::flush();

        // Na vitrine pública deve aparecer Sob consulta, ocultar tudo (preços, chips, frete) e obrigar contato
        $this->get(route('site.loja.produto', $this->produto->slug))
            ->assertOk()
            ->assertSee('Sob consulta')
            ->assertSee('Entrar em contato pelo WhatsApp')
            ->assertSee('Falar com a empresa')
            ->assertDontSee('R$ 299,00')
            ->assertDontSee('R$ 249,00')
            ->assertDontSee('R$ 59,90')
            ->assertDontSee('R$ 69,90')
            ->assertDontSee('R$ 49,90')
            ->assertDontSee('<div class="pdp-chip-selector">', false)
            ->assertDontSee('Simular Frete e Prazo de Entrega')
            ->assertDontSee('value="checkout"', false);

        $this->postJson(route('site.loja.carrinho.adicionar'), [
            'produto' => $this->produto->id,
            'quantidade' => 1,
        ])->assertStatus(422)
            ->assertJson(['sucesso' => false]);

        // Mesmo se o item já estivesse na sessão do carrinho, ao marcar sob consulta ele é removido automaticamente
        session([Carrinho::CHAVE => [$this->produto->id => 1]]);
        $this->assertSame([], Carrinho::daSessao()->linhas());
    }

    public function test_pagina_do_produto_exibe_recursos_e_beneficios_abaixo_da_foto_e_da_galeria_extra(): void
    {
        $this->produto->update([
            'recursos' => ['chip_incluso', 'app', 'bloqueio'],
            'imagem' => 'img/home/rastreador-j16.jpg',
            'galeria' => ['img/home/rastreador-j6.jpg'],
        ]);
        Cache::flush();

        $res = $this->get(route('site.loja.produto', $this->produto->slug));
        $res->assertOk()
            ->assertSee('Recursos e Benefícios Inclusos')
            ->assertSee('Aplicativo Celular (Android e iOS)')
            ->assertSee('Bloqueio e Desbloqueio Remoto');

        $html = $res->getContent();
        $posGaleria = strpos($html, 'prod-thumbs-strip');
        $posRecursos = strpos($html, 'pdpRecursosBeneficios');

        $this->assertNotFalse($posGaleria);
        $this->assertNotFalse($posRecursos);
        $this->assertGreaterThan($posGaleria, $posRecursos);
    }

    public function test_admin_pode_desmarcar_e_marcar_cobranca_da_primeira_mensalidade_do_chip_por_produto(): void
    {
        Mail::fake();
        Setting::set('loja_livre', '1');

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'ativo',
        ]);

        // 1. Admin DESMARCA cobrar_primeira_mensalidade (checkbox não enviado no POST) e define valor do item + chips
        $this->actingAs($admin)
            ->post(route('admin.catalogo.produtos.update', $this->produto), [
                'nome' => $this->produto->nome,
                'preco' => '200,00',
                'mensalidade' => '59,90',
                'permite_escolha_chip' => '1',
                'operadoras_chip' => ['algar', 'vivo'],
                'precos_chip' => [
                    'algar' => '69,90',
                    'vivo' => '49,90',
                ],
                'chip_padrao' => 'algar',
                'estoque' => 10,
                'ativo' => '1',
            ])
            ->assertRedirect(route('admin.catalogo.produtos.index'));

        $this->produto->refresh();
        $this->assertFalse((bool) $this->produto->cobrar_primeira_mensalidade);
        Cache::flush();

        // Cliente escolhe Vivo (49,90) — como está desmarcado, hoje paga apenas o item (200,00)
        $this->post('/loja/carrinho', [
            'produto' => $this->produto->id,
            'quantidade' => 1,
            'operadora' => 'vivo',
        ])->assertRedirect(route('site.loja.carrinho'));

        $this->postJson(route('site.loja.carrinho.atualizar'), [
            'quantidades' => [$this->produto->id => 1],
        ])->assertOk()
            ->assertJson([
                'subtotal_cents' => 20000,
                'mensalidade_total_cents' => 4990,
                'mensalidade_cobrada_hoje_cents' => 0,
                'total_sem_frete_cents' => 20000,
            ]);

        // 2. Agora o admin MARCA cobrar_primeira_mensalidade = 1
        $this->actingAs($admin)
            ->post(route('admin.catalogo.produtos.update', $this->produto), [
                'nome' => $this->produto->nome,
                'preco' => '200,00',
                'mensalidade' => '59,90',
                'cobrar_primeira_mensalidade' => '1',
                'permite_escolha_chip' => '1',
                'operadoras_chip' => ['algar', 'vivo'],
                'precos_chip' => [
                    'algar' => '69,90',
                    'vivo' => '49,90',
                ],
                'chip_padrao' => 'algar',
                'estoque' => 10,
                'ativo' => '1',
            ])
            ->assertRedirect(route('admin.catalogo.produtos.index'));

        $this->produto->refresh();
        $this->assertTrue((bool) $this->produto->cobrar_primeira_mensalidade);
        Cache::flush();

        // Com o chip Vivo (49,90) escolhido, hoje soma 200,00 + 49,90 = 249,90!
        $this->postJson(route('site.loja.carrinho.atualizar'), [
            'quantidades' => [$this->produto->id => 1],
        ])->assertOk()
            ->assertJson([
                'subtotal_cents' => 20000,
                'mensalidade_total_cents' => 4990,
                'mensalidade_cobrada_hoje_cents' => 4990,
                'total_sem_frete_cents' => 24990,
            ]);
    }

    public function test_pacote_adicional_de_alertas_configuravel_no_admin_soma_recorrencia_no_carrinho_e_grava_no_pedido(): void
    {
        Mail::fake();
        Setting::set('loja_livre', '1');

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'ativo',
        ]);

        // 1. Admin configura pacotes adicionais de alertas no produto
        $this->actingAs($admin)
            ->post(route('admin.catalogo.produtos.update', $this->produto), [
                'nome' => $this->produto->nome,
                'preco' => '250,00',
                'mensalidade' => '35,90',
                'cobrar_primeira_mensalidade' => '1',
                'permite_escolha_chip' => '1',
                'operadoras_chip' => ['algar', 'vivo'],
                'chip_padrao' => 'algar',
                'pacotes_alertas' => [
                    [
                        'nome' => 'Alertas WhatsApp + SMS',
                        'valor' => '14,90',
                        'servicos' => "Alertas de ignição no WhatsApp\nAlertas de reboque via SMS",
                        'ativo' => '1',
                    ],
                    [
                        'nome' => 'Central 24h Dedicada',
                        'valor' => '29,90',
                        'servicos' => 'Atendimento 24h por telefone, Apoio em sinistros',
                        'ativo' => '1',
                    ],
                ],
                'estoque' => 10,
                'ativo' => '1',
            ])
            ->assertRedirect(route('admin.catalogo.produtos.index'));

        $this->produto->refresh();
        $pacotes = $this->produto->pacotesAlertasAtivos();
        $this->assertCount(2, $pacotes);
        $this->assertSame(1490, $pacotes[0]['valor_cents']);
        $this->assertSame(['Alertas de ignição no WhatsApp', 'Alertas de reboque via SMS'], $pacotes[0]['servicos']);
        Cache::flush();

        // 2. Cliente adiciona o produto ao carrinho
        $this->post('/loja/carrinho', [
            'produto' => $this->produto->id,
            'quantidade' => 1,
            'operadora' => 'algar',
        ])->assertRedirect(route('site.loja.carrinho'));

        // Carrinho exibe o pacote opcional configurado
        $this->get(route('site.loja.carrinho'))
            ->assertOk()
            ->assertSee('Pacote adicional de alertas')
            ->assertSee('Alertas WhatsApp + SMS')
            ->assertSee('Alertas de ignição no WhatsApp');

        // 3. Cliente marca o pacote Alertas WhatsApp + SMS via AJAX
        $resAddon = $this->postJson(route('site.loja.carrinho.pacotes_alertas'), [
            'produto' => $this->produto->id,
            'pacotes' => [$pacotes[0]['id']],
        ]);

        // Mensalidade: 35,90 (chip) + 14,90 (pacote alertas) = 50,80 (5080 cents)
        // Total hoje: 250,00 (item) + 50,80 (1ª mensalidade) = 300,80 (30080 cents)
        $resAddon->assertOk()
            ->assertJson([
                'sucesso' => true,
                'subtotal_cents' => 25000,
                'mensalidade_total_cents' => 5080,
                'mensalidade_cobrada_hoje_cents' => 5080,
                'total_sem_frete_cents' => 30080,
            ]);

        // 4. Checkout exibe o pacote adicional e registra no pedido
        $this->get(route('site.loja.checkout'))
            ->assertOk()
            ->assertSee('Alertas WhatsApp + SMS');

        $this->post('/loja/pedido', $this->dadosCheckout())->assertRedirect();

        $pedido = $this->ultimoPedido();
        $item = $pedido->items()->first();

        $this->assertSame(5080, (int) $pedido->mensalidade_total_cents);
        $this->assertSame(30080, (int) $pedido->total_cents);
        $this->assertSame(1490, (int) $item->pacotes_alertas_cents);
        $this->assertCount(1, (array) $item->pacotes_alertas);
        $this->assertSame('Alertas WhatsApp + SMS', $item->pacotes_alertas[0]['nome']);
    }

    public function test_admin_cadastra_edita_deleta_e_configura_valores_de_recursos_individualmente_por_produto(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'ativo',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.catalogo.produtos.update', $this->produto), [
                'nome' => $this->produto->nome,
                'preco' => '299,00',
                'mensalidade' => '49,90',
                'recursos_estruturado' => '1',
                'recursos_itens' => [
                    [
                        'titulo' => 'Instalação VIP em domicílio',
                        'detalhe' => 'Técnico credenciado na sua região',
                        'tipo_valor' => 'unico',
                        'valor' => '120,00',
                        'ativo' => '1',
                    ],
                    [
                        'titulo' => 'Aplicativo Golden 24h',
                        'detalhe' => 'Android e iOS',
                        'tipo_valor' => 'incluso',
                        'valor' => '',
                        'ativo' => '1',
                    ],
                    [
                        'titulo' => 'Recurso Inativo Oculto',
                        'detalhe' => 'Não deve aparecer na loja',
                        'tipo_valor' => 'mensal',
                        'valor' => '19,90',
                    ],
                ],
                'estoque' => 10,
                'ativo' => '1',
            ])
            ->assertRedirect(route('admin.catalogo.produtos.index'));

        $this->produto->refresh();
        $todos = $this->produto->recursosEstruturados(false);
        $ativos = $this->produto->recursosEstruturados(true);

        $this->assertCount(3, $todos);
        $this->assertCount(2, $ativos);
        $this->assertSame(12000, $ativos[0]['valor_cents']);
        $this->assertSame('unico', $ativos[0]['tipo_valor']);
        $this->assertSame('incluso', $ativos[1]['tipo_valor']);

        Cache::flush();

        $this->get(route('site.loja.produto', $this->produto->slug))
            ->assertOk()
            ->assertSee('Instalação VIP em domicílio')
            ->assertSee('Técnico credenciado na sua região')
            ->assertSee('R$ 120,00')
            ->assertSee('Aplicativo Golden 24h')
            ->assertSee('Incluso')
            ->assertDontSee('Recurso Inativo Oculto');
    }

    public function test_desativar_escolha_do_chip_oculta_seletor_na_loja_carrinho_checkout_e_impede_selecao(): void
    {
        Mail::fake();
        Setting::set('loja_livre', '1');

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'ativo',
        ]);

        // Primeiro garante o cache aquecido e o produto com escolha de chip ativa e preços por operadora
        $this->produto->update([
            'permite_escolha_chip' => true,
            'operadoras_chip' => ['algar', 'vivo'],
            'precos_chip' => ['algar' => 7990, 'vivo' => 4990],
            'chip_padrao' => 'algar',
            'mensalidade_cents' => 5990,
            'cobrar_primeira_mensalidade' => true,
        ]);
        Product::catalogoParaSite();

        // Admin desativa a escolha do chip (enviando valor '0' do hidden input, sem marcar o checkbox)
        $this->actingAs($admin)
            ->post(route('admin.catalogo.produtos.update', $this->produto), [
                'nome' => $this->produto->nome,
                'category_id' => $this->produto->category_id,
                'preco' => '299,00',
                'mensalidade' => '59,90',
                'cobrar_primeira_mensalidade' => '1',
                'permite_escolha_chip' => '0',
                'operadoras_chip' => ['algar', 'vivo'],
                'precos_chip' => ['algar' => '79,90', 'vivo' => '49,90'],
                'chip_padrao' => 'algar',
                'estoque' => 10,
                'ativo' => '1',
            ])
            ->assertRedirect(route('admin.catalogo.produtos.index'));

        $this->produto->refresh();
        $this->assertFalse((bool) $this->produto->permite_escolha_chip);
        $this->assertFalse($this->produto->permiteEscolhaChip());

        // Ao abrir a edição novamente, o switch deve continuar desmarcado
        $editHtml = $this->actingAs($admin)
            ->get(route('admin.catalogo.produtos.edit', $this->produto))
            ->assertOk()
            ->getContent();
        $this->assertMatchesRegularExpression('/id="f-permite-escolha-chip"[^>]*>/', $editHtml);
        $this->assertDoesNotMatchRegularExpression('/id="f-permite-escolha-chip"[^>]*checked/', $editHtml);

        // Página do produto (sem flush manual — valida invalidação de cache): oculta seletor e usa mensalidade padrão (59,90)
        $this->get(route('site.loja.produto', $this->produto->slug))
            ->assertOk()
            ->assertDontSee('Escolha a operadora do chip')
            ->assertDontSee('<div class="pdp-chip-selector">', false)
            ->assertDontSee('<input type="radio" name="operadora"', false)
            ->assertDontSee('<input type="hidden" name="operadora"', false)
            ->assertSee('Mensalidade do plano')
            ->assertSee('59,90');

        // Mesmo que um payload tente enviar 'operadora' ao adicionar no carrinho, deve ignorar e usar a mensalidade padrão
        $this->post('/loja/carrinho', [
            'produto' => $this->produto->id,
            'quantidade' => 1,
            'operadora' => 'vivo',
        ])->assertRedirect(route('site.loja.carrinho'));

        $this->get('/loja/carrinho')
            ->assertOk()
            ->assertDontSee('<select id="cartOp_'.$this->produto->id.'"', false)
            ->assertDontSee('Benefício: Chip incluso')
            ->assertSee('59,90');

        // Endpoint de troca de operadora no carrinho recusa alteração quando desativada
        $this->postJson('/loja/carrinho/operadora', [
            'produto' => $this->produto->id,
            'operadora' => 'vivo',
        ])->assertStatus(422)
            ->assertJson(['sucesso' => false]);

        // Checkout e pedido gravam sem operadora escolhida e com a mensalidade padrão do produto
        $this->get(route('site.loja.checkout'))
            ->assertOk()
            ->assertDontSee('Benefício: Chip incluso');

        $this->post('/loja/pedido', $this->dadosCheckout())->assertRedirect();

        $pedido = $this->ultimoPedido();
        $item = $pedido->items()->first();

        $this->assertNull($item->chip_operadora);
        $this->assertSame(5990, (int) $item->mensalidade_cents);

        // Reativar no admin volta a exibir imediatamente a escolha de chip na loja
        $this->actingAs($admin)
            ->post(route('admin.catalogo.produtos.update', $this->produto), [
                'nome' => $this->produto->nome,
                'category_id' => $this->produto->category_id,
                'preco' => '299,00',
                'mensalidade' => '59,90',
                'cobrar_primeira_mensalidade' => '1',
                'permite_escolha_chip' => '1',
                'operadoras_chip' => ['algar', 'vivo'],
                'precos_chip' => ['algar' => '79,90', 'vivo' => '49,90'],
                'chip_padrao' => 'algar',
                'estoque' => 10,
                'ativo' => '1',
            ])
            ->assertRedirect(route('admin.catalogo.produtos.index'));

        $this->get(route('site.loja.produto', $this->produto->slug))
            ->assertOk()
            ->assertSee('Escolha a operadora do chip');
    }

    public function test_cards_da_loja_usam_imagem_estatica_e_galeria_troca_apenas_no_produto_individual(): void
    {
        $this->produto->update([
            'imagem' => 'img/home/rastreador-j16.jpg',
            'galeria' => ['img/home/chip-m2m.jpg', 'img/logo-golden.png'],
        ]);

        // Na vitrine (/loja), cada card mostra apenas a imagem principal estática (sem pontos ou rotação no hover)
        $vitrine = $this->get(route('site.loja.index'))
            ->assertOk()
            ->assertSee('class="prod-cover-img"', false)
            ->assertSee('img/home/rastreador-j16.jpg', false)
            ->assertDontSee('img/home/chip-m2m.jpg', false)
            ->assertDontSee('prod-dots', false)
            ->assertDontSee('prod-slide-img', false)
            ->assertDontSee('prod-count-badge', false)
            ->assertDontSee('data-slide-index', false)
            ->getContent();

        $this->assertStringNotContainsString("thumb.addEventListener('mousemove'", $vitrine);

        // No produto individual (/loja/{slug}), as miniaturas extras permitem trocar temporariamente a imagem principal ao clicar
        $detalhe = $this->get(route('site.loja.produto', $this->produto->slug))
            ->assertOk()
            ->assertSee('id="prodMainImg"', false)
            ->assertSee('class="prod-thumbs-strip"', false)
            ->assertSee('Visualizar foto 1', false)
            ->assertSee('Visualizar foto 2', false)
            ->assertSee('Visualizar foto 3', false)
            ->assertSee('img/home/chip-m2m.jpg', false)
            ->assertSee('setGalleryIndex', false)
            ->assertDontSee('prod-dots', false)
            ->assertDontSee('prod-slide-img', false)
            ->getContent();

        $this->assertStringNotContainsString("thumb.addEventListener('mousemove'", $detalhe);

        $css = (string) file_get_contents(public_path('css/golden-site.css'));
        $this->assertStringContainsString('.prod-cover-img{', $css);
        $this->assertStringNotContainsString('.prod-card:hover .prod-slide-img', $css);
        $this->assertStringNotContainsString('.prod-dots{', $css);
    }
}
