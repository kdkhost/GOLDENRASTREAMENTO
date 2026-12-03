<?php

namespace App\Services\Whmcs;

use App\Models\Setting;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Gera o pacote instalável (.zip) do plugin oficial Conexão Total v2.0.0
 * da Golden Rastreamento para WHMCS 8.8+ (`modules/addons/golden_rastreamento`
 * + endpoint de API externa `includes/api/goldengetinvoicepaymentdata.php`).
 */
class WhmcsPluginService
{
    public const WEBHOOK_SECRET_KEY = 'whmcs_webhook_secret';

    public const PLUGIN_VERSION = '2.0.0';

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
            'includes/api/goldengetinvoicepaymentdata.php' => $this->codigoApiCustomPhp(),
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
 * Addon Oficial: Golden Rastreamento — Conexão Total para WHMCS 8.8+
 * Versão: 2.0.0
 * Instalar em: /modules/addons/golden_rastreamento/golden_rastreamento.php
 */

if (! defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

use WHMCS\Database\Capsule;

if (! function_exists('golden_rastreamento_config')) {
    function golden_rastreamento_config(): array
    {
        return [
            'name' => 'Golden Rastreamento - Conexão Total',
            'description' => 'Sincronização bidirecional total entre WHMCS 8.8+ e o painel Golden: clientes, serviços, gateways brasileiros (PIX/Boleto/Cartão), sincronização em lote e webhooks HMAC em tempo real.',
            'version' => '2.0.0',
            'author' => 'Golden Rastreamento',
            'language' => 'portuguese-br',
            'fields' => [
                'webhook_url' => [
                    'FriendlyName' => 'URL do Webhook Golden',
                    'Type' => 'text',
                    'Size' => '80',
                    'Default' => '__WEBHOOK_URL__',
                    'Description' => 'Endpoint HTTPS que recebe eventos em tempo real no painel Golden.',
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
                'enviar_fatura_criada' => [
                    'FriendlyName' => 'Webhook ao Emitir Fatura',
                    'Type' => 'yesno',
                    'Default' => 'on',
                    'Description' => 'Envia fatura PDF + PIX/Boleto automaticamente pela fila anti-spam.',
                ],
                'enviar_lembrete_vencimento' => [
                    'FriendlyName' => 'Webhook de Lembrete de Vencimento',
                    'Type' => 'yesno',
                    'Default' => 'on',
                ],
                'enviar_pagamento_confirmado' => [
                    'FriendlyName' => 'Webhook ao Confirmar Pagamento',
                    'Type' => 'yesno',
                    'Default' => 'on',
                    'Description' => 'Dá baixa automática nos pedidos da Loja/Telegram e notifica o cliente.',
                ],
                'enviar_fatura_cancelada' => [
                    'FriendlyName' => 'Webhook de Fatura Cancelada/Reembolsada',
                    'Type' => 'yesno',
                    'Default' => 'on',
                ],
                'sincronizar_clientes' => [
                    'FriendlyName' => 'Sincronizar Cadastro de Clientes em Tempo Real',
                    'Type' => 'yesno',
                    'Default' => 'on',
                    'Description' => 'Envia ClientAdd, ClientEdit e ClientDelete para o CRM Golden.',
                ],
                'sincronizar_servicos' => [
                    'FriendlyName' => 'Sincronizar Pedidos e Serviços em Tempo Real',
                    'Type' => 'yesno',
                    'Default' => 'on',
                    'Description' => 'Envia AcceptOrder, ServiceEdit e AfterModuleCreate para o CRM Golden.',
                ],
            ],
        ];
    }
}

if (! function_exists('golden_rastreamento_activate')) {
    function golden_rastreamento_activate(): array
    {
        return [
            'status' => 'success',
            'description' => 'Módulo Conexão Total v2.0.0 ativado. Confira a API Role e teste o webhook na tela do addon.',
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
            'versao_plugin' => '2.0.0',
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
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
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

if (! function_exists('golden_carregar_campos_cliente')) {
    function golden_carregar_campos_cliente(int $clientId): array
    {
        $resultado = [
            'documento' => '',
            'nascimento' => '',
            'plataforma' => '',
            'usuario_plataforma' => '',
            'brutos' => [],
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
                $nome = strtolower(trim((string) ($row->fieldname ?? '')));
                $resultado['brutos'][$id] = $valor;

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
                }
            }
        } catch (\Throwable $e) {
            // Mantém resposta segura mesmo se tabela custom estiver indisponível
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
            'status' => (string) ($cliente->status ?? 'Active'),
            'plataforma' => $campos['plataforma'],
            'usuario_plataforma' => $campos['usuario_plataforma'],
            'customfields' => $campos['brutos'],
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

        // Inspeciona últimos logs de gateways brasileiros (Asaas, Efí/Gerencianet, Mercado Pago, PagSeguro, Cora, Inter, Stripe)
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
            // Log opcional — preserva execução do WHMCS
        }

        $lower = strtolower($modulo . ' ' . $displayName);
        $gatewayType = 'gateway';
        if (strpos($lower, 'pix') !== false) {
            $gatewayType = 'pix';
        } elseif (
            strpos($lower, 'boleto') !== false
            || strpos($lower, 'efi') !== false
            || strpos($lower, 'gerencianet') !== false
            || strpos($lower, 'asaas') !== false
            || strpos($lower, 'inter') !== false
            || strpos($lower, 'cora') !== false
        ) {
            $gatewayType = 'boleto_pix';
        } elseif (
            strpos($lower, 'card') !== false
            || strpos($lower, 'cartao') !== false
            || strpos($lower, 'stripe') !== false
            || strpos($lower, 'mercadopago') !== false
            || strpos($lower, 'pagseguro') !== false
            || strpos($lower, 'cielo') !== false
        ) {
            $gatewayType = 'cartao';
        }

        return [
            'invoice_id' => $invoiceId,
            'invoicenum' => (string) ($invoice->invoicenum ?: $invoiceId),
            'userid' => (int) $invoice->userid,
            'status' => (string) $invoice->status,
            'total' => (string) $invoice->total,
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
        $feedback = '';

        if ($acao === 'ping') {
            $res = golden_enviar_webhook_assinado('WebhookPing', [
                'whmcs_php' => PHP_VERSION,
                'origem' => 'whmcs_addon_admin',
            ]);
            if ($res['ok']) {
                $feedback = '<div class="successbox"><strong>Webhook conectado!</strong> Painel Golden respondeu HTTP ' . (int) $res['http_code'] . ': <code>' . htmlspecialchars($res['resposta'], ENT_QUOTES, 'UTF-8') . '</code></div>';
            } else {
                $feedback = '<div class="errorbox"><strong>Falha ao pingar painel Golden (HTTP ' . (int) $res['http_code'] . '):</strong> ' . htmlspecialchars($res['resposta'], ENT_QUOTES, 'UTF-8') . '</div>';
            }
        } elseif ($acao === 'sync_lote') {
            $offset = max(0, (int) ($_POST['offset'] ?? 0));
            $limit = 100;
            $total = (int) Capsule::table('tblclients')->count();
            $ids = Capsule::table('tblclients')->orderBy('id')->offset($offset)->limit($limit)->pluck('id');
            $clientesLote = [];

            foreach ($ids as $cid) {
                $p = golden_montar_payload_cliente((int) $cid);
                if ($p !== []) {
                    $clientesLote[] = $p;
                }
            }

            $res = golden_enviar_webhook_assinado('CustomerBulkSync', [
                'total_whmcs' => $total,
                'offset' => $offset,
                'clientes' => $clientesLote,
            ]);

            $proximo = $offset + count($clientesLote);
            $botaoProximo = $proximo < $total
                ? ' <form method="post" action="' . $moduleLink . '" style="display:inline;margin-left:10px;"><input type="hidden" name="golden_acao" value="sync_lote"><input type="hidden" name="offset" value="' . $proximo . '"><button type="submit" class="btn btn-primary btn-xs">Enviar Próximo Lote (' . $proximo . '/' . $total . ')</button></form>'
                : ' <strong>Todos os ' . $total . ' clientes processados!</strong>';

            if ($res['ok']) {
                $feedback = '<div class="successbox"><strong>Lote sincronizado:</strong> ' . count($clientesLote) . ' cliente(s) enviados (HTTP ' . (int) $res['http_code'] . ').' . $botaoProximo . '</div>';
            } else {
                $feedback = '<div class="errorbox"><strong>Erro no envio do lote (HTTP ' . (int) $res['http_code'] . '):</strong> ' . htmlspecialchars($res['resposta'], ENT_QUOTES, 'UTF-8') . '</div>';
            }
        }

        $gateways = Capsule::table('tblpaymentgateways')
            ->select('gateway', 'value')
            ->where('setting', 'name')
            ->get();

        $campos = Capsule::table('tblcustomfields')
            ->where('type', 'client')
            ->orderBy('id')
            ->get(['id', 'fieldname', 'fieldtype']);

        $totalClientes = (int) Capsule::table('tblclients')->count();

        echo '<div style="padding:16px;background:#fff;border:1px solid #d9dee4;border-radius:6px;">';
        echo '<h2 style="margin-top:0;">Golden Rastreamento — Conexão Total v2.0.0 (WHMCS 8.8+)</h2>';
        echo $feedback;
        echo '<p><strong>Webhook URL:</strong> <code>' . $webhookUrl . '</code> &nbsp;|&nbsp; <strong>Painel:</strong> <code>' . $painelUrl . '</code> &nbsp;|&nbsp; <strong>Total de Clientes:</strong> ' . $totalClientes . '</p>';
        echo '<div style="margin:14px 0;display:flex;gap:10px;flex-wrap:wrap;">';
        echo '<form method="post" action="' . $moduleLink . '" style="display:inline;"><input type="hidden" name="golden_acao" value="ping"><button type="submit" class="btn btn-default"><i class="fas fa-bolt"></i> Testar Webhook (Ping ao Vivo)</button></form>';
        echo '<form method="post" action="' . $moduleLink . '" style="display:inline;"><input type="hidden" name="golden_acao" value="sync_lote"><input type="hidden" name="offset" value="0"><button type="submit" class="btn btn-primary"><i class="fas fa-sync"></i> Sincronizar Clientes em Lote com o Painel Golden</button></form>';
        echo '</div>';

        echo '<h4>Gateways de Pagamento Ativos (' . count($gateways) . ')</h4>';
        echo '<table class="datatable" width="100%"><thead><tr><th>Módulo</th><th>Nome de Exibição</th></tr></thead><tbody>';
        foreach ($gateways as $gw) {
            echo '<tr><td><code>' . htmlspecialchars((string) $gw->gateway, ENT_QUOTES, 'UTF-8') . '</code></td><td>' . htmlspecialchars((string) $gw->value, ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        echo '</tbody></table>';

        echo '<h4 style="margin-top:18px;">IDs dos Campos Personalizados de Cliente Detectados (<code>tblcustomfields</code>)</h4>';
        echo '<table class="datatable" width="100%"><thead><tr><th>ID</th><th>Nome do Campo no WHMCS</th><th>Tipo</th></tr></thead><tbody>';
        foreach ($campos as $cp) {
            echo '<tr><td><strong>' . (int) $cp->id . '</strong></td><td>' . htmlspecialchars((string) $cp->fieldname, ENT_QUOTES, 'UTF-8') . '</td><td><code>' . htmlspecialchars((string) $cp->fieldtype, ENT_QUOTES, 'UTF-8') . '</code></td></tr>';
        }
        echo '</tbody></table>';

        echo '<h4 style="margin-top:18px;">Permissões Recomendadas na API Role do WHMCS 8.8+</h4>';
        echo '<p class="text-muted">Vá em <em>Configurações → Equipe → Gerenciar Credenciais de API → API Roles</em> e habilite:</p>';
        echo '<p><code>GetClients</code>, <code>GetClientsDetails</code>, <code>AddClient</code>, <code>UpdateClient</code>, <code>GetClientsProducts</code>, <code>GetInvoices</code>, <code>GetInvoice</code>, <code>CreateInvoice</code>, <code>GetPaymentMethods</code>, <code>CreateSsoToken</code>, <code>goldengetinvoicepaymentdata</code></p>';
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

    private function codigoHooksPhp(): string
    {
        return <<<'PHP'
<?php

/**
 * Hooks Oficiais: Golden Rastreamento — Conexão Total v2.0.0 para WHMCS 8.8+
 * Instalar em: /modules/addons/golden_rastreamento/hooks.php
 */

if (! defined('WHMCS')) {
    exit('This file cannot be accessed directly');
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

        $chave = $evento . ':' . $invoiceId;
        if (isset($enviados[$chave])) {
            return;
        }
        $enviados[$chave] = true;

        $cfg = golden_rastreamento_config_addon();
        if (trim((string) ($cfg['webhook_url'] ?? '')) === '' || trim((string) ($cfg['webhook_secret'] ?? '')) === '') {
            return;
        }

        $flagEvento = true;
        if ($evento === 'InvoiceCreated' || $evento === 'InvoiceCreation') {
            $flagEvento = ($cfg['enviar_fatura_criada'] ?? '') === 'on';
            $evento = 'InvoiceCreated';
        } elseif ($evento === 'InvoicePaymentReminder') {
            $flagEvento = ($cfg['enviar_lembrete_vencimento'] ?? '') === 'on';
        } elseif ($evento === 'InvoicePaid') {
            $flagEvento = ($cfg['enviar_pagamento_confirmado'] ?? '') === 'on';
        } elseif ($evento === 'InvoiceCancelled' || $evento === 'InvoiceRefunded') {
            $flagEvento = ($cfg['enviar_fatura_cancelada'] ?? 'on') === 'on';
        }

        if (! $flagEvento) {
            return;
        }

        $dadosFatura = golden_extrair_dados_gateway_fatura($invoiceId);
        if ($dadosFatura === []) {
            return;
        }

        $cliente = golden_montar_payload_cliente((int) $dadosFatura['userid']);

        golden_enviar_webhook_assinado($evento, [
            'invoiceid' => $invoiceId,
            'fatura' => $dadosFatura,
            'cliente' => $cliente !== [] ? $cliente : null,
        ]);
    }
}

add_hook('InvoiceCreation', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceCreated', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoiceCreated', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceCreated', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoicePaymentReminder', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoicePaymentReminder', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoicePaid', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoicePaid', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoiceCancelled', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceCancelled', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('InvoiceRefunded', 1, function (array $vars): void {
    golden_rastreamento_disparar_webhook('InvoiceRefunded', (int) ($vars['invoiceid'] ?? 0));
});

add_hook('ClientAdd', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? '') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? $vars['client_id'] ?? 0);
    if ($userid <= 0) {
        return;
    }

    $cliente = golden_montar_payload_cliente($userid);
    if ($cliente !== []) {
        golden_enviar_webhook_assinado('ClientAdd', [
            'whmcs_id' => $userid,
            'cliente' => $cliente,
        ]);
    }
});

add_hook('ClientEdit', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? '') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? 0);
    if ($userid <= 0) {
        return;
    }

    $cliente = golden_montar_payload_cliente($userid);
    if ($cliente !== []) {
        golden_enviar_webhook_assinado('ClientEdit', [
            'whmcs_id' => $userid,
            'cliente' => $cliente,
        ]);
    }
});

add_hook('ClientDelete', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_clientes'] ?? '') !== 'on') {
        return;
    }

    $userid = (int) ($vars['userid'] ?? 0);
    if ($userid > 0) {
        golden_enviar_webhook_assinado('ClientDelete', [
            'whmcs_id' => $userid,
        ]);
    }
});

add_hook('AcceptOrder', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_servicos'] ?? '') !== 'on') {
        return;
    }

    $orderId = (int) ($vars['orderid'] ?? 0);
    $userid = 0;

    if ($orderId > 0) {
        $userid = (int) Capsule::table('tblorders')->where('id', $orderId)->value('userid');
    }

    $cliente = $userid > 0 ? golden_montar_payload_cliente($userid) : [];
    golden_enviar_webhook_assinado('AcceptOrder', [
        'orderid' => $orderId,
        'whmcs_id' => $userid,
        'cliente' => $cliente !== [] ? $cliente : null,
    ]);
});

add_hook('ServiceEdit', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_servicos'] ?? '') !== 'on') {
        return;
    }

    $serviceId = (int) ($vars['serviceid'] ?? 0);
    $userid = (int) ($vars['userid'] ?? 0);
    if ($userid <= 0 && $serviceId > 0) {
        $userid = (int) Capsule::table('tblhosting')->where('id', $serviceId)->value('userid');
    }

    if ($userid > 0) {
        golden_enviar_webhook_assinado('ServiceEdit', [
            'serviceid' => $serviceId,
            'whmcs_id' => $userid,
            'cliente' => golden_montar_payload_cliente($userid),
        ]);
    }
});

add_hook('AfterModuleCreate', 1, function (array $vars): void {
    $cfg = golden_rastreamento_config_addon();
    if (($cfg['sincronizar_servicos'] ?? '') !== 'on') {
        return;
    }

    $params = isset($vars['params']) && is_array($vars['params']) ? $vars['params'] : [];
    $serviceId = (int) ($params['serviceid'] ?? 0);
    $userid = (int) ($params['userid'] ?? 0);

    if ($userid > 0) {
        golden_enviar_webhook_assinado('AfterModuleCreate', [
            'serviceid' => $serviceId,
            'whmcs_id' => $userid,
            'cliente' => golden_montar_payload_cliente($userid),
        ]);
    }
});
PHP;
    }

    private function codigoApiCustomPhp(): string
    {
        return <<<'PHP'
<?php

/**
 * Custom External API Endpoint: goldengetinvoicepaymentdata (v2.0.0)
 * Instalar em: /includes/api/goldengetinvoicepaymentdata.php no seu WHMCS 8.8+.
 */

if (! defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

use WHMCS\Database\Capsule;

$addonPath = dirname(__DIR__, 2) . '/modules/addons/golden_rastreamento/golden_rastreamento.php';
if (file_exists($addonPath)) {
    require_once $addonPath;
}

if (! empty($_POST['ping']) || ! empty($_REQUEST['ping'])) {
    $gateways = Capsule::table('tblpaymentgateways')
        ->select('gateway', 'setting', 'value')
        ->whereIn('setting', ['name', 'visible'])
        ->get();

    $agrupados = [];
    foreach ($gateways as $row) {
        $agrupados[$row->gateway][$row->setting] = $row->value;
    }

    $campos = Capsule::table('tblcustomfields')
        ->where('type', 'client')
        ->orderBy('id')
        ->get(['id', 'fieldname', 'fieldtype'])
        ->map(static function ($row): array {
            return [
                'id' => (int) $row->id,
                'fieldname' => (string) $row->fieldname,
                'fieldtype' => (string) $row->fieldtype,
            ];
        })
        ->all();

    $apiresults = [
        'result' => 'success',
        'plugin' => 'golden_rastreamento',
        'version' => '2.0.0',
        'pong' => true,
        'whmcs_php' => PHP_VERSION,
        'gateways_count' => count($agrupados),
        'gateways' => $agrupados,
        'custom_fields' => $campos,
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
        'version' => '2.0.0',
        'total' => $total,
        'offset' => $offset,
        'limit' => $limit,
        'clients' => $clients,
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
    'version' => '2.0.0',
    'invoiceid' => $invoiceId,
    'gateway_module' => (string) ($invoice->paymentmethod ?? ''),
    'gateway_display_name' => (string) ($dadosGateway['gateway_display_name'] ?? $invoice->paymentmethod ?? ''),
    'gateway_type' => (string) ($dadosGateway['gateway_type'] ?? 'gateway'),
    'pix_copia_cola' => (string) ($dadosGateway['pix_copia_cola'] ?? ''),
    'linha_digitavel' => (string) ($dadosGateway['linha_digitavel'] ?? ''),
    'codigo_barras' => (string) ($dadosGateway['codigo_barras'] ?? ''),
    'nosso_numero' => (string) ($dadosGateway['nosso_numero'] ?? ''),
    'checkout_url' => $checkoutUrl,
    'cliente' => $cliente,
];
PHP;
    }

    private function conteudoLeiame(string $webhookUrl, string $segredo, string $painelUrl): string
    {
        return <<<TXT
===========================================================================
GOLDEN RASTREAMENTO — MÓDULO CONEXÃO TOTAL PARA WHMCS 8.8.0 (v2.0.0)
===========================================================================

Este pacote conecta bidirecionalmente seu WHMCS 8.8+ ao painel
Golden Rastreamento ({$painelUrl}):

1. CLIENTES & SERVIÇOS EM TEMPO REAL:
   - Sincroniza automaticamente novos cadastros, edições, exclusões,
     aprovações de pedidos e atualizações de serviços (ClientAdd, ClientEdit,
     ClientDelete, AcceptOrder, ServiceEdit, AfterModuleCreate).
   - Permite sincronização em lote da base inteira (9.700+ clientes) direto
     pela tela do Addon no WHMCS ou pelo Painel Golden.

2. PAGAMENTOS & GATEWAYS (PIX, BOLETO E CARTÃO):
   - Extrai PIX Copia e Cola, Linha Digitável, Código de Barras, Nosso Número
     e links de checkout dos logs dos gateways brasileiros (Efí/Gerencianet,
     Asaas, Mercado Pago, PagSeguro, Banco Inter, Cora, Stripe).
   - Emite faturas via CreateInvoice e autentica via CreateSsoToken (1 clique).
   - Envia webhooks HMAC-SHA256 de emissão, lembrete, pagamento e cancelamento
     dando baixa automática nos pedidos e notificando por E-mail + Telegram.

---------------------------------------------------------------------------
INSTALAÇÃO MANUAL NO WHMCS 8.8.0 (PASSO A PASSO):
---------------------------------------------------------------------------
PASSO 1 — Enviar os arquivos mantendo as pastas:
   Extraia este ZIP e faça upload para a raiz do seu WHMCS
   (geralmente /public_html ou /home/<usuario>/public_html):
   - modules/addons/golden_rastreamento/golden_rastreamento.php
   - modules/addons/golden_rastreamento/hooks.php
   - includes/api/goldengetinvoicepaymentdata.php

PASSO 2 — Ativar o Addon no Admin do WHMCS:
   Acesse: Configurações (Setup) -> Módulos Addon (Addon Modules)
   Localize: "Golden Rastreamento - Conexão Total"
   Clique em Ativar (Activate) -> depois em Configurar (Configure).

PASSO 3 — Conferir os dados pré-preenchidos no Addon:
   - URL do Webhook Golden : {$webhookUrl}
   - Chave Secreta HMAC    : {$segredo}
   - URL do Painel Golden  : {$painelUrl}
   Marque os interruptores desejados e dê acesso a "Full Administrator".

PASSO 4 — Liberar Permissões da API Role no WHMCS 8.8.0:
   Acesse: Configurações -> Equipe -> Gerenciar Credenciais de API -> API Roles
   Edite a API Role usada pelo painel Golden e marque estas ações:
   [x] GetClients
   [x] GetClientsDetails
   [x] AddClient
   [x] UpdateClient
   [x] GetClientsProducts
   [x] GetInvoices
   [x] GetInvoice
   [x] CreateInvoice
   [x] GetPaymentMethods
   [x] CreateSsoToken
   [x] SendEmail
   [x] goldengetinvoicepaymentdata  (Custom API Action — na aba Other/Custom)

PASSO 5 — Validar e Sincronizar:
   No Admin do WHMCS -> Complementos -> Golden Rastreamento:
   - Clique em "Testar Webhook (Ping ao Vivo)" (deve retornar HTTP 200/202).
   - Se desejar trazer clientes antigos para o painel Golden, clique em
     "Sincronizar Clientes em Lote com o Painel Golden".
   - Volte em Sistema -> Personalização de Faturas -> WHMCS & Gateway no painel
     Golden para confirmar o selo verde "Plugin Ativo v2.0.0"!
TXT;
    }
}
