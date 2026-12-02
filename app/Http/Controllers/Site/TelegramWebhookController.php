<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Telegram\BotAtendedor;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook autenticado da Telegram Bot API.
 *
 * Valida o cabeçalho `X-Telegram-Bot-Api-Secret-Token` antes de despachar
 * mensagens, comandos, vendas, 2ª via WHMCS, criação de conta e entregas.
 */
class TelegramWebhookController extends Controller
{
    public function receber(
        Request $request,
        TelegramBotApi $api,
        BotAtendedor $bot
    ): JsonResponse {
        $segredoEsperado = $api->webhookSegredo();
        $segredoRecebido = trim((string) $request->header('X-Telegram-Bot-Api-Secret-Token', ''));

        if ($segredoEsperado === '' || $segredoRecebido === '' || ! hash_equals($segredoEsperado, $segredoRecebido)) {
            return response()->json(['erro' => 'Segredo do webhook do Telegram inválido.'], 401);
        }

        $payload = $request->all();
        if (is_array($payload) && $payload !== []) {
            $bot->processarAtualizacao($payload);
        }

        return response()->json(['ok' => true]);
    }
}
