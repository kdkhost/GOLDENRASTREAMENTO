<?php

namespace App\Services\Whmcs;

use App\Models\Setting;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Gera o pacote instalável (.zip) do módulo oficial Conexão Total v3.1.0
 * da Golden Rastreamento para WHMCS 8.8+ (`modules/addons/golden_rastreamento`
 * + endpoint de API externa `includes/api/goldengetinvoicepaymentdata.php`).
 *
 * Sincroniza bidirecionalmente: Clientes, Dados Pessoais, Contatos, Serviços
 * (veículos/placas/chips/IMEIs), Faturas, Gateways de Pagamento e Webhooks HMAC.
 */
class WhmcsPluginService
{
    public const WEBHOOK_SECRET_KEY = 'whmcs_webhook_secret';

    public const PLUGIN_VERSION = '3.1.0';

    /**
     * Garante e devolve o token compartilhado usado entre o plugin WHMCS e este painel.
     */
    public function obterOuGerarSegredo(): string
    {
        $atual = trim((string) Setting::get(self::WEBHOOK_SECRET_KEY, ''));
        if ($atual !== '') {
            return $atual;
        }

        $novo = 'gwh_'.Str::random(40);
        Setting::set(self::WEBHOOK_SECRET_KEY, $novo);

        return $novo;
    }

    /**
     * Gera o arquivo `.zip` em disco temporário e devolve os bytes binários prontos para download.
     */
    public function gerarPacoteZip(): string
    {
        $segredo = $this->obterOuGerarSegredo();
        $webhookUrl = url('/api/webhooks/whmcs');
        $painelUrl = rtrim(url('/'), '/');

        $tempPath = tempnam(sys_get_temp_dir(), 'golden_whmcs_');
        if ($tempPath === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário para gerar o plugin WHMCS.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tempPath);
            throw new RuntimeException('Falha ao inicializar o arquivo ZIP do plugin WHMCS.');
        }

        $arquivos = [
            'modules/addons/golden_rastreamento/golden_rastreamento.php' => $this->codigoAddonPhp($webhookUrl, $segredo, $painelUrl),
            'modules/addons/golden_rastreamento/hooks.php' => $this->codigoHooksPhp(),
            'modules/addons/golden_rastreamento/assets/conexao-total.css' => $this->codigoCssAddon(),
            'includes/api/goldengetinvoicepaymentdata.php' => $this->codigoApiCustomPhp($segredo),
            'LEIAME-INSTALACAO.txt' => $this->conteudoLeiame($webhookUrl, $segredo, $painelUrl),
        ];

        foreach ($arquivos as $caminho => $conteudo) {
            $zip->addFromString($caminho, $conteudo);
        }

        $zip->close();

        $binario = (string) file_get_contents($tempPath);
        @unlink($tempPath);

        return $binario;
    }

    private function codigoAddonPhp(string $webhookUrl, string $segredo, string $painelUrl): string
    {
        $template = <<<'PHP'
<?php

/**
 * Addon Oficial: Golden Rastreamento — Conexão Total v3.1.0 para WHMCS 8.8+
 * Sincronização total: Clientes, Dados Pessoais, Contatos, Serviços, Faturas, Gateways & Webhooks HMAC.
 * Instalar em: /modules/addons/golden_rastreamento/golden_rastreamento.php
 */

$_ctDirectCall = false;
if (! defined('WHMCS')) {
    $_ctDirectCall = true;
    $initPath = dirname(__DIR__, 2) . '/init.php';
    if (! file_exists($initPath)) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['result' => 'error', 'message' => 'WHMCS init.php not found']);
        exit;
    }
    require_once $initPath;

    $rawBody = (string) file_get_contents('php://input');
    $sigHeader = (string) ($_SERVER['HTTP_X_GOLDEN_SIGNATURE'] ?? '');
    $tsHeader = (string) ($_SERVER['HTTP_X_GOLDEN_TIMESTAMP'] ?? '');
    $tokenHeader = (string) ($_SERVER['HTTP_X_GOLDEN_TOKEN'] ?? '');
    $secret = (string) (\WHMCS\Database\Capsule::table('tbladdonmodules')
        ->where('module', 'golden_rastreamento')
        ->where('setting', 'webhook_secret')
        ->value('value') ?? '');
    if ($secret === '') {
        $secret = '__GOLDEN_DEFAULT_SECRET__';
    }

    $valid = false;
    if ($secret !== '') {
        if ($sigHeader !== '' && $tsHeader !== '' && abs(time() - (int) $tsHeader) <= 300) {
            $expected = 'sha256=' . hash_hmac('sha256', $tsHeader . '.' . $rawBody, $secret);
            $valid = hash_equals($expected, $sigHeader);
        } elseif ($tokenHeader !== '') {
            $valid = hash_equals($secret, $tokenHeader);
        }
    }

    if (! $valid) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['result' => 'error', 'message' => 'Invalid Golden signature']);
        exit;
    }

    if ($rawBody !== '') {
        $jsonInput = json_decode($rawBody, true);
        if (is_array($jsonInput)) {
            foreach ($jsonInput as $k => $v) {
                if (! isset($_POST[$k])) {
                    $_POST[$k] = $v;
                }
                if (! isset($_REQUEST[$k])) {
                    $_REQUEST[$k] = $v;
                }
            }
        }
    }
}

use WHMCS\Database\Capsule;

if (! function_exists('golden_rastreamento_config')) {
    function golden_rastreamento_config(): array
    {
        return [
            'name' => 'CONEXAO TOTAL',
            'description' => 'Sincronização total bidirecional com o painel Golden Rastreamento (WHMCS 8.8+): clientes, dados pessoais, contatos, serviços/placas/chips, faturas, gateways de pagamento e webhooks HMAC-SHA256.',
            'version' => '3.1.0',
            'author' => '<a href="https://kdkhost.com.br" target="_blank" rel="noopener">Marcelo · kdkhost.com.br</a>',
            'language' => 'portuguese-br',
            'fields' => [
                'webhook_url' => [
                    'FriendlyName' => 'URL do Webhook Golden',
                    'Type' => 'text',
                    'Size' => '80',
                    'Default' => '__WEBHOOK_URL__',
                    'Description' => 'Endpoint HTTPS que recebe eventos e sincronizações em tempo real no painel Golden.',
                ],
                'webhook_secret' => [
                    'FriendlyName' => 'Chave Secreta HMAC (Webhook Secret)',
                    'Type' => 'text',
                    'Size' => '64',
                    'Default' => '__WEBHOOK_SECRET__',
                    'Description' => 'Mesmo segredo exibido em Personalização de Faturas / Configurações no painel Golden.',
                ],
                'painel_url' => [
                    'FriendlyName' => 'URL do Painel Golden',
                    'Type' => 'text',
                    'Size' => '80',
                    'Default' => '__PAINEL_URL__',
                ],
                'sincronizar_gateways' => [
                    'FriendlyName' => 'Sincronizar Gateways de Pagamento',
                    'Type' => 'yesno',
                    'Default' => 'on',
                    'Description' => 'Mantém os gateways ativos (PIX, Boleto, Cartão) atualizados no painel Golden.',
                ],
                'sincronizar_clientes' => [
                    'FriendlyName' => 'Sincronizar Clientes, Dados Pessoais e Contatos',
                    'Type' => 'yesno',
                    'Default' => 'on',
                    'Description' => 'Envia ClientAdd, ClientEdit, ClientDelete, ContactAdd/Edit/Delete e campos personalizados.',
                ],
                'sincronizar_servicos' => [
                    'FriendlyName' => 'Sincronizar Serviços, Veículos, Placas e Chips',
                    'Type' => 'yesno',
                    'Default' => 'on',
                    'Description' => 'Envia AcceptOrder, ServiceEdit, criação/suspensão/reativação/cancelamento de módulos.',
                ],
                'sincronizar_faturas' => [
                    'FriendlyName' => 'Sincronizar Faturas no Espelho Local do Painel',
                    'Type' => 'yesno',
                    'Default' => 'on',
                    'Description' => 'Mantém faturas, itens, transações, PIX Copia e Cola e linha digitável sincronizados.',
                ],
                'enviar_fatura_criada' => [
                    'FriendlyName' => 'Webhook de E-mail/PDF ao Emitir Fatura',
                    'Type' => 'yesno',
                    'Default' => 'on',
                ],
                'enviar_lembrete_vencimento' => [
                    'FriendlyName' => 'Webhook de Lembrete de Vencimento',
                    'Type' => 'yesno',
                    'Default' => 'on',
                ],
                'enviar_pagamento_confirmado' => [
                    'FriendlyName' => 'Webhook ao Confirmar Pagamento (InvoicePaid)',
                    'Type' => 'yesno',
                    'Default' => 'on',
                ],
                'enviar_fatura_cancelada' => [
                    'FriendlyName' => 'Webhook de Fatura Cancelada/Reembolsada',
                    'Type' => 'yesno',
                    'Default' => 'on',
                ],
            ],
        ];
    }
}

if (! function_exists('golden_rastreamento_activate')) {
    function golden_rastreamento_activate(): array
    {
        golden_enviar_webhook_assinado('WebhookPing', [
            'whmcs_php' => PHP_VERSION,
            'origem' => 'whmcs_addon_activate',
            'gateways' => golden_extrair_gateways_ativos(),
        ]);

        return [
            'status' => 'success',
            'description' => 'Módulo CONEXAO TOTAL ativado e sinal enviado ao painel. Abra Complementos → CONEXAO TOTAL para gerenciar e sincronizar.',
        ];
    }
}

if (! function_exists('golden_rastreamento_deactivate')) {
    function golden_rastreamento_deactivate(): array
    {
        return [
            'status' => 'success',
            'description' => 'Módulo Golden Rastreamento desativado.',
        ];
    }
}

if (! function_exists('golden_rastreamento_config_addon')) {
    function golden_rastreamento_config_addon(): array
    {
        try {
            $rows = Capsule::table('tbladdonmodules')
                ->where('module', 'golden_rastreamento')
                ->pluck('value', 'setting');

            if (is_object($rows) && method_exists($rows, 'all')) {
                $rows = $rows->all();
            }

            return is_array($rows) ? $rows : [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}

if (! function_exists('golden_enviar_webhook_assinado')) {
    function golden_enviar_webhook_assinado(string $evento, array $dados): array
    {
        $cfg = golden_rastreamento_config_addon();
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        $secret = trim((string) ($cfg['webhook_secret'] ?? ''));

        if ($url === '' || $secret === '') {
            return [
                'ok' => false,
                'http_code' => 0,
                'resposta' => 'Configure webhook_url e webhook_secret no Addon Golden.',
            ];
        }

        $corpo = array_merge([
            'evento' => $evento,
            'versao_plugin' => '3.1.0',
            'disparado_em' => date('c'),
        ], $dados);

        $payload = json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return [
                'ok' => false,
                'http_code' => 0,
                'resposta' => 'Falha ao serializar JSON do webhook.',
            ];
        }

        $signature = hash_hmac('sha256', $payload, $secret);
        $ch = curl_init($url);
        if ($ch === false) {
            return [
                'ok' => false,
                'http_code' => 0,
                'resposta' => 'Extensão cURL indisponível neste servidor PHP.',
            ];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => 2500,
            CURLOPT_CONNECTTIMEOUT_MS => 1500,
            CURLOPT_NOSIGNAL => 1,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Golden-Token: ' . $secret,
                'X-Golden-Signature: sha256=' . $signature,
            ],
        ]);

        $resposta = (string) curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        curl_close($ch);

        return [
            'ok' => $httpCode >= 200 && $httpCode < 300,
            'http_code' => $httpCode,
            'resposta' => $resposta !== '' ? $resposta : $erro,
        ];
    }
}

if (! function_exists('golden_classificar_gateway_local')) {
    function golden_classificar_gateway_local(string $modulo, string $nome): string
    {
        $lower = strtolower($modulo . ' ' . $nome);
        if (strpos($lower, 'pix') !== false) {
            return 'pix';
        }
        if (
            strpos($lower, 'boleto') !== false
            || strpos($lower, 'efi') !== false
            || strpos($lower, 'gerencianet') !== false
            || strpos($lower, 'asaas') !== false
            || strpos($lower, 'inter') !== false
            || strpos($lower, 'cora') !== false
        ) {
            return 'boleto_pix';
        }
        if (
            strpos($lower, 'card') !== false
            || strpos($lower, 'cartao') !== false
            || strpos($lower, 'stripe') !== false
            || strpos($lower, 'mercadopago') !== false
            || strpos($lower, 'pagseguro') !== false
            || strpos($lower, 'cielo') !== false
            || strpos($lower, 'rede') !== false
        ) {
            return 'cartao';
        }
        if (strpos($lower, 'bank') !== false || strpos($lower, 'transfer') !== false) {
            return 'transferencia';
        }

        return 'gateway';
    }
}

if (! function_exists('golden_extrair_gateways_ativos')) {
    function golden_extrair_gateways_ativos(): array
    {
        try {
            $rows = Capsule::table('tblpaymentgateways')
                ->select('gateway', 'setting', 'value', 'order')
                ->get();

            $mapa = [];
            foreach ($rows as $row) {
                $slug = trim((string) ($row->gateway ?? ''));
                $setting = trim((string) ($row->setting ?? ''));
                if ($slug === '' || $setting === '') {
                    continue;
                }
                if (! isset($mapa[$slug])) {
                    $mapa[$slug] = [
                        'modulo' => $slug,
                        'nome' => $slug,
                        'visivel' => true,
                        'ordem' => (int) ($row->order ?? 0),
                        'configuracoes_publicas' => [],
                    ];
                }
                if ($setting === 'name') {
                    $mapa[$slug]['nome'] = trim((string) $row->value) ?: $slug;
                } elseif ($setting === 'visible') {
                    $val = strtolower(trim((string) $row->value));
                    $mapa[$slug]['visivel'] = ($val === 'on' || $val === '1' || $val === 'true');
                } elseif ($setting === 'type' || $setting === 'convertto') {
                    $mapa[$slug]['configuracoes_publicas'][$setting] = (string) $row->value;
                }
            }

            $lista = [];
            foreach ($mapa as $item) {
                $item['tipo'] = golden_classificar_gateway_local($item['modulo'], $item['nome']);
                $lista[] = $item;
            }

            usort($lista, static function (array $a, array $b): int {
                return ($a['ordem'] ?? 0) <=> ($b['ordem'] ?? 0);
            });

            return $lista;
        } catch (\Throwable $e) {
            return [];
        }
    }
}

if (! function_exists('golden_carregar_campos_cliente')) {
    function golden_carregar_campos_cliente(int $clientId): array
    {
        $resultado = [
            'documento' => '',
            'nascimento' => '',
            'plataforma' => '',
            'usuario_plataforma' => '',
            'placas' => '',
            'segmento' => '',
            'brutos' => [],
            'rotulos' => [],
        ];

        try {
            $rows = Capsule::table('tblcustomfieldsvalues as v')
                ->join('tblcustomfields as cf', 'cf.id', '=', 'v.fieldid')
                ->where('cf.type', 'client')
                ->where('v.relid', $clientId)
                ->get(['cf.id', 'cf.fieldname', 'v.value']);

            foreach ($rows as $row) {
                $id = (int) $row->id;
                $valor = trim((string) ($row->value ?? ''));
                $rotuloOriginal = trim((string) ($row->fieldname ?? ''));
                $nome = strtolower($rotuloOriginal);
                $resultado['brutos'][$id] = $valor;
                if ($rotuloOriginal !== '') {
                    $resultado['rotulos'][$rotuloOriginal] = $valor;
                }

                if ($valor === '') {
                    continue;
                }

                if ($resultado['documento'] === '' && (strpos($nome, 'cpf') !== false || strpos($nome, 'cnpj') !== false || strpos($nome, 'doc') !== false)) {
                    $resultado['documento'] = $valor;
                } elseif ($resultado['nascimento'] === '' && (strpos($nome, 'nasc') !== false || strpos($nome, 'birth') !== false || strpos($nome, 'anivers') !== false)) {
                    $resultado['nascimento'] = $valor;
                } elseif ($resultado['plataforma'] === '' && (strpos($nome, 'servidor') !== false || strpos($nome, 'plataforma') !== false)) {
                    $resultado['plataforma'] = $valor;
                } elseif ($resultado['usuario_plataforma'] === '' && (strpos($nome, 'usuario') !== false || strpos($nome, 'usuário') !== false || strpos($nome, 'login') !== false)) {
                    $resultado['usuario_plataforma'] = $valor;
                } elseif ($resultado['placas'] === '' && strpos($nome, 'placa') !== false) {
                    $resultado['placas'] = $valor;
                } elseif ($resultado['segmento'] === '' && (strpos($nome, 'segmento') !== false || strpos($nome, 'ramo') !== false)) {
                    $resultado['segmento'] = $valor;
                }
            }
        } catch (\Throwable $e) {
            // Preserva execução segura
        }

        return $resultado;
    }
}

if (! function_exists('golden_montar_payload_cliente')) {
    function golden_montar_payload_cliente(int $clientId): array
    {
        $cliente = Capsule::table('tblclients')->where('id', $clientId)->first();
        if (! $cliente) {
            return [];
        }

        $campos = golden_carregar_campos_cliente($clientId);
        $documento = $campos['documento'] !== ''
            ? $campos['documento']
            : trim((string) ($cliente->tax_id ?? ''));

        $endereco = trim(implode(' - ', array_filter([
            trim((string) ($cliente->address1 ?? '')),
            trim((string) ($cliente->address2 ?? '')),
        ])));

        $grupoNome = '';
        if ((int) ($cliente->groupid ?? 0) > 0) {
            try {
                $grupoNome = (string) Capsule::table('tblclientgroups')
                    ->where('id', (int) $cliente->groupid)
                    ->value('groupname');
            } catch (\Throwable $e) {
                $grupoNome = '';
            }
        }

        $contatos = [];
        try {
            $rowsContatos = Capsule::table('tblcontacts')
                ->where('userid', $clientId)
                ->orderBy('id')
                ->limit(25)
                ->get(['id', 'firstname', 'lastname', 'companyname', 'email', 'phonenumber', 'tax_id', 'address1', 'city', 'state', 'postcode']);

            foreach ($rowsContatos as $c) {
                $contatos[] = [
                    'id' => (int) $c->id,
                    'nome' => trim(((string) $c->firstname) . ' ' . ((string) $c->lastname)),
                    'empresa' => trim((string) ($c->companyname ?? '')),
                    'email' => strtolower(trim((string) ($c->email ?? ''))),
                    'telefone' => trim((string) ($c->phonenumber ?? '')),
                    'documento' => trim((string) ($c->tax_id ?? '')),
                    'endereco' => trim((string) ($c->address1 ?? '')),
                    'cidade' => trim((string) ($c->city ?? '')),
                    'uf' => strtoupper(trim((string) ($c->state ?? ''))),
                    'cep' => trim((string) ($c->postcode ?? '')),
                ];
            }
        } catch (\Throwable $e) {
            $contatos = [];
        }

        return [
            'id' => (int) $cliente->id,
            'whmcs_id' => (int) $cliente->id,
            'nome' => trim(((string) $cliente->firstname) . ' ' . ((string) $cliente->lastname)),
            'empresa' => trim((string) ($cliente->companyname ?? '')),
            'email' => strtolower(trim((string) ($cliente->email ?? ''))),
            'telefone' => trim((string) ($cliente->phonenumber ?? '')),
            'documento' => $documento,
            'nascimento' => $campos['nascimento'],
            'endereco' => $endereco,
            'cidade' => trim((string) ($cliente->city ?? '')),
            'uf' => strtoupper(trim((string) ($cliente->state ?? ''))),
            'cep' => trim((string) ($cliente->postcode ?? '')),
            'pais' => strtoupper(trim((string) ($cliente->country ?? 'BR'))),
            'status' => (string) ($cliente->status ?? 'Active'),
            'grupo' => $grupoNome,
            'observacoes' => trim((string) ($cliente->notes ?? '')),
            'plataforma' => $campos['plataforma'],
            'usuario_plataforma' => $campos['usuario_plataforma'],
            'placas' => $campos['placas'],
            'segmento' => $campos['segmento'],
            'customfields' => $campos['brutos'],
            'campos_rotulos' => $campos['rotulos'],
            'contatos' => $contatos,
        ];
    }
}

if (! function_exists('golden_montar_payload_servico')) {
    function golden_montar_payload_servico(int $serviceId): array
    {
        $servico = Capsule::table('tblhosting')->where('id', $serviceId)->first();
        if (! $servico) {
            return [];
        }

        $produto = Capsule::table('tblproducts as p')
            ->leftJoin('tblproductgroups as g', 'g.id', '=', 'p.gid')
            ->where('p.id', (int) $servico->packageid)
            ->first(['p.id', 'p.name as produto_nome', 'g.name as grupo_nome']);

        $campos = [];
        try {
            $rows = Capsule::table('tblcustomfieldsvalues as v')
                ->join('tblcustomfields as cf', 'cf.id', '=', 'v.fieldid')
                ->where('cf.type', 'product')
                ->where('v.relid', $serviceId)
                ->get(['cf.fieldname', 'cf.fieldtype', 'v.value']);

            foreach ($rows as $row) {
                $nome = trim((string) ($row->fieldname ?? ''));
                $tipo = strtolower(trim((string) ($row->fieldtype ?? '')));
                $nomeLower = strtolower($nome);
                if ($nome === '' || $tipo === 'password' || strpos($nomeLower, 'senha') !== false || strpos($nomeLower, 'password') !== false) {
                    continue;
                }
                $campos[$nome] = trim((string) ($row->value ?? ''));
            }
        } catch (\Throwable $e) {
            $campos = [];
        }

        return [
            'whmcs_service_id' => (int) $servico->id,
            'whmcs_client_id' => (int) $servico->userid,
            'whmcs_order_id' => (int) ($servico->orderid ?? 0) ?: null,
            'produto_id' => (int) ($servico->packageid ?? 0) ?: null,
            'produto_nome' => (string) ($produto->produto_nome ?? ('Plano #' . (int) $servico->packageid)),
            'grupo_nome' => (string) ($produto->grupo_nome ?? ''),
            'dominio_placa' => trim((string) ($servico->domain ?? '')),
            'ip_dedicado' => trim((string) ($servico->dedicatedip ?? '')),
            'ciclo' => trim((string) ($servico->billingcycle ?? '')),
            'status' => trim((string) ($servico->domainstatus ?? 'Active')),
            'valor_recorrente' => (string) ($servico->amount ?? '0.00'),
            'valor_adesao' => (string) ($servico->firstpaymentamount ?? '0.00'),
            'proximo_vencimento_em' => (string) ($servico->nextduedate ?? ''),
            'data_registro_em' => (string) ($servico->regdate ?? ''),
            'gateway_modulo' => trim((string) ($servico->paymentmethod ?? '')),
            'campos_personalizados' => $campos,
            'notas' => trim((string) ($servico->notes ?? '')),
        ];
    }
}

if (! function_exists('golden_extrair_dados_gateway_fatura')) {
    function golden_extrair_dados_gateway_fatura(int $invoiceId): array
    {
        $invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)->first();
        if (! $invoice) {
            return [];
        }

        $modulo = (string) ($invoice->paymentmethod ?? '');
        $displayName = (string) Capsule::table('tblpaymentgateways')
            ->where('gateway', $modulo)
            ->where('setting', 'name')
            ->value('value');

        if ($displayName === '') {
            $displayName = $modulo !== '' ? $modulo : 'Gateway WHMCS';
        }

        $systemUrl = rtrim((string) Capsule::table('tblconfiguration')->where('setting', 'SystemURL')->value('value'), '/');
        $checkoutUrl = $systemUrl !== '' ? $systemUrl . '/viewinvoice.php?id=' . $invoiceId : '';

        $notes = (string) ($invoice->notes ?? '');
        $pix = '';
        $linha = '';
        $barras = '';
        $nossoNumero = '';

        $extrairCamposDeTexto = static function (string $blob) use (&$pix, &$linha, &$barras, &$nossoNumero, &$checkoutUrl): void {
            if ($pix === '' && preg_match('/(000201[0-9A-Za-z\.\/\-\+\=\*\s]{25,450})/', $blob, $mPix) === 1) {
                $pix = preg_replace('/\s+/', '', $mPix[1]) ?? '';
            }
            if ($pix === '' && preg_match('/"(?:qrcode|emv|pix_code|pixCopiaECola|payload)"\s*:\s*"(000201[^"]{25,450})"/i', $blob, $mJsonPix) === 1) {
                $pix = trim($mJsonPix[1]);
            }
            if ($linha === '' && preg_match('/(\d{5}[\.\s]?\d{5}\s*\d{5}[\.\s]?\d{6}\s*\d{5}[\.\s]?\d{6}\s*\d\s*\d{14})/', $blob, $mLinha) === 1) {
                $linha = trim(preg_replace('/\s+/', ' ', $mLinha[1]) ?? '');
            }
            if ($linha === '' && preg_match('/"(?:digitableLine|linhaDigitavel|linha_digitavel|identificationField)"\s*:\s*"([0-9\.\s]{44,60})"/i', $blob, $mJsonLin) === 1) {
                $linha = trim(preg_replace('/\s+/', ' ', $mJsonLin[1]) ?? '');
            }
            if ($barras === '' && preg_match('/"(?:barCode|barcode|codigoBarras|codigo_barras)"\s*:\s*"([0-9]{44})"/i', $blob, $mBar) === 1) {
                $barras = $mBar[1];
            }
            if ($nossoNumero === '' && preg_match('/nosso[_\s-]*numero["\':=\s]+([0-9A-Za-z\-]{5,32})/i', $blob, $mNn) === 1) {
                $nossoNumero = $mNn[1];
            }
            if (preg_match('/"(?:invoiceUrl|paymentLink|bankSlipUrl|ticket_url)"\s*:\s*"(https?:\/\/[^"]+)"/i', $blob, $mUrl) === 1) {
                $candidateUrl = str_replace('\\/', '/', $mUrl[1]);
                if (filter_var($candidateUrl, FILTER_VALIDATE_URL)) {
                    $checkoutUrl = $candidateUrl;
                }
            }
        };

        $extrairCamposDeTexto($notes);

        try {
            $logs = Capsule::table('tblgatewaylog')
                ->where(function ($query) use ($invoiceId): void {
                    $query->where('data', 'like', '%' . $invoiceId . '%')
                        ->orWhere('result', 'like', '%' . $invoiceId . '%');
                })
                ->orderByDesc('id')
                ->limit(8)
                ->get(['data', 'result']);

            foreach ($logs as $log) {
                $blob = (string) $log->data . "\n" . (string) $log->result;
                $extrairCamposDeTexto($blob);
            }
        } catch (\Throwable $e) {
            // Log opcional
        }

        $itens = [];
        try {
            $rowsItens = Capsule::table('tblinvoiceitems')
                ->where('invoiceid', $invoiceId)
                ->orderBy('id')
                ->get(['id', 'type', 'relid', 'description', 'amount', 'taxed']);

            foreach ($rowsItens as $it) {
                $itens[] = [
                    'id' => (int) $it->id,
                    'tipo' => (string) ($it->type ?? ''),
                    'relid' => (int) ($it->relid ?? 0),
                    'descricao' => trim((string) ($it->description ?? '')),
                    'valor' => (string) ($it->amount ?? '0.00'),
                    'tributavel' => (int) ($it->taxed ?? 0) === 1,
                ];
            }
        } catch (\Throwable $e) {
            $itens = [];
        }

        $transacoes = [];
        $saldoCalculado = null;
        try {
            $rowsTx = Capsule::table('tblaccounts')
                ->where('invoiceid', $invoiceId)
                ->orderByDesc('id')
                ->get(['id', 'transid', 'date', 'gateway', 'description', 'amountin', 'amountout', 'fees']);

            $totalPago = 0.0;
            foreach ($rowsTx as $tx) {
                $in = (float) ($tx->amountin ?? 0);
                $out = (float) ($tx->amountout ?? 0);
                $totalPago += ($in - $out);
                $transacoes[] = [
                    'id' => (int) $tx->id,
                    'transid' => (string) ($tx->transid ?? ''),
                    'data' => (string) ($tx->date ?? ''),
                    'gateway' => (string) ($tx->gateway ?? ''),
                    'descricao' => (string) ($tx->description ?? ''),
                    'entrada' => (string) ($tx->amountin ?? '0.00'),
                    'saida' => (string) ($tx->amountout ?? '0.00'),
                ];
            }
            if ((string) ($invoice->status ?? '') === 'Paid') {
                $saldoCalculado = '0.00';
            } else {
                $saldoCalculado = number_format(max(0.0, ((float) $invoice->total) - $totalPago), 2, '.', '');
            }
        } catch (\Throwable $e) {
            $transacoes = [];
        }

        $gatewayType = golden_classificar_gateway_local($modulo, $displayName);

        return [
            'invoice_id' => $invoiceId,
            'whmcs_invoice_id' => $invoiceId,
            'invoicenum' => (string) ($invoice->invoicenum ?: $invoiceId),
            'userid' => (int) $invoice->userid,
            'whmcs_client_id' => (int) $invoice->userid,
            'status' => (string) $invoice->status,
            'subtotal' => (string) ($invoice->subtotal ?? $invoice->total ?? '0.00'),
            'tax' => (string) ($invoice->tax ?? '0.00'),
            'tax2' => (string) ($invoice->tax2 ?? '0.00'),
            'credit' => (string) ($invoice->credit ?? '0.00'),
            'total' => (string) ($invoice->total ?? '0.00'),
            'balance' => $saldoCalculado ?? (string) ($invoice->total ?? '0.00'),
            'date' => (string) $invoice->date,
            'duedate' => (string) $invoice->duedate,
            'datepaid' => (string) ($invoice->datepaid ?? ''),
            'gateway_module' => $modulo,
            'gateway_display_name' => $displayName,
            'gateway_type' => $gatewayType,
            'pix_copia_cola' => $pix,
            'linha_digitavel' => $linha,
            'codigo_barras' => $barras,
            'nosso_numero' => $nossoNumero,
            'checkout_url' => $checkoutUrl,
            'notes' => $notes,
            'itens' => $itens,
            'transacoes' => $transacoes,
        ];
    }
}

if (! function_exists('golden_rastreamento_output')) {
    function golden_rastreamento_output(array $vars): void
    {
        $webhookUrl = htmlspecialchars((string) ($vars['webhook_url'] ?? ''), ENT_QUOTES, 'UTF-8');
        $painelUrl = htmlspecialchars((string) ($vars['painel_url'] ?? ''), ENT_QUOTES, 'UTF-8');
        $moduleLink = htmlspecialchars((string) ($vars['modulelink'] ?? ''), ENT_QUOTES, 'UTF-8');

        $acao = (string) ($_POST['golden_acao'] ?? '');
        $offset = max(0, (int) ($_POST['offset'] ?? 0));
        $limit = 100;
        $toastTipo = '';
        $toastMensagem = '';
        $proximoFormHtml = '';

        $gatewaysLista = golden_extrair_gateways_ativos();
        $totalClientes = (int) Capsule::table('tblclients')->count();
        $totalServicos = (int) Capsule::table('tblhosting')->count();
        $totalFaturas = (int) Capsule::table('tblinvoices')->count();

        if ($acao === '') {
            $autoPing = golden_enviar_webhook_assinado('WebhookPing', [
                'whmcs_php' => PHP_VERSION,
                'origem' => 'whmcs_addon_open',
                'gateways' => $gatewaysLista,
                'totais' => [
                    'clientes' => $totalClientes,
                    'servicos' => $totalServicos,
                    'faturas' => $totalFaturas,
                ],
            ]);
            $conectadoAgora = $autoPing['ok'];
        } else {
            $conectadoAgora = true;
        }

        if ($acao === 'ping') {
            $res = golden_enviar_webhook_assinado('WebhookPing', [
                'whmcs_php' => PHP_VERSION,
                'origem' => 'whmcs_addon_admin',
                'gateways' => $gatewaysLista,
                'totais' => [
                    'clientes' => $totalClientes,
                    'servicos' => $totalServicos,
                    'faturas' => $totalFaturas,
                ],
            ]);
            if ($res['ok']) {
                $toastTipo = 'success';
                $toastMensagem = 'Webhook & Gateways sincronizados! Painel respondeu HTTP ' . (int) $res['http_code'] . '.';
            } else {
                $toastTipo = 'error';
                $toastMensagem = 'Falha ao pingar painel Golden (HTTP ' . (int) $res['http_code'] . '): ' . $res['resposta'];
            }
        } elseif ($acao === 'sync_gateways') {
            $res = golden_enviar_webhook_assinado('GatewaySync', ['gateways' => $gatewaysLista]);
            $toastTipo = $res['ok'] ? 'success' : 'error';
            $toastMensagem = $res['ok']
                ? count($gatewaysLista) . ' gateway(s) sincronizado(s) com o painel Golden.'
                : 'Erro ao sincronizar gateways: ' . $res['resposta'];
        } elseif ($acao === 'sync_lote' || $acao === 'sync_clientes') {
            $ids = Capsule::table('tblclients')->orderBy('id')->offset($offset)->limit($limit)->pluck('id');
            $lote = [];
            foreach ($ids as $cid) {
                $p = golden_montar_payload_cliente((int) $cid);
                if ($p !== []) {
                    $lote[] = $p;
                }
            }
            $res = golden_enviar_webhook_assinado('CustomerBulkSync', [
                'total_whmcs' => $totalClientes,
                'offset' => $offset,
                'clientes' => $lote,
            ]);
            $prox = $offset + count($lote);
            $proximoFormHtml = $prox < $totalClientes
                ? '<form method="post" action="' . $moduleLink . '" style="display:inline;"><input type="hidden" name="golden_acao" value="sync_clientes"><input type="hidden" name="offset" value="' . $prox . '"><button type="submit" class="ct-btn ct-btn-gold">Continuar Lote Clientes (' . $prox . '/' . $totalClientes . ')</button></form>'
                : '';
            $toastTipo = $res['ok'] ? 'success' : 'error';
            $toastMensagem = $res['ok']
                ? 'Clientes sincronizados: ' . count($lote) . ' ficha(s).' . ($prox >= $totalClientes ? ' Base completa!' : '')
                : 'Erro no lote de clientes: ' . $res['resposta'];
        } elseif ($acao === 'sync_servicos') {
            $ids = Capsule::table('tblhosting')->orderBy('id')->offset($offset)->limit($limit)->pluck('id');
            $lote = [];
            foreach ($ids as $sid) {
                $s = golden_montar_payload_servico((int) $sid);
                if ($s !== []) {
                    $lote[] = $s;
                }
            }
            $res = golden_enviar_webhook_assinado('ServiceBulkSync', [
                'total_whmcs' => $totalServicos,
                'offset' => $offset,
                'servicos' => $lote,
            ]);
            $prox = $offset + count($lote);
            $proximoFormHtml = $prox < $totalServicos
                ? '<form method="post" action="' . $moduleLink . '" style="display:inline;"><input type="hidden" name="golden_acao" value="sync_servicos"><input type="hidden" name="offset" value="' . $prox . '"><button type="submit" class="ct-btn ct-btn-gold">Continuar Lote Serviços (' . $prox . '/' . $totalServicos . ')</button></form>'
                : '';
            $toastTipo = $res['ok'] ? 'success' : 'error';
            $toastMensagem = $res['ok']
                ? 'Serviços sincronizados: ' . count($lote) . ' serviço(s).' . ($prox >= $totalServicos ? ' Base completa!' : '')
                : 'Erro no lote de serviços: ' . $res['resposta'];
        } elseif ($acao === 'sync_faturas') {
            $ids = Capsule::table('tblinvoices')->orderByDesc('id')->offset($offset)->limit($limit)->pluck('id');
            $lote = [];
            foreach ($ids as $iid) {
                $f = golden_extrair_dados_gateway_fatura((int) $iid);
                if ($f !== []) {
                    $lote[] = $f;
                }
            }
            $res = golden_enviar_webhook_assinado('InvoiceBulkSync', [
                'total_whmcs' => $totalFaturas,
                'offset' => $offset,
                'faturas' => $lote,
            ]);
            $prox = $offset + count($lote);
            $proximoFormHtml = $prox < $totalFaturas
                ? '<form method="post" action="' . $moduleLink . '" style="display:inline;"><input type="hidden" name="golden_acao" value="sync_faturas"><input type="hidden" name="offset" value="' . $prox . '"><button type="submit" class="ct-btn ct-btn-gold">Continuar Lote Faturas (' . $prox . '/' . $totalFaturas . ')</button></form>'
                : '';
            $toastTipo = $res['ok'] ? 'success' : 'error';
            $toastMensagem = $res['ok']
                ? 'Faturas sincronizadas: ' . count($lote) . ' fatura(s).' . ($prox >= $totalFaturas ? ' Base completa!' : '')
                : 'Erro no lote de faturas: ' . $res['resposta'];
        } elseif ($acao === 'sync_tudo') {
            $resGw = golden_enviar_webhook_assinado('GatewaySync', ['gateways' => $gatewaysLista]);

            $cIds = Capsule::table('tblclients')->orderBy('id')->limit(50)->pluck('id');
            $cLote = [];
            foreach ($cIds as $cid) {
                $p = golden_montar_payload_cliente((int) $cid);
                if ($p !== []) {
                    $cLote[] = $p;
                }
            }
            $resCli = golden_enviar_webhook_assinado('CustomerBulkSync', ['total_whmcs' => $totalClientes, 'offset' => 0, 'clientes' => $cLote]);

            $sIds = Capsule::table('tblhosting')->orderBy('id')->limit(50)->pluck('id');
            $sLote = [];
            foreach ($sIds as $sid) {
                $p = golden_montar_payload_servico((int) $sid);
                if ($p !== []) {
                    $sLote[] = $p;
                }
            }
            $resSrv = golden_enviar_webhook_assinado('ServiceBulkSync', ['total_whmcs' => $totalServicos, 'offset' => 0, 'servicos' => $sLote]);

            $fIds = Capsule::table('tblinvoices')->orderByDesc('id')->limit(50)->pluck('id');
            $fLote = [];
            foreach ($fIds as $iid) {
                $p = golden_extrair_dados_gateway_fatura((int) $iid);
                if ($p !== []) {
                    $fLote[] = $p;
                }
            }
            $resFat = golden_enviar_webhook_assinado('InvoiceBulkSync', ['total_whmcs' => $totalFaturas, 'offset' => 0, 'faturas' => $fLote]);

            $tudoOk = $resGw['ok'] && $resCli['ok'] && $resSrv['ok'] && $resFat['ok'];
            $toastTipo = $tudoOk ? 'success' : 'error';
            $toastMensagem = 'Sincronização inicial: ' . count($gatewaysLista) . ' gateways, ' . count($cLote) . ' clientes, ' . count($sLote) . ' serviços e ' . count($fLote) . ' faturas enviados.';
        }

        $campos = Capsule::table('tblcustomfields')
            ->orderBy('type')
            ->orderBy('id')
            ->get(['id', 'type', 'fieldname', 'fieldtype']);

        echo '<div style="padding:16px;background:#fff;border:1px solid #d9dee4;border-radius:6px;">';
        echo '<h2 style="margin-top:0;">Golden Rastreamento — Conexão Total v3.1.0 (WHMCS 8.8+)</h2>';
        echo $feedback;
        echo '<p><strong>Webhook URL:</strong> <code>' . $webhookUrl . '</code> &nbsp;|&nbsp; <strong>Painel:</strong> <code>' . $painelUrl . '</code></p>';
        echo '<p><strong>Totais no WHMCS:</strong> ' . $totalClientes . ' clientes &nbsp;·&nbsp; ' . $totalServicos . ' serviços &nbsp;·&nbsp; ' . $totalFaturas . ' faturas &nbsp;·&nbsp; ' . count($gatewaysLista) . ' gateways</p>';

        echo '<div style="margin:14px 0;display:flex;gap:8px;flex-wrap:wrap;">';
        $cssPath = __DIR__ . '/assets/conexao-total.css';
        if (file_exists($cssPath)) {
            echo '<style>' . file_get_contents($cssPath) . '</style>';
        }

        echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">';
        echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>';
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>';

        echo '<div class="ct-wrap">';
        echo '<div class="ct-header">';
        echo '<div class="ct-brand">';
        echo '<span class="ct-badge">v3.1.0</span>';
        echo '<div><h2 class="ct-title">CONEXAO TOTAL</h2><p class="ct-sub">WHMCS 8.8+ ↔ Golden Rastreamento · Sincronização Bidirecional em Tempo Real</p></div>';
        echo '</div>';
        echo '<div class="ct-status-pill ' . ($conectadoAgora ? 'ct-ok' : 'ct-warn') . '">' . ($conectadoAgora ? '● Conectado ao Painel' : '● Verificar Webhook') . '</div>';
        echo '</div>';

        echo '<div class="ct-kpis">';
        echo '<div class="ct-kpi"><span class="ct-kpi-label">Clientes</span><strong class="ct-kpi-val">' . $totalClientes . '</strong></div>';
        echo '<div class="ct-kpi"><span class="ct-kpi-label">Serviços / Veículos</span><strong class="ct-kpi-val">' . $totalServicos . '</strong></div>';
        echo '<div class="ct-kpi"><span class="ct-kpi-label">Faturas</span><strong class="ct-kpi-val">' . $totalFaturas . '</strong></div>';
        echo '<div class="ct-kpi"><span class="ct-kpi-label">Gateways</span><strong class="ct-kpi-val">' . count($gatewaysLista) . '</strong></div>';
        echo '</div>';

        echo '<div class="ct-card">';
        echo '<div class="ct-meta"><span><strong>Webhook:</strong> <code>' . $webhookUrl . '</code></span><span><strong>Painel:</strong> <code>' . $painelUrl . '</code></span></div>';
        echo '<div class="ct-actions">';
        echo '<form method="post" action="' . $moduleLink . '"><input type="hidden" name="golden_acao" value="ping"><button type="submit" class="ct-btn ct-btn-ghost"><i class="fas fa-bolt"></i> Testar Webhook (Ping + Gateways)</button></form>';
        echo '<form method="post" action="' . $moduleLink . '" data-ct-confirm="Sincronizar gateways e lotes iniciais de clientes, serviços e faturas agora?"><input type="hidden" name="golden_acao" value="sync_tudo"><button type="submit" class="ct-btn ct-btn-gold"><i class="fas fa-rotate"></i> Sincronizar Tudo Agora</button></form>';
        echo '<form method="post" action="' . $moduleLink . '"><input type="hidden" name="golden_acao" value="sync_gateways"><button type="submit" class="ct-btn ct-btn-ghost"><i class="fas fa-credit-card"></i> Gateways (' . count($gatewaysLista) . ')</button></form>';
        echo '<form method="post" action="' . $moduleLink . '" data-ct-confirm="Enviar lote de até 100 clientes para o painel Golden?"><input type="hidden" name="golden_acao" value="sync_clientes"><input type="hidden" name="offset" value="0"><button type="submit" class="ct-btn ct-btn-primary"><i class="fas fa-users"></i> Clientes (Lotes de 100)</button></form>';
        echo '<form method="post" action="' . $moduleLink . '" data-ct-confirm="Enviar lote de até 100 serviços para o painel Golden?"><input type="hidden" name="golden_acao" value="sync_servicos"><input type="hidden" name="offset" value="0"><button type="submit" class="ct-btn ct-btn-primary"><i class="fas fa-satellite-dish"></i> Serviços (Lotes de 100)</button></form>';
        echo '<form method="post" action="' . $moduleLink . '" data-ct-confirm="Enviar lote de até 100 faturas para o painel Golden?"><input type="hidden" name="golden_acao" value="sync_faturas"><input type="hidden" name="offset" value="0"><button type="submit" class="ct-btn ct-btn-primary"><i class="fas fa-file-invoice-dollar"></i> Faturas (Lotes de 100)</button></form>';
        if ($proximoFormHtml !== '') {
            echo $proximoFormHtml;
        }
        echo '</div>';
        echo '</div>';

        echo '<div class="ct-card">';
        echo '<h4 class="ct-card-title">Gateways de Pagamento (' . count($gatewaysLista) . ')</h4>';
        echo '<div class="ct-table-wrap"><table class="ct-table"><thead><tr><th>Módulo</th><th>Nome</th><th>Tipo</th><th>Visível</th></tr></thead><tbody>';
        foreach ($gatewaysLista as $gw) {
            echo '<tr><td><code>' . htmlspecialchars($gw['modulo'], ENT_QUOTES, 'UTF-8') . '</code></td><td>' . htmlspecialchars($gw['nome'], ENT_QUOTES, 'UTF-8') . '</td><td><span class="ct-tag">' . htmlspecialchars($gw['tipo'], ENT_QUOTES, 'UTF-8') . '</span></td><td>' . ($gw['visivel'] ? 'Sim' : 'Não') . '</td></tr>';
        }
        echo '</tbody></table></div></div>';

        echo '<div class="ct-card">';
        echo '<div class="ct-card-head">';
        echo '<h4 class="ct-card-title" style="margin:0;">Campos Personalizados (<code>tblcustomfields</code> · ' . count($campos) . ')</h4>';
        echo '<div class="ct-filters">';
        echo '<input type="search" id="ctCamposBusca" class="ct-input" placeholder="Filtrar campo por nome ou ID...">';
        echo '<select id="ctCamposEscopo" class="ct-input"><option value="">Todos os escopos</option><option value="client">Cliente (client)</option><option value="product">Produto/Serviço (product)</option></select>';
        echo '</div>';
        echo '</div>';
        echo '<div class="ct-table-wrap"><table class="ct-table" id="ctCamposTable"><thead><tr><th>ID</th><th>Escopo</th><th>Nome do Campo</th><th>Tipo</th></tr></thead><tbody>';
        foreach ($campos as $cp) {
            echo '<tr data-escopo="' . htmlspecialchars((string) $cp->type, ENT_QUOTES, 'UTF-8') . '" data-texto="' . htmlspecialchars(strtolower((string) $cp->id . ' ' . (string) $cp->fieldname), ENT_QUOTES, 'UTF-8') . '"><td><strong>' . (int) $cp->id . '</strong></td><td><span class="ct-tag">' . htmlspecialchars((string) $cp->type, ENT_QUOTES, 'UTF-8') . '</span></td><td>' . htmlspecialchars((string) $cp->fieldname, ENT_QUOTES, 'UTF-8') . '</td><td><code>' . htmlspecialchars((string) $cp->fieldtype, ENT_QUOTES, 'UTF-8') . '</code></td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<div class="ct-pager" id="ctCamposPager"></div>';
        echo '</div>';

        echo '<div class="ct-card">';
        echo '<h4 class="ct-card-title">Permissões da API Role no WHMCS 8.8+</h4>';
        echo '<p class="ct-api-list"><strong>Ações padrão (marcar na API Role):</strong> <code>GetClients</code>, <code>GetClientsDetails</code>, <code>AddClient</code>, <code>UpdateClient</code>, <code>GetClientsProducts</code>, <code>GetInvoices</code>, <code>GetInvoice</code>, <code>CreateInvoice</code>, <code>GetPaymentMethods</code>, <code>CreateSsoToken</code>, <code>SendEmail</code></p>';
        echo '<p class="ct-api-note"><strong>Nota sobre <code>goldengetinvoicepaymentdata</code>:</strong> no WHMCS 8.8+, arquivos customizados em <code>/includes/api/goldengetinvoicepaymentdata.php</code> não aparecem como checkbox na API Role — basta o arquivo estar na pasta <code>/includes/api/</code> para funcionar automaticamente.</p>';
        echo '</div>';

        $toastJson = json_encode(['tipo' => $toastTipo, 'mensagem' => $toastMensagem], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        echo '<script>
(function(){
  if (typeof toastr !== "undefined") {
    toastr.options = { closeButton: true, progressBar: true, positionClass: "toast-top-right", timeOut: 4500 };
    var t = ' . $toastJson . ';
    if (t && t.mensagem && typeof toastr[t.tipo] === "function") { toastr[t.tipo](t.mensagem); }
  }
  document.querySelectorAll("form[data-ct-confirm]").forEach(function(form){
    form.addEventListener("submit", function(e){
      if (form.dataset.ctOk === "1") return;
      e.preventDefault();
      var txt = form.getAttribute("data-ct-confirm");
      if (typeof Swal !== "undefined") {
        Swal.fire({
          title: "CONEXAO TOTAL",
          text: txt,
          icon: "question",
          showCancelButton: true,
          confirmButtonColor: "#d4a017",
          cancelButtonColor: "#64748b",
          confirmButtonText: "Sim, executar",
          cancelButtonText: "Cancelar"
        }).then(function(r){
          if (r.isConfirmed) { form.dataset.ctOk = "1"; form.submit(); }
        });
      }
    });
  });
  var rows = Array.prototype.slice.call(document.querySelectorAll("#ctCamposTable tbody tr"));
  var busca = document.getElementById("ctCamposBusca");
  var escopo = document.getElementById("ctCamposEscopo");
  var pager = document.getElementById("ctCamposPager");
  var page = 1, perPage = 10;
  function renderCampos(){
    var q = (busca ? busca.value : "").toLowerCase().trim();
    var sc = escopo ? escopo.value : "";
    var visiveis = rows.filter(function(r){
      var okQ = q === "" || (r.getAttribute("data-texto") || "").indexOf(q) !== -1;
      var okS = sc === "" || r.getAttribute("data-escopo") === sc;
      return okQ && okS;
    });
    var totalPages = Math.max(1, Math.ceil(visiveis.length / perPage));
    if (page > totalPages) page = totalPages;
    rows.forEach(function(r){ r.style.display = "none"; });
    visiveis.slice((page - 1) * perPage, page * perPage).forEach(function(r){ r.style.display = ""; });
    if (pager) {
      pager.innerHTML = "<span class=\"ct-pager-info\">Mostrando " + visiveis.length + " campo(s) · Página " + page + " de " + totalPages + "</span>"
        + "<div class=\"ct-pager-btns\">"
        + "<button type=\"button\" class=\"ct-btn ct-btn-ghost ct-btn-sm\" " + (page <= 1 ? "disabled" : "") + " data-pg=\"prev\">Anterior</button>"
        + "<button type=\"button\" class=\"ct-btn ct-btn-ghost ct-btn-sm\" " + (page >= totalPages ? "disabled" : "") + " data-pg=\"next\">Próxima</button>"
        + "</div>";
      pager.querySelectorAll("button[data-pg]").forEach(function(b){
        b.addEventListener("click", function(){
          page += b.getAttribute("data-pg") === "next" ? 1 : -1;
          renderCampos();
        });
      });
    }
  }
  if (busca) busca.addEventListener("input", function(){ page = 1; renderCampos(); });
  if (escopo) escopo.addEventListener("change", function(){ page = 1; renderCampos(); });
  renderCampos();
})();
</script>';

        echo '<div class="ct-footer">';
        echo '<div class="ct-dev">';
        echo '<img src="https://kdkhost.com.br/img/logo.png" alt="kdkhost.com.br" class="ct-dev-logo" onerror="this.style.display=\'none\'">';
        echo '<div><strong>Desenvolvido por Marcelo</strong> · <a href="https://kdkhost.com.br" target="_blank" rel="noopener">kdkhost.com.br</a> &nbsp;|&nbsp; <a href="https://ethestrategias.com.br" target="_blank" rel="noopener">Eth! Estratégias</a></div>';
        echo '</div>';
        echo '<span class="ct-ver">CONEXAO TOTAL v3.1.0</span>';
        echo '</div>';
        echo '</div>';
    }
}
PHP;

        return str_replace(
            ['__WEBHOOK_URL__', '__WEBHOOK_SECRET__', '__PAINEL_URL__'],
            [$webhookUrl, $segredo, $painelUrl],
            $template
        );
    }

    private function codigoCssAddon(): string
    {
        return <<<'CSS'
.ct-wrap{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Inter,Arial,sans-serif;color:#1e293b;width:100%;max-width:100%;box-sizing:border-box;margin:6px 0}
.ct-wrap *{box-sizing:border-box}
.ct-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;background:linear-gradient(135deg,#0f172a,#1e293b);color:#f8fafc;padding:20px 24px;border-radius:12px;margin-bottom:16px;box-shadow:0 8px 24px rgba(15,23,42,.15)}
.ct-brand{display:flex;align-items:center;gap:14px}
.ct-badge{background:#d4a017;color:#0f172a;font-weight:800;font-size:12px;padding:6px 10px;border-radius:8px;letter-spacing:.04em}
.ct-title{margin:0;font-size:20px;font-weight:800;letter-spacing:.03em;color:#fff}
.ct-sub{margin:2px 0 0;font-size:13px;color:#cbd5e1}
.ct-status-pill{font-size:12px;font-weight:700;padding:7px 14px;border-radius:999px;white-space:nowrap}
.ct-ok{background:rgba(16,185,129,.18);color:#6ee7b7;border:1px solid rgba(16,185,129,.35)}
.ct-warn{background:rgba(245,158,11,.18);color:#fcd34d;border:1px solid rgba(245,158,11,.35)}
.ct-feedback{margin-bottom:16px}
.ct-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}
.ct-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px;box-shadow:0 2px 6px rgba(15,23,42,.04)}
.ct-kpi-label{display:block;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#64748b;font-weight:600}
.ct-kpi-val{display:block;font-size:26px;font-weight:800;color:#0f172a;margin-top:4px}
.ct-card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px;margin-bottom:16px;box-shadow:0 2px 6px rgba(15,23,42,.04)}
.ct-card-title{margin:0 0 12px;font-size:15px;font-weight:700;color:#0f172a}
.ct-card-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.ct-filters{display:flex;gap:8px;flex-wrap:wrap}
.ct-input{border:1px solid #cbd5e1;border-radius:8px;padding:7px 11px;font-size:13px;background:#fff;color:#0f172a;min-width:190px}
.ct-pager{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:12px;padding-top:10px;border-top:1px solid #f1f5f9}
.ct-pager-info{font-size:12px;color:#64748b;font-weight:600}
.ct-pager-btns{display:flex;gap:6px}
.ct-btn-sm{padding:6px 12px;font-size:12px}
.ct-api-note{margin:8px 0 0;font-size:12px;color:#64748b}
.ct-meta{display:flex;flex-wrap:wrap;gap:16px;font-size:13px;color:#475569;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #f1f5f9}
.ct-actions{display:flex;flex-wrap:wrap;gap:8px}
.ct-actions form{margin:0}
.ct-btn{display:inline-flex;align-items:center;gap:6px;border-radius:8px;padding:9px 14px;font-size:13px;font-weight:600;cursor:pointer;border:1px solid transparent;transition:all .15s ease}
.ct-btn-gold{background:#d4a017;color:#0f172a}
.ct-btn-gold:hover{background:#b8860b;color:#fff}
.ct-btn-primary{background:#0f172a;color:#fff}
.ct-btn-primary:hover{background:#1e293b}
.ct-btn-ghost{background:#f8fafc;color:#1e293b;border-color:#cbd5e1}
.ct-btn-ghost:hover{background:#e2e8f0}
.ct-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.ct-table-wrap{overflow-x:auto}
.ct-table{width:100%;border-collapse:collapse;font-size:13px}
.ct-table th{text-align:left;padding:9px 10px;background:#f8fafc;color:#475569;font-weight:700;border-bottom:1px solid #e2e8f0}
.ct-table td{padding:9px 10px;border-bottom:1px solid #f1f5f9}
.ct-tag{display:inline-block;background:#ecfeff;color:#0e7490;font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;text-transform:uppercase}
.ct-api-list{margin:0;line-height:1.8;font-size:13px}
.ct-footer{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:14px 18px;font-size:13px;color:#475569}
.ct-dev{display:flex;align-items:center;gap:12px}
.ct-dev-logo{height:28px;width:auto;object-fit:contain}
.ct-dev a{color:#0f172a;font-weight:600;text-decoration:none}
.ct-dev a:hover{text-decoration:underline}
.ct-ver{font-weight:700;color:#64748b;font-size:12px}
@media(max-width:900px){.ct-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.ct-grid{grid-template-columns:1fr}}
@media(max-width:520px){.ct-kpis{grid-template-columns:1fr}.ct-actions{flex-direction:column}.ct-btn{width:100%;justify-content:center}}
CSS;
    }

    private function codigoHooksPhp(): string
    {
        return <<<'PHP'
<?php

/**
 * Hooks Oficiais: Golden Rastreamento — Conexão Total v3.1.0 para WHMCS 8.8+
 * Clientes, Dados Pessoais, Contatos, Serviços, Faturas, Gateways e Cron Diário.
 * Instalar em: /modules/addons/golden_rastreamento/hooks.php
 */

$_ctDirectCall = false;
if (! defined('WHMCS')) {
    $_ctDirectCall = true;
    $initPath = dirname(__DIR__, 2) . '/init.php';
    if (! file_exists($initPath)) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['result' => 'error', 'message' => 'WHMCS init.php not found']);
        exit;
    }
    require_once $initPath;

    $rawBody = (string) file_get_contents('php://input');
    $sigHeader = (string) ($_SERVER['HTTP_X_GOLDEN_SIGNATURE'] ?? '');
    $tsHeader = (string) ($_SERVER['HTTP_X_GOLDEN_TIMESTAMP'] ?? '');
    $tokenHeader = (string) ($_SERVER['HTTP_X_GOLDEN_TOKEN'] ?? '');
    $secret = (string) (\WHMCS\Database\Capsule::table('tbladdonmodules')
        ->where('module', 'golden_rastreamento')
        ->where('setting', 'webhook_secret')
        ->value('value') ?? '');
    if ($secret === '') {
        $secret = '__GOLDEN_DEFAULT_SECRET__';
    }

    $valid = false;
    if ($secret !== '') {
        if ($sigHeader !== '' && $tsHeader !== '' && abs(time() - (int) $tsHeader) <= 300) {
            $expected = 'sha256=' . hash_hmac('sha256', $tsHeader . '.' . $rawBody, $secret);
            $valid = hash_equals($expected, $sigHeader);
        } elseif ($tokenHeader !== '') {
            $valid = hash_equals($secret, $tokenHeader);
        }
    }

    if (! $valid) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['result' => 'error', 'message' => 'Invalid Golden signature']);
        exit;
    }

    if ($rawBody !== '') {
        $jsonInput = json_decode($rawBody, true);
        if (is_array($jsonInput)) {
            foreach ($jsonInput as $k => $v) {
                if (! isset($_POST[$k])) {
                    $_POST[$k] = $v;
                }
                if (! isset($_REQUEST[$k])) {
                    $_REQUEST[$k] = $v;
                }
            }
        }
    }
}

use WHMCS\Database\Capsule;

require_once __DIR__ . '/golden_rastreamento.php';

if (! function_exists('golden_rastreamento_disparar_webhook')) {
    function golden_rastreamento_disparar_webhook(string $evento, int $invoiceId): void
    {
        static $enviados = [];

        if ($invoiceId <= 0) {
            return;
        }

        if ($evento === 'InvoiceCreation') {
            $evento = 'InvoiceCreated';
        }

        $chave = $evento . ':' . $invoiceId;
        if (isset($enviados[$chave])) {
            return;
        }
        $enviados[$chave] = true;

        $cfg = golden_rastreamento_config_addon();
        if (trim((string) ($cfg['webhook_url'] ?? '')) === '' || trim((string) ($cfg['webhook_secret'] ?? '')) === '') {
            return;
        }

        $sincronizarFatura = ($cfg['sincronizar_faturas'] ?? 'on') === 'on';
        $dispararEmail = false;
        if ($evento === 'InvoiceCreated') {
            $dispararEmail = ($cfg['enviar_fatura_criada'] ?? '') === 'on';
        } elseif ($evento === 'InvoicePaymentReminder') {
            $dispararEmail = ($cfg['enviar_lembrete_vencimento'] ?? '') === 'on';
        } elseif ($evento === 'InvoicePaid') {
            $dispararEmail = ($cfg['enviar_pagamento_confirmado'] ?? '') === 'on';
        } elseif ($evento === 'InvoiceCancelled' || $evento === 'InvoiceRefunded') {
            $dispararEmail = ($cfg['enviar_fatura_cancelada'] ?? 'on') === 'on';
        }

        if (! $sincronizarFatura && ! $dispararEmail) {
            return;
        }

        $dadosFatura = golden_extrair_dados_gateway_fatura($invoiceId);
        if ($dadosFatura === []) {
            return;
        }

        $cliente = golden_montar_payload_cliente((int) $dadosFatura['userid']);

        golden_enviar_webhook_assinado($evento, [
            'invoiceid' => $invoiceId,
            'apenas_espelho' => ! $dispararEmail,
            'fatura' => $dadosFatura,
            'cliente' => $cliente !== [] ? $cliente : null,
        ]);
    }
}

if (! function_exists('golden_disparar_servico_webhook')) {
    function golden_disparar_servico_webhook(string $evento, int $serviceId, int $clientId = 0, int $orderId = 0): void
    {
        $cfg = golden_rastreamento_config_addon();
        if (($cfg['sincronizar_servicos'] ?? 'on') !== 'on') {
            return;
        }

        $servico = $serviceId > 0 ? golden_montar_payload_servico($serviceId) : [];
        if ($clientId <= 0 && isset($servico['whmcs_client_id'])) {
            $clientId = (int) $servico['whmcs_client_id'];
        }
        $cliente = $clientId > 0 ? golden_montar_payload_cliente($clientId) : [];

        golden_enviar_webhook_assinado($evento, [
            'serviceid' => $serviceId,
            'orderid' => $orderId,
            'whmcs_id' => $clientId,
            'servico' => $servico !== [] ? $servico : null,
            'cliente' => $cliente !== [] ? $cliente : null,
        ]);
    }
}

// --- Hooks de Faturas & Pagamentos ---
add_hook('InvoiceCreation', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceCreated', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoiceCreated', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceCreated', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoiceModified', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceModified', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('UpdateInvoiceTotal', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('UpdateInvoiceTotal', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoicePaymentReminder', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoicePaymentReminder', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('AddInvoicePayment', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('AddInvoicePayment', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoicePaid', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoicePaid', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoiceUnpaid', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceUnpaid', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoiceCancelled', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceCancelled', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoiceRefunded', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceRefunded', (int) ($vars['invoiceid'] ?? 0));
});

// --- Hooks de Clientes, Dados Pessoais & Contatos ---
add_hook('ClientAdd', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? 'on') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? $vars['client_id'] ?? 0);
    if ($userid > 0) {
        $cliente = golden_montar_payload_cliente($userid);
        if ($cliente !== []) {
            golden_enviar_webhook_assinado('ClientAdd', ['whmcs_id' => $userid, 'cliente' => $cliente]);
        }
    }
});

add_hook('ClientEdit', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? 'on') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? 0);
    if ($userid > 0) {
        $cliente = golden_montar_payload_cliente($userid);
        if ($cliente !== []) {
            golden_enviar_webhook_assinado('ClientEdit', ['whmcs_id' => $userid, 'cliente' => $cliente]);
        }
    }
});

add_hook('ClientDelete', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? 'on') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? 0);
    if ($userid > 0) {
        golden_enviar_webhook_assinado('ClientDelete', ['whmcs_id' => $userid]);
    }
});

add_hook('ContactAdd', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? 'on') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? 0);
    if ($userid > 0) {
        $cliente = golden_montar_payload_cliente($userid);
        if ($cliente !== []) {
            golden_enviar_webhook_assinado('ContactAdd', ['whmcs_id' => $userid, 'cliente' => $cliente]);
        }
    }
});

add_hook('ContactEdit', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? 'on') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? 0);
    if ($userid > 0) {
        $cliente = golden_montar_payload_cliente($userid);
        if ($cliente !== []) {
            golden_enviar_webhook_assinado('ContactEdit', ['whmcs_id' => $userid, 'cliente' => $cliente]);
        }
    }
});

add_hook('ContactDelete', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? 'on') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? 0);
    if ($userid > 0) {
        $cliente = golden_montar_payload_cliente($userid);
        if ($cliente !== []) {
            golden_enviar_webhook_assinado('ContactDelete', ['whmcs_id' => $userid, 'cliente' => $cliente]);
        }
    }
});

// --- Hooks de Pedidos & Serviços / Veículos / Chips ---
add_hook('AcceptOrder', 1, function (array $vars): void {
    $orderId = (int) ($vars['orderid'] ?? 0);
    if ($orderId <= 0) {
        return;
    }

    $userid = (int) Capsule::table('tblorders')->where('id', $orderId)->value('userid');
    $servicosIds = Capsule::table('tblhosting')->where('orderid', $orderId)->pluck('id');
    if (is_object($servicosIds) && method_exists($servicosIds, 'all')) {
        $servicosIds = $servicosIds->all();
    }

    if (empty($servicosIds)) {
        golden_disparar_servico_webhook('AcceptOrder', 0, $userid, $orderId);

        return;
    }

    foreach ($servicosIds as $sid) {
        golden_disparar_servico_webhook('AcceptOrder', (int) $sid, $userid, $orderId);
    }
});

add_hook('ServiceEdit', 1, function (array $vars): void {
    golden_disparar_servico_webhook(
        'ServiceEdit',
        (int) ($vars['serviceid'] ?? 0),
        (int) ($vars['userid'] ?? 0)
    );
});

add_hook('ServiceDelete', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_servicos'] ?? 'on') !== 'on') {
        return;
    }

    $serviceId = (int) ($vars['serviceid'] ?? 0);
    $userid = (int) ($vars['userid'] ?? 0);
    if ($serviceId > 0) {
        golden_enviar_webhook_assinado('ServiceDelete', ['serviceid' => $serviceId, 'whmcs_id' => $userid]);
    }
});

add_hook('AfterModuleCreate', 1, function (array $vars): void {
    $params = isset($vars['params']) && is_array($vars['params']) ? $vars['params'] : [];
    golden_disparar_servico_webhook('AfterModuleCreate', (int) ($params['serviceid'] ?? 0), (int) ($params['userid'] ?? 0));
});

add_hook('AfterModuleSuspend', 1, function (array $vars): void {
    $params = isset($vars['params']) && is_array($vars['params']) ? $vars['params'] : [];
    golden_disparar_servico_webhook('AfterModuleSuspend', (int) ($params['serviceid'] ?? 0), (int) ($params['userid'] ?? 0));
});

add_hook('AfterModuleUnsuspend', 1, function (array $vars): void {
    $params = isset($vars['params']) && is_array($vars['params']) ? $vars['params'] : [];
    golden_disparar_servico_webhook('AfterModuleUnsuspend', (int) ($params['serviceid'] ?? 0), (int) ($params['userid'] ?? 0));
});

add_hook('AfterModuleTerminate', 1, function (array $vars): void {
    $params = isset($vars['params']) && is_array($vars['params']) ? $vars['params'] : [];
    golden_disparar_servico_webhook('AfterModuleTerminate', (int) ($params['serviceid'] ?? 0), (int) ($params['userid'] ?? 0));
});

add_hook('AfterModuleChangePackage', 1, function (array $vars): void {
    $params = isset($vars['params']) && is_array($vars['params']) ? $vars['params'] : [];
    golden_disparar_servico_webhook('AfterModuleChangePackage', (int) ($params['serviceid'] ?? 0), (int) ($params['userid'] ?? 0));
});

add_hook('CancellationRequest', 1, function (array $vars): void {
    golden_disparar_servico_webhook(
        'CancellationRequest',
        (int) ($vars['relid'] ?? 0),
        (int) ($vars['userid'] ?? 0)
    );
});

// --- Cron Diário de Sincronização de Gateways ---
add_hook('DailyCronJob', 1, function (): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_gateways'] ?? 'on') === 'on') {
        golden_enviar_webhook_assinado('GatewaySync', [
            'gateways' => golden_extrair_gateways_ativos(),
        ]);
    }
});
PHP;
    }

    private function codigoApiCustomPhp(string $segredo = ''): string
    {
        $segredoEscapado = addslashes($segredo);

        return str_replace('__GOLDEN_DEFAULT_SECRET__', $segredoEscapado, <<<'PHP'
<?php

/**
 * Custom External API Endpoint: goldengetinvoicepaymentdata (v3.1.0)
 * Instalar em: /includes/api/goldengetinvoicepaymentdata.php no seu WHMCS 8.8+.
 */

$_ctDirectCall = false;
if (! defined('WHMCS')) {
    $_ctDirectCall = true;
    $initPath = dirname(__DIR__, 2) . '/init.php';
    if (! file_exists($initPath)) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['result' => 'error', 'message' => 'WHMCS init.php not found']);
        exit;
    }
    require_once $initPath;

    $rawBody = (string) file_get_contents('php://input');
    $sigHeader = (string) ($_SERVER['HTTP_X_GOLDEN_SIGNATURE'] ?? '');
    $tsHeader = (string) ($_SERVER['HTTP_X_GOLDEN_TIMESTAMP'] ?? '');
    $tokenHeader = (string) ($_SERVER['HTTP_X_GOLDEN_TOKEN'] ?? '');
    $secret = (string) (\WHMCS\Database\Capsule::table('tbladdonmodules')
        ->where('module', 'golden_rastreamento')
        ->where('setting', 'webhook_secret')
        ->value('value') ?? '');
    if ($secret === '') {
        $secret = '__GOLDEN_DEFAULT_SECRET__';
    }

    $valid = false;
    if ($secret !== '') {
        if ($sigHeader !== '' && $tsHeader !== '' && abs(time() - (int) $tsHeader) <= 300) {
            $expected = 'sha256=' . hash_hmac('sha256', $tsHeader . '.' . $rawBody, $secret);
            $valid = hash_equals($expected, $sigHeader);
        } elseif ($tokenHeader !== '') {
            $valid = hash_equals($secret, $tokenHeader);
        }
    }

    if (! $valid) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['result' => 'error', 'message' => 'Invalid Golden signature']);
        exit;
    }

    if ($rawBody !== '') {
        $jsonInput = json_decode($rawBody, true);
        if (is_array($jsonInput)) {
            foreach ($jsonInput as $k => $v) {
                if (! isset($_POST[$k])) {
                    $_POST[$k] = $v;
                }
                if (! isset($_REQUEST[$k])) {
                    $_REQUEST[$k] = $v;
                }
            }
        }
    }
}

use WHMCS\Database\Capsule;

$addonPath = dirname(__DIR__, 2) . '/modules/addons/golden_rastreamento/golden_rastreamento.php';
if (file_exists($addonPath)) {
    require_once $addonPath;
}

if (! empty($_POST['ping']) || ! empty($_REQUEST['ping'])) {
    $gatewaysLista = function_exists('golden_extrair_gateways_ativos')
        ? golden_extrair_gateways_ativos()
        : [];

    $agrupados = [];
    foreach ($gatewaysLista as $gw) {
        $agrupados[$gw['modulo']] = [
            'name' => $gw['nome'],
            'visible' => $gw['visivel'] ? 'on' : 'off',
        ];
    }

    $campos = Capsule::table('tblcustomfields')
        ->orderBy('type')
        ->orderBy('id')
        ->get(['id', 'type', 'fieldname', 'fieldtype'])
        ->map(static function ($row): array {
            return [
                'id' => (int) $row->id,
                'type' => (string) $row->type,
                'fieldname' => (string) $row->fieldname,
                'fieldtype' => (string) $row->fieldtype,
            ];
        })
        ->all();

    $apiresults = [
        'result' => 'success',
        'plugin' => 'golden_rastreamento',
        'version' => '3.1.0',
        'pong' => true,
        'whmcs_php' => PHP_VERSION,
        'gateways_count' => count($gatewaysLista),
        'gateways' => $agrupados,
        'gateways_lista' => $gatewaysLista,
        'custom_fields' => $campos,
        'totals' => [
            'clients' => (int) Capsule::table('tblclients')->count(),
            'services' => (int) Capsule::table('tblhosting')->count(),
            'invoices' => (int) Capsule::table('tblinvoices')->count(),
        ],
    ];

    return;
}

if (! empty($_POST['sync_gateways']) || ! empty($_REQUEST['sync_gateways'])) {
    $gatewaysLista = function_exists('golden_extrair_gateways_ativos')
        ? golden_extrair_gateways_ativos()
        : [];

    $apiresults = [
        'result' => 'success',
        'plugin' => 'golden_rastreamento',
        'version' => '3.1.0',
        'gateways_count' => count($gatewaysLista),
        'gateways' => $gatewaysLista,
    ];

    return;
}

if (! empty($_POST['sync_clients']) || ! empty($_REQUEST['sync_clients'])) {
    $limit = min(200, max(1, (int) ($_POST['limit'] ?? $_REQUEST['limit'] ?? 50)));
    $offset = max(0, (int) ($_POST['offset'] ?? $_REQUEST['offset'] ?? 0));
    $total = (int) Capsule::table('tblclients')->count();
    $ids = Capsule::table('tblclients')
        ->orderBy('id')
        ->offset($offset)
        ->limit($limit)
        ->pluck('id');

    $clients = [];
    foreach ($ids as $cid) {
        if (function_exists('golden_montar_payload_cliente')) {
            $payload = golden_montar_payload_cliente((int) $cid);
            if ($payload !== []) {
                $clients[] = $payload;
            }
        }
    }

    $apiresults = [
        'result' => 'success',
        'plugin' => 'golden_rastreamento',
        'version' => '3.1.0',
        'total' => $total,
        'offset' => $offset,
        'limit' => $limit,
        'clients' => $clients,
    ];

    return;
}

if (! empty($_POST['sync_services']) || ! empty($_REQUEST['sync_services'])) {
    $limit = min(200, max(1, (int) ($_POST['limit'] ?? $_REQUEST['limit'] ?? 50)));
    $offset = max(0, (int) ($_POST['offset'] ?? $_REQUEST['offset'] ?? 0));
    $total = (int) Capsule::table('tblhosting')->count();
    $ids = Capsule::table('tblhosting')
        ->orderBy('id')
        ->offset($offset)
        ->limit($limit)
        ->pluck('id');

    $services = [];
    foreach ($ids as $sid) {
        if (function_exists('golden_montar_payload_servico')) {
            $payload = golden_montar_payload_servico((int) $sid);
            if ($payload !== []) {
                $services[] = $payload;
            }
        }
    }

    $apiresults = [
        'result' => 'success',
        'plugin' => 'golden_rastreamento',
        'version' => '3.1.0',
        'total' => $total,
        'offset' => $offset,
        'limit' => $limit,
        'services' => $services,
    ];

    return;
}

if (! empty($_POST['sync_invoices']) || ! empty($_REQUEST['sync_invoices'])) {
    $limit = min(200, max(1, (int) ($_POST['limit'] ?? $_REQUEST['limit'] ?? 50)));
    $offset = max(0, (int) ($_POST['offset'] ?? $_REQUEST['offset'] ?? 0));
    $total = (int) Capsule::table('tblinvoices')->count();
    $ids = Capsule::table('tblinvoices')
        ->orderByDesc('id')
        ->offset($offset)
        ->limit($limit)
        ->pluck('id');

    $invoices = [];
    foreach ($ids as $iid) {
        if (function_exists('golden_extrair_dados_gateway_fatura')) {
            $payload = golden_extrair_dados_gateway_fatura((int) $iid);
            if ($payload !== []) {
                $invoices[] = $payload;
            }
        }
    }

    $apiresults = [
        'result' => 'success',
        'plugin' => 'golden_rastreamento',
        'version' => '3.1.0',
        'total' => $total,
        'offset' => $offset,
        'limit' => $limit,
        'invoices' => $invoices,
    ];

    return;
}

$invoiceId = (int) ($_POST['invoiceid'] ?? $_REQUEST['invoiceid'] ?? 0);
if ($invoiceId <= 0) {
    $apiresults = ['result' => 'error', 'message' => 'Parâmetro invoiceid obrigatório.'];

    return;
}

$invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)->first();
if (! $invoice) {
    $apiresults = ['result' => 'error', 'message' => 'Fatura não encontrada no WHMCS.'];

    return;
}

$dadosGateway = function_exists('golden_extrair_dados_gateway_fatura')
    ? golden_extrair_dados_gateway_fatura($invoiceId)
    : [];

$cliente = function_exists('golden_montar_payload_cliente')
    ? golden_montar_payload_cliente((int) $invoice->userid)
    : [];

$systemUrl = rtrim((string) Capsule::table('tblconfiguration')->where('setting', 'SystemURL')->value('value'), '/');
$checkoutUrl = (string) ($dadosGateway['checkout_url'] ?? '');
if ($checkoutUrl === '' && $systemUrl !== '') {
    $checkoutUrl = $systemUrl . '/viewinvoice.php?id=' . $invoiceId;
}

$apiresults = [
    'result' => 'success',
    'plugin' => 'golden_rastreamento',
    'version' => '3.1.0',
    'invoiceid' => $invoiceId,
    'gateway_module' => (string) ($invoice->paymentmethod ?? ''),
    'gateway_display_name' => (string) ($dadosGateway['gateway_display_name'] ?? $invoice->paymentmethod ?? ''),
    'gateway_type' => (string) ($dadosGateway['gateway_type'] ?? 'gateway'),
    'pix_copia_cola' => (string) ($dadosGateway['pix_copia_cola'] ?? ''),
    'linha_digitavel' => (string) ($dadosGateway['linha_digitavel'] ?? ''),
    'codigo_barras' => (string) ($dadosGateway['codigo_barras'] ?? ''),
    'nosso_numero' => (string) ($dadosGateway['nosso_numero'] ?? ''),
    'checkout_url' => $checkoutUrl,
    'fatura' => $dadosGateway,
    'cliente' => $cliente,
];

if (! empty($_ctDirectCall)) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($apiresults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
PHP
        );
    }

    private function conteudoLeiame(string $webhookUrl, string $segredo, string $painelUrl): string
    {
        return <<<TXT
===========================================================================
GOLDEN RASTREAMENTO — MÓDULO CONEXÃO TOTAL PARA WHMCS 8.8.0 (v3.1.0)
===========================================================================

Este pacote conecta integral e bidirecionalmente seu WHMCS 8.8+ ao painel
Golden Rastreamento ({$painelUrl}):

1. CLIENTES, DADOS PESSOAIS & CONTATOS:
   - Sincroniza ClientAdd, ClientEdit, ClientDelete, ContactAdd, ContactEdit
     e ContactDelete em tempo real + importação paginada em lote.
   - Espelha CPF/CNPJ, nascimento, plataforma, usuário, placas, endereço,
     grupo, observações e todos os campos personalizados configurados.

2. SERVIÇOS, VEÍCULOS, PLACAS & CHIPS (tblhosting):
   - Sincroniza AcceptOrder, ServiceEdit, ServiceDelete, AfterModuleCreate,
     AfterModuleSuspend, AfterModuleUnsuspend, AfterModuleTerminate,
     AfterModuleChangePackage e CancellationRequest.
   - Guarda veículos, placas, chips, IMEIs, valores, ciclos e vencimentos.

3. FATURAS, GATEWAYS & PAGAMENTOS:
   - Extrai PIX Copia e Cola, Linha Digitável, Código de Barras, Nosso Número,
     itens, transações e link de checkout dos gateways brasileiros.
   - Sincroniza automaticamente a lista de gateways ativos (PIX/Boleto/Cartão)
     via Ping, Botão ou DailyCronJob mesmo sem GetPaymentMethods na API Role.
   - Recebe baixa automática de compras da Loja/Telegram em InvoicePaid.

---------------------------------------------------------------------------
INSTALAÇÃO MANUAL NO WHMCS 8.8.0:
---------------------------------------------------------------------------
1. Extraia o ZIP mantendo as pastas na raiz da instalação do WHMCS:
   - modules/addons/golden_rastreamento/golden_rastreamento.php
   - modules/addons/golden_rastreamento/hooks.php
   - includes/api/goldengetinvoicepaymentdata.php

2. No Admin do WHMCS: Configurações -> Módulos Addon -> ative e configure
   "Golden Rastreamento - Conexão Total" (Webhook URL e Secret já vêm
   preenchidos; dê permissão a "Full Administrator").

3. Em Configurações -> Equipe -> Gerenciar Credenciais de API -> API Roles:
   habilite: GetClients, GetClientsDetails, AddClient, UpdateClient,
   GetClientsProducts, GetInvoices, GetInvoice, CreateInvoice,
   GetPaymentMethods, CreateSsoToken, SendEmail e goldengetinvoicepaymentdata.

4. No Admin do WHMCS -> Complementos -> Golden Rastreamento:
   - Clique em "Testar Webhook (Ping + Gateways)"
   - Clique em "Sincronizar Tudo Agora" ou use os lotes individuais!
   URL Webhook : {$webhookUrl}
   Secret HMAC : {$segredo}
TXT;
    }
}
