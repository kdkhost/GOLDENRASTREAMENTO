<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\Models\WhmcsServico;
use App\Services\Mail\FilaDeEmailService;
use App\Services\Whmcs\Cliente as WhmcsCliente;
use App\Services\Whmcs\WhmcsPluginService;
use App\Support\Notifica;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recebe webhooks assinados do módulo Conexão Total Golden no WHMCS 8.8+ (v3.0.0),
 * sincronizando em tempo real e em lote: gateways de pagamento, clientes, dados pessoais,
 * contatos, serviços (veículos/placas/chips), faturas, pedidos da loja e fila de e-mails.
 */
class WhmcsWebhookController extends Controller
{
    public function receber(
        Request $request,
        WhmcsPluginService $plugin,
        WhmcsCliente $whmcs,
        FilaDeEmailService $fila
    ): JsonResponse {
        $segredo = $plugin->obterOuGerarSegredo();
        $payloadBruto = (string) $request->getContent();
        $tokenHeader = trim((string) $request->header('X-Golden-Token', ''));
        $assinaturaHeader = trim((string) $request->header('X-Golden-Signature', ''));
        $assinaturaEsperada = 'sha256='.hash_hmac('sha256', $payloadBruto, $segredo);

        $autenticado = ($tokenHeader !== '' && hash_equals($segredo, $tokenHeader))
            || ($assinaturaHeader !== '' && hash_equals($assinaturaEsperada, $assinaturaHeader));

        if (! $autenticado) {
            return response()->json(['erro' => 'Assinatura do webhook WHMCS inválida.'], 401);
        }

        $evento = trim((string) $request->input('evento', 'InvoiceCreated'));

        Setting::set('whmcs_ultimo_webhook_em', now()->toIso8601String());
        Setting::set('whmcs_ultimo_webhook_evento', $evento);
        if ($request->filled('versao_plugin')) {
            Setting::set('whmcs_plugin_versao', mb_substr(trim((string) $request->input('versao_plugin')), 0, 20));
        }

        \App\Models\Setting::set('whmcs_ultimo_webhook_em', now()->toIso8601String());
        \App\Models\Setting::set('whmcs_ultimo_webhook_evento', $evento);
        if ($request->filled('versao_plugin')) {
            \App\Models\Setting::set('whmcs_plugin_versao', mb_substr(trim((string) $request->input('versao_plugin')), 0, 20));
        }

        if ($evento === 'WebhookPing') {
            $gatewaysRecebidos = is_array($request->input('gateways')) ? $request->input('gateways') : [];
            $qtdGateways = $gatewaysRecebidos !== [] ? $whmcs->conciliarGatewaysLocais($gatewaysRecebidos) : 0;

            return response()->json([
                'ok' => true,
                'pong' => true,
                'evento' => 'WebhookPing',
                'painel_versao' => config('golden.versao'),
                'gateways_sincronizados' => $qtdGateways,
            ], 200);
        }

        if ($evento === 'GatewaySync') {
            $gatewaysRecebidos = is_array($request->input('gateways')) ? $request->input('gateways') : [];
            $qtd = $whmcs->conciliarGatewaysLocais($gatewaysRecebidos);

            if ($qtd > 0) {
                Activity::log('whmcs_gateways_sincronizados', "Webhook WHMCS sincronizou {$qtd} gateway(s) de pagamento.");
            }

            return response()->json([
                'ok' => true,
                'evento' => $evento,
                'processados' => $qtd,
            ], 200);
        }

        if (in_array($evento, [
            'ClientAdd', 'ClientEdit', 'ClientDelete',
            'ContactAdd', 'ContactEdit', 'ContactDelete',
            'CustomerBulkSync',
        ], true)) {
            return $this->processarEventoCliente($request, $whmcs, $evento);
        }

        if (in_array($evento, [
            'AcceptOrder', 'ServiceEdit', 'ServiceDelete',
            'AfterModuleCreate', 'AfterModuleSuspend', 'AfterModuleUnsuspend',
            'AfterModuleTerminate', 'AfterModuleChangePackage',
            'CancellationRequest', 'ServiceBulkSync',
        ], true)) {
            return $this->processarEventoServico($request, $whmcs, $evento);
        }

        if ($evento === 'InvoiceBulkSync') {
            $faturas = is_array($request->input('faturas')) ? $request->input('faturas') : [];
            $processadas = 0;

            foreach ($faturas as $faturaItem) {
                if (is_array($faturaItem) && $whmcs->conciliarFaturaLocal($faturaItem) !== null) {
                    $processadas++;
                }
            }

            if ($processadas > 0) {
                Activity::log('whmcs_faturas_sincronizadas', "Webhook WHMCS sincronizou {$processadas} fatura(s) em lote.");
            }

            return response()->json([
                'ok' => true,
                'evento' => $evento,
                'processados' => $processadas,
            ], 200);
        }

        return $this->processarEventoFatura($request, $whmcs, $fila, $evento);
    }

    private function processarEventoCliente(Request $request, WhmcsCliente $whmcs, string $evento): JsonResponse
    {
        if ($evento === 'CustomerBulkSync') {
            $lista = is_array($request->input('clientes')) ? $request->input('clientes') : [];
            $processados = 0;

            foreach ($lista as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if ($whmcs->sincronizarFichaLocalPorDados($item, false) !== null) {
                    $processados++;
                }
            }

            if ($processados > 0) {
                Activity::log('whmcs_sync_lote', "Webhook WHMCS sincronizou {$processados} cliente(s) em lote.");
            }

            return response()->json([
                'ok' => true,
                'evento' => $evento,
                'processados' => $processados,
            ], 200);
        }

        $whmcsId = (int) $request->input('whmcs_id', $request->input('cliente.whmcs_id', $request->input('cliente.id', 0)));

        if ($evento === 'ClientDelete') {
            $clienteLocal = $whmcsId > 0 ? Customer::where('whmcs_id', $whmcsId)->first() : null;
            if ($clienteLocal !== null) {
                $clienteLocal->forceFill([
                    'status' => 'inativo',
                    'whmcs_id' => null,
                ])->save();
                Activity::log('whmcs_cliente_removido', "Cliente WHMCS #{$whmcsId} inativado após exclusão no financeiro.", $clienteLocal);
            }

            return response()->json([
                'ok' => true,
                'evento' => $evento,
                'customer_id' => $clienteLocal?->id,
            ], 200);
        }

        $dadosCliente = is_array($request->input('cliente')) ? $request->input('cliente') : [];
        if ($whmcsId > 0 && empty($dadosCliente['whmcs_id'])) {
            $dadosCliente['whmcs_id'] = $whmcsId;
        }

        $sobrescrever = in_array($evento, ['ClientEdit', 'ContactAdd', 'ContactEdit', 'ContactDelete'], true);
        $cliente = $whmcs->sincronizarFichaLocalPorDados($dadosCliente, $sobrescrever);

        if ($cliente === null) {
            return response()->json(['erro' => 'Dados insuficientes para sincronizar cliente do WHMCS.'], 422);
        }

        Activity::log('whmcs_cliente_webhook', "Ficha #{$cliente->id} ({$cliente->nome}) sincronizada via webhook {$evento}.", $cliente);

        return response()->json([
            'ok' => true,
            'evento' => $evento,
            'customer_id' => $cliente->id,
            'whmcs_id' => $cliente->whmcs_id,
        ], 200);
    }

    private function processarEventoServico(Request $request, WhmcsCliente $whmcs, string $evento): JsonResponse
    {
        if ($evento === 'ServiceBulkSync') {
            $lista = is_array($request->input('servicos')) ? $request->input('servicos') : [];
            $processados = 0;

            foreach ($lista as $item) {
                if (is_array($item) && $whmcs->conciliarServicoLocal($item) !== null) {
                    $processados++;
                }
            }

            if ($processados > 0) {
                Activity::log('whmcs_servicos_sincronizados', "Webhook WHMCS sincronizou {$processados} serviço(s) em lote.");
            }

            return response()->json([
                'ok' => true,
                'evento' => $evento,
                'processados' => $processados,
            ], 200);
        }

        $serviceId = (int) $request->input('serviceid', $request->input('servico.whmcs_service_id', 0));
        if ($evento === 'ServiceDelete') {
            if ($serviceId > 0) {
                WhmcsServico::where('whmcs_service_id', $serviceId)->update([
                    'status' => 'Terminated',
                    'sincronizado_em' => now(),
                ]);
            }

            return response()->json([
                'ok' => true,
                'evento' => $evento,
                'serviceid' => $serviceId,
            ], 200);
        }

        $dadosCliente = is_array($request->input('cliente')) ? $request->input('cliente') : [];
        $whmcsId = (int) $request->input('whmcs_id', $dadosCliente['whmcs_id'] ?? $dadosCliente['id'] ?? 0);
        if ($whmcsId > 0 && empty($dadosCliente['whmcs_id'])) {
            $dadosCliente['whmcs_id'] = $whmcsId;
        }

        $cliente = $dadosCliente !== [] ? $whmcs->sincronizarFichaLocalPorDados($dadosCliente, false) : null;

        $dadosServico = is_array($request->input('servico')) ? $request->input('servico') : [];
        if ($serviceId > 0 && empty($dadosServico['whmcs_service_id'])) {
            $dadosServico['whmcs_service_id'] = $serviceId;
        }
        if ($whmcsId > 0 && empty($dadosServico['whmcs_client_id'])) {
            $dadosServico['whmcs_client_id'] = $whmcsId;
        }

        $servicoEspelho = $dadosServico !== [] ? $whmcs->conciliarServicoLocal($dadosServico) : null;

        $orderId = (int) $request->input('orderid', 0);
        $referencia = $servicoEspelho?->produto_nome
            ?? ($orderId > 0 ? "Pedido WHMCS #{$orderId}" : ($serviceId > 0 ? "Serviço WHMCS #{$serviceId}" : 'Conta WHMCS'));
        $nomeCliente = $cliente?->nome ?: ($dadosCliente['nome'] ?? "Cliente #{$whmcsId}");

        Notifica::disparar(
            'whmcs_servico',
            "WHMCS · {$evento} ({$nomeCliente})",
            "{$referencia} atualizado em tempo real no WHMCS.",
            null,
            [
                'evento' => $evento,
                'whmcs_id' => $whmcsId,
                'orderid' => $orderId,
                'serviceid' => $serviceId,
            ],
            "whmcs_srv:{$evento}:{$whmcsId}:{$orderId}:{$serviceId}"
        );

        return response()->json([
            'ok' => true,
            'evento' => $evento,
            'customer_id' => $cliente?->id,
            'whmcs_servico_id' => $servicoEspelho?->id,
        ], 200);
    }

    private function processarEventoFatura(
        Request $request,
        WhmcsCliente $whmcs,
        FilaDeEmailService $fila,
        string $evento
    ): JsonResponse {
        $invoiceId = (int) $request->input('invoiceid', 0);

        if ($invoiceId <= 0) {
            return response()->json(['erro' => 'Parâmetro invoiceid obrigatório.'], 422);
        }

        $faturaEntrada = is_array($request->input('fatura')) ? $request->input('fatura') : [];
        $clienteEntrada = is_array($request->input('cliente')) ? $request->input('cliente') : [];

        if ($clienteEntrada !== []) {
            $whmcs->sincronizarFichaLocalPorDados($clienteEntrada, false);
        }

        $detalhes = $whmcs->detalharFatura($invoiceId);
        if (is_array($detalhes)) {
            $dadosFatura = array_merge($detalhes, array_filter($faturaEntrada, fn (mixed $v): bool => $v !== null && $v !== ''));
            if ($clienteEntrada !== []) {
                $dadosFatura['cliente'] = array_merge($detalhes['cliente'] ?? [], $clienteEntrada);
            }
        } else {
            $totalDecimal = (string) ($faturaEntrada['total'] ?? '0');
            $totalCents = (int) round(((float) str_replace(',', '.', $totalDecimal)) * 100);
            $saldoDecimal = (string) ($faturaEntrada['balance'] ?? $totalDecimal);
            $saldoCents = (int) round(((float) str_replace(',', '.', $saldoDecimal)) * 100);
            $dadosFatura = [
                'id' => $invoiceId,
                'whmcs_client_id' => (int) ($faturaEntrada['whmcs_client_id'] ?? $faturaEntrada['userid'] ?? $clienteEntrada['whmcs_id'] ?? $clienteEntrada['id'] ?? 0),
                'numero' => (string) ($faturaEntrada['invoicenum'] ?? $invoiceId),
                'status' => (string) ($faturaEntrada['status'] ?? 'Unpaid'),
                'emitida' => (string) ($faturaEntrada['date'] ?? now()->format('Y-m-d')),
                'vencimento' => (string) ($faturaEntrada['duedate'] ?? now()->addDays(5)->format('Y-m-d')),
                'paga_em' => (string) ($faturaEntrada['datepaid'] ?? ''),
                'subtotal_cents' => $totalCents,
                'total_cents' => $totalCents,
                'saldo_cents' => ($faturaEntrada['status'] ?? '') === 'Paid' ? 0 : $saldoCents,
                'metodo' => (string) ($faturaEntrada['gateway_module'] ?? ''),
                'metodo_rotulo' => (string) ($faturaEntrada['gateway_display_name'] ?? 'Gateway WHMCS'),
                'gateway_tipo' => (string) ($faturaEntrada['gateway_type'] ?? 'gateway'),
                'pix_copia_cola' => (string) ($faturaEntrada['pix_copia_cola'] ?? ''),
                'linha_digitavel' => (string) ($faturaEntrada['linha_digitavel'] ?? ''),
                'codigo_barras' => (string) ($faturaEntrada['codigo_barras'] ?? ''),
                'nosso_numero' => (string) ($faturaEntrada['nosso_numero'] ?? ''),
                'checkout_url' => ((string) ($faturaEntrada['checkout_url'] ?? '') ?: route('portal.faturas')),
                'url' => ((string) ($faturaEntrada['checkout_url'] ?? '') ?: route('portal.faturas')),
                'cliente' => $clienteEntrada,
                'itens' => is_array($faturaEntrada['itens'] ?? null) ? $faturaEntrada['itens'] : [],
                'transacoes' => is_array($faturaEntrada['transacoes'] ?? null) ? $faturaEntrada['transacoes'] : [],
                'observacoes' => (string) ($faturaEntrada['notes'] ?? ''),
            ];
        }

        // Espelha sempre a fatura no banco local para manter CRM e histórico atualizados
        $faturaLocal = $whmcs->conciliarFaturaLocal($dadosFatura);

        $numeroFatura = (string) ($dadosFatura['numero'] ?? $invoiceId);
        $valorFormatado = 'R$ '.number_format(((int) ($dadosFatura['total_cents'] ?? 0)) / 100, 2, ',', '.');
        $pedidosAtualizados = $this->conciliarPedidosLocaisPorFatura($invoiceId, $numeroFatura, $evento, $dadosFatura);

        $eventosSemEmail = ['InvoiceModified', 'UpdateInvoiceTotal', 'InvoiceUnpaid', 'InvoiceCancelled', 'InvoiceRefunded', 'AddInvoicePayment'];
        if ($request->boolean('apenas_espelho') || in_array($evento, $eventosSemEmail, true)) {
            return response()->json([
                'ok' => true,
                'evento' => $evento,
                'invoiceid' => $invoiceId,
                'espelhado' => $faturaLocal !== null,
                'pedidos_atualizados' => $pedidosAtualizados,
            ], 200);
        }

        $emailDestino = trim((string) ($dadosFatura['cliente']['email'] ?? $clienteEntrada['email'] ?? ''));
        if ($emailDestino === '' || ! filter_var($emailDestino, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['erro' => 'E-mail do cliente ausente na fatura.'], 422);
        }

        $chaveTemplate = match ($evento) {
            'InvoicePaymentReminder' => 'fatura_lembrete_vencimento',
            'InvoicePaid' => 'fatura_confirmada_whmcs',
            default => 'fatura_pdf_anexo',
        };

        $vencimento = $dadosFatura['vencimento'] ?? '';
        if ($vencimento instanceof CarbonInterface) {
            $vencimento = $vencimento->format('d/m/Y');
        }

        $anexos = $chaveTemplate === 'fatura_pdf_anexo'
            ? [[
                'tipo' => 'fatura_pdf',
                'nome' => 'fatura-'.$numeroFatura.'.pdf',
                'dados' => $dadosFatura,
            ]]
            : [];

        $itemFila = $fila->enfileirarTemplate($chaveTemplate, $emailDestino, [
            'cliente_nome' => (string) ($dadosFatura['cliente']['nome'] ?? 'Cliente'),
            'fatura_numero' => $numeroFatura,
            'fatura_valor' => $valorFormatado,
            'fatura_vencimento' => (string) $vencimento,
            'fatura_url' => ((string) ($dadosFatura['checkout_url'] ?? $dadosFatura['url'] ?? '') ?: route('portal.faturas')),
            'gateway_nome' => (string) ($dadosFatura['metodo_rotulo'] ?? 'Gateway WHMCS'),
            'pix_copia_cola' => (string) ($dadosFatura['pix_copia_cola'] ?? 'Disponível no PDF anexo e no Portal'),
            'linha_digitavel' => (string) ($dadosFatura['linha_digitavel'] ?? ''),
            'data_pagamento' => now()->format('d/m/Y H:i'),
        ], [
            'nome' => (string) ($dadosFatura['cliente']['nome'] ?? ''),
            'anexos' => $anexos,
            'prioridade' => 3,
            'metadados' => [
                'origem' => 'whmcs_webhook',
                'evento' => $evento,
                'whmcs_invoice_id' => $invoiceId,
            ],
        ]);

        if ($evento === 'InvoicePaid') {
            Notifica::disparar(
                'whmcs_fatura_paga',
                "Fatura #{$numeroFatura} paga no WHMCS",
                'Pagamento de '.$valorFormatado.' confirmado para '.((string) ($dadosFatura['cliente']['nome'] ?? $emailDestino)).' via '.((string) ($dadosFatura['metodo_rotulo'] ?? 'Gateway WHMCS')).'.',
                null,
                [
                    'invoiceid' => $invoiceId,
                    'numero' => $numeroFatura,
                    'valor' => $valorFormatado,
                    'gateway' => (string) ($dadosFatura['metodo_rotulo'] ?? ''),
                    'pedidos_atualizados' => $pedidosAtualizados,
                ],
                'whmcs_pago:'.$invoiceId
            );
        }

        return response()->json([
            'ok' => true,
            'fila_id' => $itemFila->id,
            'template' => $chaveTemplate,
            'agendado_para' => $itemFila->agendado_para?->toIso8601String(),
            'espelhado' => $faturaLocal !== null,
            'pedidos_atualizados' => $pedidosAtualizados,
        ], 202);
    }

    /**
     * Atualiza pedidos da Loja Virtual / Telegram vinculados à fatura WHMCS.
     *
     * @param  array<string, mixed>  $dadosFatura
     */
    private function conciliarPedidosLocaisPorFatura(
        int $invoiceId,
        string $numeroFatura,
        string $evento,
        array $dadosFatura
    ): int {
        $pedidos = Order::where('whmcs_invoice_id', $invoiceId)->get();
        if ($pedidos->isEmpty()) {
            return 0;
        }

        $atualizados = 0;

        foreach ($pedidos as $pedido) {
            if ($evento === 'InvoicePaid' && $pedido->status === 'pendente') {
                $gateway = (string) ($dadosFatura['metodo_rotulo'] ?? $pedido->whmcs_gateway ?: 'WHMCS');
                $pedido->registrarStatus('pago', "Pagamento confirmado automaticamente via webhook WHMCS ({$gateway} · Fatura #{$numeroFatura}).");
                $atualizados++;
            } elseif (in_array($evento, ['InvoiceCancelled', 'InvoiceRefunded'], true) && $pedido->status === 'pendente') {
                $rotulo = $evento === 'InvoiceRefunded' ? 'reembolsada' : 'cancelada';
                $pedido->registrarStatus('cancelado', "Pedido cancelado automaticamente: fatura #{$numeroFatura} foi {$rotulo} no WHMCS.");
                $atualizados++;
            }
        }

        return $atualizados;
    }
}
