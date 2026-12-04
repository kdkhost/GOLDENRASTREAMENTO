<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\EmailFila;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhmcsFatura;
use App\Models\WhmcsGateway;
use App\Models\WhmcsServico;
use App\Services\Whmcs\Cliente as WhmcsCliente;
use App\Services\Whmcs\WhmcsPluginService;
use App\Support\ChavesDeIntegracao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as RequisicaoHttp;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

/**
 * Garante a integração bidirecional completa do Módulo Conexão Total WHMCS 8.8+ (v2.0.0):
 * - Empacotamento ZIP v2.0.0 com sintaxe PHP válida, hooks de clientes/serviços/faturas e endpoint custom;
 * - Webhooks assinados HMAC-SHA256 com bypass no Escudo Militar (Ping, ClientAdd/Edit/Delete, AcceptOrder, CustomerBulkSync);
 * - Faturamento automático de pedidos via CreateInvoice, exibição em /loja/pedido e baixa via InvoicePaid / InvoiceCancelled;
 * - Checkout 1-clique com CreateSsoToken no Portal do Cliente mantendo isolamento de titularidade;
 * - Diagnóstico claro de API Role (HTTP 403) + sincronização em lote no painel + anti-autofill nas chaves.
 */
class WhmcsConexaoTotalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Setting::esquecerMemoria();
        $this->admin = User::where('email', 'admin@golden.com.br')->firstOrFail();
    }

    private function ligarCredenciaisWhmcs(): void
    {
        ChavesDeIntegracao::guardar('whmcs_url', 'https://financeiro.exemplo.com.br');
        ChavesDeIntegracao::guardar('whmcs_identifier', 'identificador-golden');
        ChavesDeIntegracao::guardar('whmcs_secret', 'segredo-golden');
        ChavesDeIntegracao::aplicar();
    }

    private function fingirWhmcs(array $acoes): void
    {
        Http::fake(function (RequisicaoHttp $requisicao) use ($acoes) {
            if (! str_contains($requisicao->url(), 'financeiro.exemplo.com.br')) {
                return Http::response('destino inesperado', 500);
            }

            $acao = (string) ($requisicao['action'] ?? '');

            if ($acao === 'goldengetinvoicepaymentdata' && is_callable($acoes['goldengetinvoicepaymentdata'] ?? null)) {
                return $acoes['goldengetinvoicepaymentdata']($requisicao);
            }

            if (isset($acoes[$acao])) {
                $resposta = $acoes[$acao];

                return is_callable($resposta) ? $resposta($requisicao) : $resposta;
            }

            return Http::response(['result' => 'success'], 200);
        });
    }

    public function test_zip_plugin_whmcs_v2_contem_todos_hooks_e_codigo_php_valido(): void
    {
        $resp = $this->actingAs($this->admin)
            ->get(route('admin.faturas-modelo.whmcs-plugin'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip');

        $tmpZip = tempnam(sys_get_temp_dir(), 'whmcs_v2_');
        file_put_contents($tmpZip, $resp->getContent());

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmpZip) === true);

        $addon = (string) $zip->getFromName('modules/addons/golden_rastreamento/golden_rastreamento.php');
        $hooks = (string) $zip->getFromName('modules/addons/golden_rastreamento/hooks.php');
        $css = (string) $zip->getFromName('modules/addons/golden_rastreamento/assets/conexao-total.css');
        $api = (string) $zip->getFromName('includes/api/goldengetinvoicepaymentdata.php');
        $leiame = (string) $zip->getFromName('LEIAME-INSTALACAO.txt');
        $zip->close();
        @unlink($tmpZip);

        $this->assertStringContainsString("'name' => 'CONEXAO TOTAL'", $addon);
        $this->assertStringContainsString("'version' => '3.1.0'", $addon);
        $this->assertStringContainsString('kdkhost.com.br', $addon);
        $this->assertStringContainsString('.ct-wrap{', $css);
        $this->assertStringContainsString('golden_montar_payload_cliente', $addon);
        $this->assertStringContainsString('golden_montar_payload_servico', $addon);
        $this->assertStringContainsString('golden_extrair_gateways_ativos', $addon);
        $this->assertStringContainsString('CustomerBulkSync', $addon);
        $this->assertStringContainsString('ServiceBulkSync', $addon);
        $this->assertStringContainsString('InvoiceBulkSync', $addon);
        $this->assertStringContainsString('GatewaySync', $addon);
        $this->assertStringContainsString('WHMCS 8.8', $leiame);
        $this->assertStringContainsString('CreateSsoToken', $leiame);
        $this->assertStringContainsString('sync_clients', $api);
        $this->assertStringContainsString('sync_services', $api);
        $this->assertStringContainsString('sync_invoices', $api);
        $this->assertStringContainsString('sync_gateways', $api);

        foreach ([
            'ClientAdd', 'ClientEdit', 'ClientDelete',
            'ContactAdd', 'ContactEdit', 'ContactDelete',
            'AcceptOrder', 'ServiceEdit', 'ServiceDelete',
            'AfterModuleCreate', 'AfterModuleSuspend', 'AfterModuleUnsuspend',
            'AfterModuleTerminate', 'AfterModuleChangePackage', 'CancellationRequest',
            'InvoiceCreation', 'InvoiceCreated', 'InvoiceModified', 'UpdateInvoiceTotal',
            'AddInvoicePayment', 'InvoicePaid', 'InvoiceUnpaid', 'InvoiceCancelled', 'InvoiceRefunded',
            'DailyCronJob',
        ] as $hookEsperado) {
            $this->assertStringContainsString($hookEsperado, $hooks, "Hook {$hookEsperado} ausente no hooks.php.");
        }

        // Valida sintaxe PHP real em cada script empacotado para evitar ParseError no servidor WHMCS
        foreach (['addon' => $addon, 'hooks' => $hooks, 'api' => $api] as $nome => $codigo) {
            $tmpPhp = tempnam(sys_get_temp_dir(), 'lint_'.$nome.'_').'.php';
            file_put_contents($tmpPhp, $codigo);
            $saida = [];
            $codigoSaida = 0;
            exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmpPhp).' 2>&1', $saida, $codigoSaida);
            @unlink($tmpPhp);

            $this->assertSame(0, $codigoSaida, "Erro de sintaxe PHP em {$nome}: ".implode("\n", $saida));
        }
    }

    public function test_webhooks_de_cliente_servico_ping_e_lote_sincronizam_fichas_locais(): void
    {
        Setting::set('shield_ativo', '1');
        $segredo = app(WhmcsPluginService::class)->obterOuGerarSegredo();

        $enviarAssinado = function (array $payload) use ($segredo) {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $sig = 'sha256='.hash_hmac('sha256', (string) $json, $segredo);

            return $this->call('POST', '/api/webhooks/whmcs', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_GOLDEN_SIGNATURE' => $sig,
            ], (string) $json);
        };

        // 1. Ping ao vivo
        $enviarAssinado(['evento' => 'WebhookPing'])
            ->assertOk()
            ->assertJsonPath('pong', true)
            ->assertJsonPath('painel_versao', '2.80.0');

        // 2. ClientAdd cria ficha completa localmente
        $enviarAssinado([
            'evento' => 'ClientAdd',
            'whmcs_id' => 301,
            'cliente' => [
                'whmcs_id' => 301,
                'nome' => 'Joana Transportadora Ltda',
                'email' => 'joana@transportes.com.br',
                'telefone' => '5535998765432',
                'documento' => '12345678000199',
                'endereco' => 'Rod. Fernão Dias, Km 10',
                'cidade' => 'Varginha',
                'uf' => 'mg',
                'cep' => '37000-000',
                'plataforma' => 'Traccar Pro',
                'usuario_plataforma' => 'joana.frota',
            ],
        ])->assertOk()->assertJsonPath('whmcs_id', 301);

        $ficha = Customer::where('whmcs_id', 301)->firstOrFail();
        $this->assertSame('Joana Transportadora Ltda', $ficha->nome);
        $this->assertSame('juridica', $ficha->tipo);
        $this->assertSame('Traccar Pro', $ficha->plataforma);
        $this->assertSame('joana.frota', $ficha->usuario_plataforma);

        // 3. ClientEdit atualiza dados sem duplicar registro
        $enviarAssinado([
            'evento' => 'ClientEdit',
            'whmcs_id' => 301,
            'cliente' => [
                'whmcs_id' => 301,
                'nome' => 'Joana Transportadora SA',
                'cidade' => 'Três Pontas',
                'uf' => 'MG',
            ],
        ])->assertOk()->assertJsonPath('customer_id', $ficha->id);

        $this->assertSame(1, Customer::where('whmcs_id', 301)->count());
        $this->assertSame('Três Pontas', $ficha->fresh()->cidade);

        // 4. AcceptOrder e CustomerBulkSync
        $enviarAssinado([
            'evento' => 'AcceptOrder',
            'orderid' => 881,
            'whmcs_id' => 301,
            'cliente' => ['whmcs_id' => 301, 'nome' => 'Joana Transportadora SA', 'email' => 'joana@transportes.com.br'],
        ])->assertOk();

        $enviarAssinado([
            'evento' => 'CustomerBulkSync',
            'clientes' => [
                ['whmcs_id' => 302, 'nome' => 'Carlos Motorista', 'email' => 'carlos@rota.com.br'],
                ['whmcs_id' => 303, 'nome' => 'Ana Frotista', 'email' => 'ana@rota.com.br'],
            ],
        ])->assertOk()->assertJsonPath('processados', 2);

        $this->assertDatabaseHas('customers', ['whmcs_id' => 302, 'email' => 'carlos@rota.com.br']);
        $this->assertDatabaseHas('customers', ['whmcs_id' => 303, 'email' => 'ana@rota.com.br']);

        // 5. ClientDelete marca inativo e remove vínculo sem apagar histórico
        $enviarAssinado(['evento' => 'ClientDelete', 'whmcs_id' => 301])
            ->assertOk()
            ->assertJsonPath('customer_id', $ficha->id);

        $this->assertSame('inativo', $ficha->fresh()->status);
        $this->assertNull($ficha->fresh()->whmcs_id);
    }

    public function test_checkout_gera_fatura_whmcs_e_webhooks_atualizam_status_do_pedido(): void
    {
        Mail::fake();
        $this->ligarCredenciaisWhmcs();
        ChavesDeIntegracao::guardar('whmcs_veicula_sincronizar_pedidos', '1');
        ChavesDeIntegracao::aplicar();

        $pixGerado = '00020126580014BR.GOV.BCB.PIX0136123e4567-e89b-12d3-a456-4266141740005204000053039865802BR5913GOLDEN6009TRES62070503***6304ABCD';

        $this->fingirWhmcs([
            'GetClientsDetails' => Http::response(['result' => 'success', 'clientid' => '']),
            'AddClient' => Http::response(['result' => 'success', 'clientid' => 910]),
            'GetPaymentMethods' => Http::response([
                'result' => 'success',
                'paymentmethods' => [
                    'paymentmethod' => [
                        ['module' => 'efipix', 'displayname' => 'PIX Efí Pay'],
                        ['module' => 'asaasboleto', 'displayname' => 'Boleto Asaas'],
                    ],
                ],
            ]),
            'CreateInvoice' => Http::response(['result' => 'success', 'invoiceid' => 7701]),
            'GetInvoice' => Http::response([
                'result' => 'success',
                'invoiceid' => 7701,
                'invoicenum' => 'GR-7701',
                'userid' => 910,
                'status' => 'Unpaid',
                'date' => '2026-12-03',
                'duedate' => '2026-12-06',
                'subtotal' => '299.90',
                'total' => '299.90',
                'balance' => '299.90',
                'paymentmethod' => 'efipix',
                'items' => ['item' => [['id' => 1, 'description' => '1x Rastreador', 'amount' => '299.90']]],
            ]),
            'goldengetinvoicepaymentdata' => Http::response([
                'result' => 'success',
                'version' => '2.0.0',
                'gateway_module' => 'efipix',
                'gateway_display_name' => 'PIX Efí Pay',
                'gateway_type' => 'pix',
                'pix_copia_cola' => $pixGerado,
                'linha_digitavel' => '34191.79001 01043.510047 91020.150008 6 98760000029990',
                'checkout_url' => 'https://financeiro.exemplo.com.br/viewinvoice.php?id=7701',
                'cliente' => ['nome' => 'Comprador Teste', 'email' => 'comprador@exemplo.com.br'],
            ]),
        ]);

        $produto = Product::where('slug', 'rastreador-j16-4g')->firstOrFail();

        $cliente = Customer::create([
            'nome' => 'Comprador Teste',
            'email' => 'comprador@exemplo.com.br',
            'telefone' => '(35) 99999-0000',
            'documento' => '12345678901',
            'tipo' => 'fisica',
            'status' => 'ativo',
        ]);

        $pedido = Order::create([
            'numero' => 'GR-TEST-7701',
            'customer_id' => $cliente->id,
            'nome' => $cliente->nome,
            'email' => $cliente->email,
            'telefone' => $cliente->telefone,
            'tipo_pessoa' => 'fisica',
            'documento' => $cliente->documento,
            'entrega' => 'retira',
            'subtotal_cents' => 29990,
            'total_cents' => 29990,
            'pagamento' => 'pix',
            'status' => 'pendente',
            'consent_given' => true,
        ]);

        OrderItem::create([
            'order_id' => $pedido->id,
            'product_id' => $produto->id,
            'nome' => $produto->nome,
            'quantidade' => 1,
            'preco_unit_cents' => 29990,
            'subtotal_cents' => 29990,
        ]);

        app(WhmcsCliente::class)->criarCobrancaPedido($pedido, $cliente);
        $pedido->refresh();

        $this->assertSame(7701, $pedido->whmcs_invoice_id);
        $this->assertSame('PIX Efí Pay', $pedido->whmcs_gateway);
        $this->assertSame($pixGerado, $pedido->whmcs_pix_copia_cola);

        $this->get($pedido->registroUrl())
            ->assertOk()
            ->assertSee('Fatura WHMCS')
            ->assertSee('#7701')
            ->assertSee('PIX Efí Pay')
            ->assertSee($pixGerado);

        // Webhook InvoicePaid dá baixa automática no pedido
        $segredo = app(WhmcsPluginService::class)->obterOuGerarSegredo();
        $payloadPago = json_encode(['evento' => 'InvoicePaid', 'invoiceid' => 7701]);
        $sigPago = 'sha256='.hash_hmac('sha256', (string) $payloadPago, $segredo);

        $this->call('POST', '/api/webhooks/whmcs', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GOLDEN_SIGNATURE' => $sigPago,
        ], (string) $payloadPago)
            ->assertStatus(202)
            ->assertJsonPath('pedidos_atualizados', 1);

        $pedido->refresh();
        $this->assertSame('pago', $pedido->status);
        $this->assertNotNull($pedido->pago_em);
        $filaItem = EmailFila::where('template_chave', 'fatura_confirmada_whmcs')
            ->where('destinatario_email', 'comprador@exemplo.com.br')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(7701, (int) ($filaItem->metadados['whmcs_invoice_id'] ?? 0));

        // Webhook InvoiceCancelled cancela outro pedido pendente
        $pedidoCancelado = Order::create([
            'numero' => 'GR-TEST-7702',
            'whmcs_invoice_id' => 7702,
            'nome' => 'Comprador Dois',
            'email' => 'dois@exemplo.com.br',
            'telefone' => '(35) 99999-1111',
            'tipo_pessoa' => 'fisica',
            'documento' => '11122233344',
            'entrega' => 'retira',
            'subtotal_cents' => 10000,
            'total_cents' => 10000,
            'pagamento' => 'boleto',
            'status' => 'pendente',
            'consent_given' => true,
        ]);

        $payloadCancel = json_encode(['evento' => 'InvoiceCancelled', 'invoiceid' => 7702]);
        $sigCancel = 'sha256='.hash_hmac('sha256', (string) $payloadCancel, $segredo);

        $this->call('POST', '/api/webhooks/whmcs', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GOLDEN_SIGNATURE' => $sigCancel,
        ], (string) $payloadCancel)
            ->assertOk()
            ->assertJsonPath('pedidos_atualizados', 1);

        $this->assertSame('cancelado', $pedidoCancelado->fresh()->status);
    }

    public function test_portal_faturas_pagar_usa_create_sso_token_e_protege_titularidade(): void
    {
        $this->ligarCredenciaisWhmcs();
        ChavesDeIntegracao::guardar('whmcs_veicula_sso', '1');
        ChavesDeIntegracao::aplicar();

        $cliente = Customer::create([
            'nome' => 'Maria Portal',
            'email' => 'maria@portal.com.br',
            'email_portal' => 'maria@portal.com.br',
            'password' => 'segredo-1234',
            'whmcs_id' => 77,
            'status' => 'ativo',
        ]);

        $this->fingirWhmcs([
            'GetInvoice' => function (RequisicaoHttp $req) {
                $id = (int) ($req['invoiceid'] ?? 0);

                return Http::response([
                    'result' => 'success',
                    'invoiceid' => $id,
                    'invoicenum' => "GR-{$id}",
                    'userid' => $id === 501 ? 77 : 999,
                    'status' => 'Unpaid',
                    'total' => '59.90',
                    'balance' => '59.90',
                ]);
            },
            'CreateSsoToken' => Http::response([
                'result' => 'success',
                'redirect_url' => 'https://financeiro.exemplo.com.br/oauth/authorize.php?token=abc-sso-501',
            ]),
        ]);

        // Dono da fatura 501 é redirecionado via SSO
        $this->actingAs($cliente, 'cliente')
            ->get(route('portal.faturas.pagar', 501))
            ->assertRedirect('https://financeiro.exemplo.com.br/oauth/authorize.php?token=abc-sso-501');

        // Fatura 999 de outro cliente retorna 404
        $this->actingAs($cliente, 'cliente')
            ->get(route('portal.faturas.pagar', 999))
            ->assertNotFound();
    }

    public function test_sincronizacao_em_lote_no_painel_diagnostico_403_e_prevencao_autofill(): void
    {
        $this->ligarCredenciaisWhmcs();

        $this->fingirWhmcs([
            'GetPaymentMethods' => Http::response(['result' => 'error', 'message' => 'Invalid permissions'], 403),
            'GetClients' => Http::response([
                'result' => 'success',
                'totalresults' => 2,
                'clients' => ['client' => []],
            ]),
            'goldengetinvoicepaymentdata' => function (RequisicaoHttp $req) {
                if (! empty($req['sync_clients'])) {
                    return Http::response([
                        'result' => 'success',
                        'version' => '2.0.0',
                        'total' => 2,
                        'offset' => 0,
                        'limit' => 100,
                        'clients' => [
                            ['whmcs_id' => 401, 'nome' => 'Pedro Lote', 'email' => 'pedro.lote@exemplo.com.br', 'documento' => '12345678900'],
                            ['whmcs_id' => 402, 'nome' => 'Lucas Lote', 'email' => 'lucas.lote@exemplo.com.br'],
                        ],
                    ]);
                }

                return Http::response(['result' => 'error', 'message' => 'Invalid API Action'], 400);
            },
        ]);

        // Diagnóstico diferencia API conectada (GetClients OK) de API Role pendente (GetPaymentMethods 403)
        $status = app(WhmcsCliente::class)->statusPluginWhmcs();
        $this->assertTrue($status['conectado']);
        $this->assertFalse($status['plugin_instalado']);
        $this->assertTrue($status['permissoes']['GetClients']);
        $this->assertFalse($status['permissoes']['GetPaymentMethods']);
        $this->assertStringContainsString('403', (string) $status['aviso_permissao']);

        // Sincronização em lote no painel cria as fichas locais
        $this->actingAs($this->admin)
            ->post(route('admin.settings.whmcs.sincronizar'))
            ->assertRedirect()
            ->assertSessionHas('sync_whmcs.processados', 2);

        $this->assertDatabaseHas('customers', ['whmcs_id' => 401, 'email' => 'pedro.lote@exemplo.com.br']);
        $this->assertDatabaseHas('customers', ['whmcs_id' => 402, 'email' => 'lucas.lote@exemplo.com.br']);

        // Anti-autofill nas credenciais da tela de Configurações
        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('autocomplete="new-password"', false)
            ->assertSee('autocomplete="one-time-code"', false)
            ->assertSee('data-lpignore="true"', false);
    }

    public function test_sincronizacao_total_espelha_gateways_clientes_dados_pessoais_servicos_faturas_e_exibe_na_ficha(): void
    {
        $segredo = app(WhmcsPluginService::class)->obterOuGerarSegredo();

        $postar = function (array $payload) use ($segredo) {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $sig = 'sha256='.hash_hmac('sha256', (string) $json, $segredo);

            return $this->call('POST', '/api/webhooks/whmcs', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_GOLDEN_SIGNATURE' => $sig,
            ], (string) $json);
        };

        // 1. Gateways de Pagamento (inclui fallback mesmo quando GetPaymentMethods der 403)
        $postar([
            'evento' => 'GatewaySync',
            'gateways' => [
                ['modulo' => 'efipix', 'nome' => 'PIX Efí Oficial', 'visivel' => true, 'ordem' => 1],
                ['modulo' => 'asaasboleto', 'nome' => 'Boleto Asaas', 'visivel' => true, 'ordem' => 2],
            ],
        ])->assertOk()->assertJsonPath('processados', 2);

        $this->assertDatabaseHas('whmcs_gateways', ['modulo' => 'efipix', 'tipo' => 'pix']);
        $this->assertDatabaseHas('whmcs_gateways', ['modulo' => 'asaasboleto', 'tipo' => 'boleto_pix']);

        // 2. Dados Pessoais Completos + Contatos Secundários
        $postar([
            'evento' => 'ContactAdd',
            'whmcs_id' => 880,
            'cliente' => [
                'whmcs_id' => 880,
                'nome' => 'Roberto Frota Total',
                'email' => 'roberto.frota@exemplo.com.br',
                'telefone' => '35998881122',
                'documento' => '99887766554',
                'nascimento' => '15/05/1982',
                'observacoes' => 'Cliente VIP com 3 caminhões.',
                'plataforma' => 'Servidor Pro',
                'usuario_plataforma' => 'roberto.vip',
                'contatos' => [
                    ['id' => 11, 'nome' => 'Fernanda Financeiro', 'email' => 'fin@exemplo.com.br', 'telefone' => '35999110022'],
                ],
            ],
        ])->assertOk();

        $cliente = Customer::where('whmcs_id', 880)->firstOrFail();
        $this->assertSame('1982-05-15', $cliente->nascimento?->format('Y-m-d'));
        $this->assertSame('Cliente VIP com 3 caminhões.', $cliente->observacoes);
        $this->assertCount(1, $cliente->contatos_json);

        // 3. Serviço + Placa + Campos Personalizados (AfterModuleCreate + ServiceBulkSync)
        $postar([
            'evento' => 'AfterModuleCreate',
            'serviceid' => 9101,
            'whmcs_id' => 880,
            'servico' => [
                'whmcs_service_id' => 9101,
                'whmcs_client_id' => 880,
                'produto_nome' => 'Rastreamento Frota 4G',
                'grupo_nome' => 'Rastreamento Veicular',
                'dominio_placa' => 'ABC1D23',
                'valor_recorrente' => '69.90',
                'ciclo' => 'Monthly',
                'status' => 'Active',
                'proximo_vencimento_em' => '2026-12-20',
                'campos_personalizados' => ['IMEI' => '867530900011223', 'Chip' => 'Vivo M2M'],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('whmcs_servicos', [
            'whmcs_service_id' => 9101,
            'customer_id' => $cliente->id,
            'produto_nome' => 'Rastreamento Frota 4G',
            'dominio_placa' => 'ABC1D23',
            'valor_recorrente_cents' => 6990,
        ]);
        $this->assertStringContainsString('ABC1D23', (string) $cliente->fresh()->placas);

        // 4. Fatura espelhada silenciosamente por InvoiceModified / InvoiceBulkSync (sem disparar spam de e-mail)
        $postar([
            'evento' => 'InvoiceBulkSync',
            'faturas' => [[
                'whmcs_invoice_id' => 9201,
                'whmcs_client_id' => 880,
                'invoicenum' => 'FAT-9201',
                'status' => 'Unpaid',
                'total' => '69.90',
                'duedate' => '2026-12-20',
                'gateway_module' => 'efipix',
                'gateway_display_name' => 'PIX Efí Oficial',
                'pix_copia_cola' => '000201010212...',
            ]],
        ])->assertOk()->assertJsonPath('processados', 1);

        $this->assertDatabaseHas('whmcs_faturas', [
            'whmcs_invoice_id' => 9201,
            'customer_id' => $cliente->id,
            'numero' => 'FAT-9201',
            'total_cents' => 6990,
        ]);

        // 5. Ficha do cliente exibe espelho local completo
        $this->actingAs($this->admin)
            ->get(route('admin.clientes.show', $cliente))
            ->assertOk()
            ->assertSee('Espelho Sincronizado do WHMCS (Base Local)')
            ->assertSee('Fernanda Financeiro')
            ->assertSee('Rastreamento Frota 4G')
            ->assertSee('ABC1D23')
            ->assertSee('#FAT-9201');
    }

    public function test_painel_e_artisan_sincronizam_tudo_e_espelhar_cliente_envia_campos_pessoais_completos(): void
    {
        $this->ligarCredenciaisWhmcs();

        $this->fingirWhmcs([
            'GetPaymentMethods' => Http::response(['result' => 'error', 'message' => 'Missing permission'], 403),
            'goldengetinvoicepaymentdata' => function (RequisicaoHttp $req) {
                if (! empty($req['sync_gateways'])) {
                    return Http::response([
                        'result' => 'success',
                        'gateways' => [
                            ['modulo' => 'asaas', 'nome' => 'Asaas PIX/Boleto', 'visivel' => true, 'ordem' => 0],
                        ],
                    ]);
                }
                if (! empty($req['sync_clients'])) {
                    return Http::response([
                        'result' => 'success',
                        'total' => 1,
                        'clients' => [[
                            'whmcs_id' => 550,
                            'nome' => 'Marcos Sync Total',
                            'email' => 'marcos.total@exemplo.com.br',
                            'nascimento' => '1990-02-10',
                            'observacoes' => 'Sincronia completa ativa.',
                        ]],
                    ]);
                }
                if (! empty($req['sync_services'])) {
                    return Http::response([
                        'result' => 'success',
                        'total' => 1,
                        'services' => [[
                            'whmcs_service_id' => 5501,
                            'whmcs_client_id' => 550,
                            'produto_nome' => 'Moto Rastreador',
                            'dominio_placa' => 'XYZ9K88',
                            'valor_recorrente' => '49.90',
                            'status' => 'Active',
                        ]],
                    ]);
                }
                if (! empty($req['sync_invoices'])) {
                    return Http::response([
                        'result' => 'success',
                        'total' => 1,
                        'invoices' => [[
                            'whmcs_invoice_id' => 5502,
                            'whmcs_client_id' => 550,
                            'invoicenum' => 'FAT-5502',
                            'status' => 'Paid',
                            'total' => '49.90',
                        ]],
                    ]);
                }

                return Http::response(['result' => 'success']);
            },
            'UpdateClient' => Http::response(['result' => 'success']),
        ]);

        // Sincronizar Tudo pelo painel + fallback de gateways sem 403
        $this->actingAs($this->admin)
            ->post(route('admin.settings.whmcs.sincronizar'), ['escopo' => 'tudo'])
            ->assertRedirect()
            ->assertSessionHas('sync_whmcs.ok', true);

        $this->assertSame(1, WhmcsGateway::count());
        $this->assertSame(1, WhmcsServico::where('whmcs_service_id', 5501)->count());
        $this->assertSame(1, WhmcsFatura::where('whmcs_invoice_id', 5502)->count());
        $this->assertSame('Asaas PIX/Boleto', app(WhmcsCliente::class)->metodosDePagamento()[0]['nome']);

        // Comando Artisan completo funciona com exit code 0
        $this->artisan('whmcs:sincronizar-tudo')->assertExitCode(0);

        // Espelhar cliente existente envia customfields (documento, nascimento, plataforma, usuario) + notes
        $cliente = Customer::where('whmcs_id', 550)->firstOrFail();
        $cliente->forceFill([
            'documento' => '12345678901',
            'plataforma' => 'Traccar Cloud',
            'usuario_plataforma' => 'marcos.cloud',
        ])->save();

        app(WhmcsCliente::class)->espelharCliente($cliente);

        Http::assertSent(function (RequisicaoHttp $req): bool {
            if (($req['action'] ?? '') !== 'UpdateClient' || empty($req['customfields'])) {
                return false;
            }
            $campos = @unserialize(base64_decode((string) $req['customfields']));

            return is_array($campos)
                && ($req['notes'] ?? '') === 'Sincronia completa ativa.'
                && ($campos[2] ?? '') === '12345678901'
                && ($campos[10] ?? '') === '10/02/1990'
                && ($campos[17] ?? '') === 'Traccar Cloud'
                && ($campos[18] ?? '') === 'marcos.cloud';
        });
    }
}
