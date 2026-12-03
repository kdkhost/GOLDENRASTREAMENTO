<?php

namespace Tests\Feature;

use App\Mail\SegundaViaFatura;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\TelegramComunidadePost;
use App\Models\User;
use App\Services\Telegram\TelegramBotApi;
use App\Support\ChavesDeIntegracao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelegramBotEComunidadeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@golden.com.br')->firstOrFail();

        ChavesDeIntegracao::guardar('notificacoes_telegram_token', 'bot-token-oficial');
        ChavesDeIntegracao::guardar('telegram_bot_username', 'GoldenRastreamentoBot');
        ChavesDeIntegracao::guardar('notificacoes_telegram_chat_id', '-100111222333');
        ChavesDeIntegracao::guardar('telegram_comunidade_chat_id', '-100444555666');
        ChavesDeIntegracao::guardar('telegram_comunidade_url', 'https://t.me/ComunidadeGolden');
        ChavesDeIntegracao::guardar('telegram_webhook_segredo', 'segredo-telegram-valido-123');
    }

    private function enviarWebhook(array $payload, string $segredo = 'segredo-telegram-valido-123')
    {
        return $this->withHeaders([
            'X-Telegram-Bot-Api-Secret-Token' => $segredo,
        ])->postJson(route('webhooks.telegram'), $payload);
    }

    private function configWhmcs(): void
    {
        config([
            'whmcs.url' => 'https://financeiro.exemplo.com.br',
            'whmcs.identifier' => 'id-whmcs',
            'whmcs.secret' => 'segredo-whmcs',
            'whmcs.veiculacao.faturas' => true,
            'whmcs.veiculacao.segunda_via' => true,
            'whmcs.veiculacao.link_externo' => true,
            'assistente.verificacao.campos' => ['documento', 'placas', 'telefone'],
            'assistente.verificacao.minimo' => 2,
            'assistente.verificacao.tentativas' => 3,
            'assistente.verificacao.minutos' => 20,
            'assistente.verificacao.completar' => false,
        ]);
    }

    public function test_webhook_telegram_exige_secret_token_valido(): void
    {
        $this->postJson(route('webhooks.telegram'), [
            'update_id' => 1,
            'message' => ['chat' => ['id' => 1001, 'type' => 'private'], 'text' => '/start'],
        ])->assertStatus(401);

        $this->enviarWebhook([
            'update_id' => 2,
            'message' => ['chat' => ['id' => 1001, 'type' => 'private'], 'text' => '/start'],
        ], 'segredo-errado')->assertStatus(401);
    }

    public function test_emite_segunda_via_whmcs_em_pdf_pelo_telegram_com_as_mesmas_verificacoes_do_sistema_novo(): void
    {
        $this->configWhmcs();
        Mail::fake();

        $cliente = Customer::create([
            'nome' => 'Mariana Costa',
            'email' => 'mariana@exemplo.com.br',
            'email_portal' => 'mariana@exemplo.com.br',
            'documento' => '12345678901',
            'placas' => 'ABC1D23, XYZ9K88',
            'telefone' => '35998887766',
            'status' => 'ativo',
            'whmcs_id' => 450,
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]], 200),
            'https://financeiro.exemplo.com.br/*' => function (Request $req) {
                $acao = (string) ($req['action'] ?? '');
                if ($acao === 'GetInvoices') {
                    return Http::response([
                        'result' => 'success',
                        'invoices' => ['invoice' => [[
                            'id' => 9801,
                            'userid' => 450,
                            'invoicenum' => 'FAT-9801',
                            'date' => '2026-12-01',
                            'duedate' => '2026-12-10',
                            'total' => '89.90',
                            'status' => 'Unpaid',
                            'paymentmethod' => 'mercadopago_pix',
                        ]]],
                    ], 200);
                }

                if ($acao === 'GetInvoice') {
                    return Http::response([
                        'result' => 'success',
                        'invoiceid' => 9801,
                        'invoicenum' => 'FAT-9801',
                        'userid' => 450,
                        'date' => '2026-12-01',
                        'duedate' => '2026-12-10',
                        'subtotal' => '89.90',
                        'total' => '89.90',
                        'balance' => '89.90',
                        'status' => 'Unpaid',
                        'paymentmethod' => 'mercadopago_pix',
                        'items' => ['item' => [[
                            'description' => 'Mensalidade Rastreamento Veicular',
                            'amount' => '89.90',
                        ]]],
                    ], 200);
                }

                if ($acao === 'goldengetinvoicepaymentdata') {
                    return Http::response([
                        'result' => 'success',
                        'pix_copia_cola' => '000201010212GOLDENPIX9801',
                    ], 200);
                }

                if ($acao === 'GetPaymentMethods') {
                    return Http::response(['result' => 'success', 'paymentmethods' => ['paymentmethod' => []]], 200);
                }

                if ($acao === 'GetClientsDetails') {
                    return Http::response([
                        'result' => 'success',
                        'clientid' => 450,
                        'fullname' => 'Mariana Costa',
                        'email' => 'mariana@exemplo.com.br',
                        'phonenumber' => '35998887766',
                    ], 200);
                }

                return Http::response(['result' => 'success'], 200);
            },
        ]);

        $chatId = 55001122;

        // 1. Inicia /fatura -> pede e-mail
        $this->enviarWebhook([
            'message' => [
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'from' => ['id' => $chatId, 'first_name' => 'Mariana', 'username' => 'maricosta'],
                'text' => '/fatura',
            ],
        ])->assertOk();

        // 2. Informa e-mail -> localiza cadastro e pergunta 1º dado da Verificacao (CPF/CNPJ)
        $this->enviarWebhook([
            'message' => [
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'from' => ['id' => $chatId, 'first_name' => 'Mariana'],
                'text' => 'mariana@exemplo.com.br',
            ],
        ])->assertOk();

        // 3. Tenta CPF errado -> recusa sem vazar o dado correto!
        $this->enviarWebhook([
            'message' => [
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'from' => ['id' => $chatId, 'first_name' => 'Mariana'],
                'text' => '99999999999',
            ],
        ])->assertOk();

        Http::assertSent(function (Request $req): bool {
            $texto = (string) ($req['text'] ?? '');

            return str_contains($req->url(), 'sendMessage')
                && str_contains($texto, 'Não bateu com o cadastro')
                && ! str_contains($texto, '12345678901');
        });

        // 4. Acerta CPF (1º acerto) -> pergunta placa (2º campo da Verificacao::escolhidos)
        $this->enviarWebhook([
            'message' => [
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'from' => ['id' => $chatId, 'first_name' => 'Mariana'],
                'text' => '123.456.789-01',
            ],
        ])->assertOk();

        // 5. Acerta placa (2º acerto -> atinge Verificacao::minimo() = 2) -> emite PDF direto no Telegram + Pix!
        $this->enviarWebhook([
            'message' => [
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'from' => ['id' => $chatId, 'first_name' => 'Mariana'],
                'text' => 'abc-1d23',
            ],
        ])->assertOk();

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'api.telegram.org/botbot-token-oficial/sendDocument')
            && str_contains($req->body(), 'FAT-9801')
            && str_contains($req->body(), '%PDF-'));

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'sendMessage')
            && str_contains($req->body(), '000201010212GOLDENPIX9801'));

        $cliente->refresh();
        $this->assertSame((string) $chatId, $cliente->telegram_chat_id);

        // 6. Clica no botão de enviar também por e-mail cadastrado
        $this->enviarWebhook([
            'callback_query' => [
                'id' => 'cb-email-1',
                'from' => ['id' => $chatId, 'first_name' => 'Mariana'],
                'message' => ['chat' => ['id' => $chatId, 'type' => 'private']],
                'data' => 'fatura:email:9801',
            ],
        ])->assertOk();

        Mail::assertSent(SegundaViaFatura::class, fn (SegundaViaFatura $m) => $m->hasTo('mariana@exemplo.com.br'));
    }

    public function test_cria_conta_de_usuario_pelo_telegram_e_espelha_no_whmcs(): void
    {
        $this->configWhmcs();

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 10]], 200),
            'https://financeiro.exemplo.com.br/*' => function (Request $req) {
                $acao = (string) ($req['action'] ?? '');
                if ($acao === 'GetClientsDetails') {
                    return Http::response(['result' => 'error', 'message' => 'Client Not Found'], 200);
                }
                if ($acao === 'AddClient') {
                    return Http::response(['result' => 'success', 'clientid' => 882], 200);
                }

                return Http::response(['result' => 'success'], 200);
            },
        ]);

        $chatId = 66112233;

        $this->enviarWebhook([
            'callback_query' => [
                'id' => 'cb-criar-conta',
                'from' => ['id' => $chatId, 'first_name' => 'Rafael', 'username' => 'rafaelg'],
                'message' => ['chat' => ['id' => $chatId, 'type' => 'private']],
                'data' => 'conta:criar',
            ],
        ])->assertOk();

        foreach ([
            'Rafael Mendes',
            'rafael.mendes@exemplo.com.br',
            '32165498700',
            '35991234567',
            'SenhaForte2026',
        ] as $resposta) {
            $this->enviarWebhook([
                'message' => [
                    'chat' => ['id' => $chatId, 'type' => 'private'],
                    'from' => ['id' => $chatId, 'first_name' => 'Rafael', 'username' => 'rafaelg'],
                    'text' => $resposta,
                ],
            ])->assertOk();
        }

        $cliente = Customer::where('email_portal', 'rafael.mendes@exemplo.com.br')->first();
        $this->assertNotNull($cliente);
        $this->assertSame((string) $chatId, $cliente->telegram_chat_id);
        $this->assertSame('rafaelg', $cliente->telegram_username);
        $this->assertSame(882, $cliente->whmcs_id);
        $this->assertTrue(Hash::check('SenhaForte2026', (string) $cliente->password));
    }

    public function test_venda_direta_pelo_telegram_exibe_foto_detalhes_e_cria_pedido_completo(): void
    {
        Mail::fake();
        Setting::set('loja_ativa', '1');
        Setting::set('loja_pix_chave', 'pix@goldenrastreamento.com.br');
        Setting::set('correios_ativo', '0');

        $categoria = Category::create(['nome' => 'Rastreadores 4G', 'slug' => 'rastreadores-4g', 'ativo' => true]);
        $produto = Product::create([
            'category_id' => $categoria->id,
            'nome' => 'Rastreador Golden J16 Pro',
            'slug' => 'rastreador-golden-j16-pro',
            'sku' => 'J16-PRO',
            'resumo' => 'Rastreamento 4G/2G com bloqueio remoto e chip M2M.',
            'preco_cents' => 24900,
            'mensalidade_cents' => 3990,
            'cobrar_primeira_mensalidade' => false,
            'permite_escolha_chip' => true,
            'operadoras_chip' => ['algar', 'vivo'],
            'chip_padrao' => 'algar',
            'anatel_homologado' => true,
            'garantia' => '12 meses',
            'imagem' => 'img/logo-golden.png',
            'estoque' => 15,
            'controle_estoque' => true,
            'ativo' => true,
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
            'https://viacep.com.br/*' => Http::response([
                'logradouro' => 'Av. Paulista',
                'bairro' => 'Bela Vista',
                'localidade' => 'São Paulo',
                'uf' => 'SP',
            ], 200),
        ]);

        $chatId = 77334455;

        // 1. Visualiza detalhes com foto e botão de comprar
        $this->enviarWebhook([
            'callback_query' => [
                'id' => 'cb-ver-prod',
                'from' => ['id' => $chatId, 'first_name' => 'Lucas'],
                'message' => ['chat' => ['id' => $chatId, 'type' => 'private']],
                'data' => 'prod:ver:'.$produto->id,
            ],
        ])->assertOk();

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'api.telegram.org/botbot-token-oficial/sendPhoto')
            && str_contains($req->body(), 'Rastreador Golden J16 Pro')
            && str_contains($req->body(), 'comprar:iniciar:'.$produto->id));

        // 2. Inicia compra -> escolhe chip -> quantidade -> dados -> CEP -> número -> pula cupom -> Pix -> confirma
        foreach ([
            ['cb' => 'comprar:iniciar:'.$produto->id],
            ['cb' => 'comprar:chip:vivo'],
            ['cb' => 'comprar:qtd:2'],
            ['txt' => 'Lucas Pereira'],
            ['txt' => 'lucas.loja@exemplo.com.br'],
            ['txt' => '31987654321'],
            ['txt' => '45678912300'],
            ['txt' => '01310100'],
            ['txt' => '1000'],
            ['cb' => 'comprar:cupom_pular'],
            ['cb' => 'comprar:pag:pix'],
            ['cb' => 'comprar:confirmar'],
        ] as $passo) {
            $payload = isset($passo['cb'])
                ? ['callback_query' => ['id' => 'cb-'.md5($passo['cb']), 'from' => ['id' => $chatId, 'first_name' => 'Lucas'], 'message' => ['chat' => ['id' => $chatId, 'type' => 'private']], 'data' => $passo['cb']]]
                : ['message' => ['chat' => ['id' => $chatId, 'type' => 'private'], 'from' => ['id' => $chatId, 'first_name' => 'Lucas'], 'text' => $passo['txt']]];

            $this->enviarWebhook($payload)->assertOk();
        }

        $pedido = Order::with('items')->where('email', 'lucas.loja@exemplo.com.br')->first();
        $this->assertNotNull($pedido);
        $this->assertSame(49800, $pedido->subtotal_cents);
        $this->assertSame('pix', $pedido->pagamento);
        $this->assertSame('São Paulo', $pedido->cidade);
        $this->assertSame('SP', $pedido->uf);
        $this->assertSame(2, $pedido->items->first()->quantidade);
        $this->assertSame('vivo', $pedido->items->first()->chip_operadora);

        $produto->refresh();
        $this->assertSame(13, $produto->estoque);

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'sendMessage')
            && str_contains($req->body(), $pedido->numero)
            && str_contains($req->body(), 'pix@goldenrastreamento.com.br'));
    }

    public function test_acompanha_entrega_no_telegram_e_notifica_automaticamente_ao_atualizar_status(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 55]], 200),
        ]);

        $chatId = 88990011;
        $cliente = Customer::create([
            'nome' => 'Pedro Entrega',
            'email' => 'pedro.entrega@exemplo.com.br',
            'documento' => '11223344556',
            'telefone' => '31999990000',
            'status' => 'ativo',
            'telegram_chat_id' => (string) $chatId,
        ]);

        $pedido = Order::create([
            'nome' => 'Pedro Entrega',
            'email' => 'pedro.entrega@exemplo.com.br',
            'telefone' => '31999990000',
            'tipo_pessoa' => 'fisica',
            'documento' => '11223344556',
            'entrega' => 'entrega',
            'endereco' => 'Rua A, 10',
            'bairro' => 'Centro',
            'cidade' => 'Belo Horizonte',
            'uf' => 'MG',
            'cep' => '30110000',
            'subtotal_cents' => 19900,
            'total_cents' => 19900,
            'pagamento' => 'pix',
            'status' => 'separando',
            'codigo_rastreio' => 'BR998877665BR',
            'transportadora' => 'correios_sedex',
            'customer_id' => $cliente->id,
            'consent_given' => true,
        ]);

        // Atualização automática de status envia alerta direto ao Telegram vinculado do cliente
        $pedido->registrarStatus('enviado', 'Postado nos Correios');

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'sendMessage')
            && (string) ($req['chat_id'] ?? '') === (string) $chatId
            && str_contains($req->body(), $pedido->numero)
            && str_contains($req->body(), 'BR998877665BR'));

        // Consulta sob demanda via /entregas lista o pedido e mostra as paradas
        $this->enviarWebhook([
            'message' => [
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'from' => ['id' => $chatId, 'first_name' => 'Pedro'],
                'text' => '/entregas',
            ],
        ])->assertOk();

        $this->enviarWebhook([
            'callback_query' => [
                'id' => 'cb-entrega-1',
                'from' => ['id' => $chatId, 'first_name' => 'Pedro'],
                'message' => ['chat' => ['id' => $chatId, 'type' => 'private']],
                'data' => 'entrega:pedido:'.$pedido->numero,
            ],
        ])->assertOk();

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'sendMessage')
            && str_contains($req->body(), 'Rastreamento da Entrega')
            && str_contains($req->body(), 'Objeto despachado'));
    }

    public function test_comunidade_ativa_sauda_novos_membros_e_admin_publica_oferta_com_foto(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 333]], 200),
        ]);

        $categoria = Category::create(['nome' => 'Kits', 'slug' => 'kits', 'ativo' => true]);
        $produto = Product::create([
            'category_id' => $categoria->id,
            'nome' => 'Kit Rastreador Moto',
            'slug' => 'kit-rastreador-moto',
            'preco_cents' => 14900,
            'mensalidade_cents' => 2990,
            'imagem' => 'img/logo-golden.png',
            'ativo' => true,
        ]);

        // Novo membro entra na comunidade -> bot envia boas-vindas
        $this->enviarWebhook([
            'message' => [
                'chat' => ['id' => -100444555666, 'type' => 'supergroup'],
                'new_chat_members' => [['id' => 919191, 'is_bot' => false, 'first_name' => 'Carla']],
            ],
        ])->assertOk();

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'sendMessage')
            && (string) ($req['chat_id'] ?? '') === '-100444555666'
            && str_contains($req->body(), 'Carla')
            && str_contains($req->body(), 'Comunidade Golden'));

        // Admin ativa webhook/comandos e publica oferta com produto + botão comprar
        $this->actingAs($this->admin)
            ->post(route('admin.telegram.webhook'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'setWebhook'));
        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'setMyCommands'));

        $this->actingAs($this->admin)
            ->post(route('admin.telegram.comunidade.publicar'), [
                'tipo' => 'promocao',
                'titulo' => 'Super Oferta Moto 4G',
                'mensagem' => 'Proteção completa com chip multioperadora!',
                'product_id' => $produto->id,
                'incluir_botao_compra' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $post = TelegramComunidadePost::latest('id')->first();
        $this->assertNotNull($post);
        $this->assertSame('enviado', $post->status);
        $this->assertSame('333', $post->telegram_message_id);
        $this->assertSame($produto->id, $post->product_id);

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'sendPhoto')
            && str_contains($req->body(), 'Super Oferta Moto 4G')
            && str_contains($req->body(), 'https://t.me/GoldenRastreamentoBot?start=prod_kit-rastreador-moto'));

        // Vendedor não acessa painel administrativo exclusivo do Telegram
        $vendedor = User::where('email', 'vendedor@golden.com.br')->firstOrFail();
        $this->actingAs($vendedor)->get(route('admin.telegram.index'))->assertForbidden();
    }

    public function test_send_photo_resolve_imagem_em_disco_publico_e_converte_webp_para_jpeg(): void
    {
        if (! function_exists('imagewebp') || ! function_exists('imagejpeg')) {
            $this->markTestSkipped('Extensão GD sem suporte a WebP/JPEG neste ambiente.');
        }

        Storage::fake('public');

        $canvas = imagecreatetruecolor(20, 20);
        $dourado = imagecolorallocate($canvas, 224, 163, 62);
        imagefill($canvas, 0, 0, $dourado);
        ob_start();
        imagewebp($canvas);
        $webpBytes = (string) ob_get_clean();
        imagedestroy($canvas);

        Storage::disk('public')->put('produtos/rastreador-real.webp', $webpBytes);

        ChavesDeIntegracao::guardar('notificacoes_telegram_token', 'bot-token-oficial');
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 777]], 200),
        ]);

        $res = app(TelegramBotApi::class)
            ->enviarFoto('123456', 'produtos/rastreador-real.webp', '<b>Rastreador J16</b>');

        $this->assertIsArray($res);
        $this->assertSame(777, $res['message_id']);

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'sendPhoto')
            && $req->isMultipart()
            && $req->hasFile('photo')
            && str_contains($req->body(), 'rastreador-real.jpg')
            && str_contains($req->body(), "\xFF\xD8\xFF"));
        Http::assertNotSent(fn (Request $req) => str_contains($req->url(), 'sendMessage'));
    }
}
