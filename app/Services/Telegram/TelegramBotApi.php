<?php

namespace App\Services\Telegram;

use App\Support\ChavesDeIntegracao;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cliente HTTP único para a Telegram Bot API.
 *
 * Centraliza envio de mensagens, fotos de produtos (por arquivo local ou URL),
 * documentos PDF (2ª via WHMCS), teclados inline, configuração de webhook e comandos.
 */
class TelegramBotApi
{
    public const BASE_URL = 'https://api.telegram.org';

    public function token(): string
    {
        return trim((string) (ChavesDeIntegracao::vigente('notificacoes_telegram_token') ?: config('services.telegram.bot_token', '')));
    }

    public function botUsername(): string
    {
        return ltrim(trim((string) (ChavesDeIntegracao::vigente('telegram_bot_username') ?: config('services.telegram.bot_username', ''))), '@');
    }

    public function chatEquipe(): string
    {
        return trim((string) (ChavesDeIntegracao::vigente('notificacoes_telegram_chat_id') ?: config('services.telegram.chat_id', '')));
    }

    public function chatComunidade(): string
    {
        return trim((string) (ChavesDeIntegracao::vigente('telegram_comunidade_chat_id') ?: config('services.telegram.community_chat_id', '')));
    }

    public function urlComunidade(): string
    {
        return trim((string) (ChavesDeIntegracao::vigente('telegram_comunidade_url') ?: config('services.telegram.community_url', '')));
    }

    public function webhookSegredo(): string
    {
        return trim((string) (ChavesDeIntegracao::vigente('telegram_webhook_segredo') ?: config('services.telegram.webhook_secret', '')));
    }

    public function obterOuGerarSegredoWebhook(): string
    {
        $atual = $this->webhookSegredo();

        if ($atual !== '') {
            return $atual;
        }

        $gerado = Str::random(48);
        ChavesDeIntegracao::guardar('telegram_webhook_segredo', $gerado);

        return $gerado;
    }

    public function configurado(): bool
    {
        return $this->token() !== '';
    }

    public function urlBot(?string $startParam = null): ?string
    {
        $username = $this->botUsername();

        if ($username === '') {
            return null;
        }

        $base = "https://t.me/{$username}";

        return $startParam !== null && $startParam !== ''
            ? $base.'?start='.urlencode($startParam)
            : $base;
    }

    /**
     * @param  array<int, array<int, array<string, mixed>>>  $tecladoInline
     * @param  array<string, mixed>  $opcoes
     * @return array<string, mixed>|null
     */
    public function enviarMensagem(
        string $chatId,
        string $textoHtml,
        array $tecladoInline = [],
        array $opcoes = []
    ): ?array {
        $payload = array_merge([
            'chat_id' => $chatId,
            'text' => mb_substr($textoHtml, 0, 4096),
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => false,
        ], $opcoes);

        if ($tecladoInline !== []) {
            $payload['reply_markup'] = ['inline_keyboard' => $tecladoInline];
        }

        return $this->chamarJson('sendMessage', $payload);
    }

    /**
     * @param  array<int, array<int, array<string, mixed>>>  $tecladoInline
     * @return array<string, mixed>|null
     */
    public function enviarFoto(
        string $chatId,
        string $imagemOrigem,
        string $legendaHtml,
        array $tecladoInline = []
    ): ?array {
        $token = $this->token();

        if ($token === '') {
            return null;
        }

        $legendaCurta = mb_substr($legendaHtml, 0, 1024);
        $replyMarkup = $tecladoInline !== [] ? json_encode(['inline_keyboard' => $tecladoInline], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $arquivoLocal = $this->resolverArquivoLocal($imagemOrigem);

        try {
            if ($arquivoLocal !== null) {
                $midia = $this->prepararFotoParaTelegram($arquivoLocal);
                if ($midia['bytes'] !== '') {
                    $http = Http::connectTimeout(3)->timeout(12)
                        ->attach('photo', $midia['bytes'], $midia['filename']);

                    $campos = [
                        'chat_id' => $chatId,
                        'caption' => $legendaCurta,
                        'parse_mode' => 'HTML',
                    ];
                    if ($replyMarkup !== null) {
                        $campos['reply_markup'] = $replyMarkup;
                    }

                    $res = $http->post($this->endpoint('sendPhoto'), $campos);

                    if ($res->successful() && $res->json('ok') === true) {
                        return (array) $res->json('result', []);
                    }

                    Log::warning('TelegramBotApi: falha no envio multipart de sendPhoto', [
                        'status' => $res->status(),
                        'description' => $res->json('description'),
                        'arquivo' => $midia['filename'],
                    ]);
                }
            }

            $urlPublica = $this->resolverUrlPublica($imagemOrigem);
            if ($urlPublica !== '') {
                $payload = [
                    'chat_id' => $chatId,
                    'photo' => $urlPublica,
                    'caption' => $legendaCurta,
                    'parse_mode' => 'HTML',
                ];
                if ($tecladoInline !== []) {
                    $payload['reply_markup'] = ['inline_keyboard' => $tecladoInline];
                }

                $res = $this->chamarJson('sendPhoto', $payload);
                if ($res !== null) {
                    return $res;
                }
            }
        } catch (Throwable $e) {
            Log::warning('TelegramBotApi: falha ao enviar foto, recorrendo a mensagem.', [
                'erro' => $e->getMessage(),
            ]);
        }

        return $this->enviarMensagem($chatId, $legendaHtml, $tecladoInline);
    }

    /**
     * @param  array<int, array<int, array<string, mixed>>>  $tecladoInline
     * @return array<string, mixed>|null
     */
    public function enviarDocumento(
        string $chatId,
        string $binario,
        string $nomeArquivo,
        string $legendaHtml = '',
        array $tecladoInline = []
    ): ?array {
        $token = $this->token();

        if ($token === '' || $binario === '') {
            return null;
        }

        $campos = [
            'chat_id' => $chatId,
            'parse_mode' => 'HTML',
        ];
        if ($legendaHtml !== '') {
            $campos['caption'] = mb_substr($legendaHtml, 0, 1024);
        }
        if ($tecladoInline !== []) {
            $campos['reply_markup'] = json_encode(['inline_keyboard' => $tecladoInline], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        try {
            $res = Http::connectTimeout(3)
                ->timeout(12)
                ->attach('document', $binario, $nomeArquivo)
                ->post($this->endpoint('sendDocument'), $campos);

            if ($res->successful() && $res->json('ok') === true) {
                return (array) $res->json('result', []);
            }

            Log::warning('TelegramBotApi: resposta negativa em sendDocument.', [
                'status' => $res->status(),
                'body' => $res->body(),
            ]);

            return null;
        } catch (Throwable $e) {
            Log::warning('TelegramBotApi: erro ao enviar documento.', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    public function responderCallback(string $callbackQueryId, string $texto = '', bool $alerta = false): bool
    {
        if ($this->token() === '' || $callbackQueryId === '') {
            return false;
        }

        $payload = [
            'callback_query_id' => $callbackQueryId,
            'show_alert' => $alerta,
        ];
        if ($texto !== '') {
            $payload['text'] = mb_substr($texto, 0, 200);
        }

        return $this->chamarJson('answerCallbackQuery', $payload) !== null;
    }

    /** @return array<string, mixed>|null */
    public function getMe(): ?array
    {
        return $this->chamarJson('getMe');
    }

    /** @return array<string, mixed>|null */
    public function getWebhookInfo(): ?array
    {
        return $this->chamarJson('getWebhookInfo');
    }

    /**
     * @return array{ok: bool, mensagem: string}
     */
    public function registrarWebhookEComandos(string $urlWebhook): array
    {
        if (! $this->configurado()) {
            return ['ok' => false, 'mensagem' => 'Configure e salve o Token do Bot do Telegram primeiro.'];
        }

        $segredo = $this->obterOuGerarSegredoWebhook();

        $resWebhook = $this->chamarDetalhada('setWebhook', [
            'url' => $urlWebhook,
            'secret_token' => $segredo,
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => false,
        ]);

        if (! ($resWebhook['ok'] ?? false)) {
            return [
                'ok' => false,
                'mensagem' => 'Falha ao registrar webhook no Telegram: '.(string) ($resWebhook['description'] ?? 'erro desconhecido'),
            ];
        }

        $this->chamarJson('setMyCommands', [
            'commands' => [
                ['command' => 'start', 'description' => 'Abrir menu principal Golden'],
                ['command' => 'fatura', 'description' => 'Emitir 2ª via da fatura WHMCS'],
                ['command' => 'loja', 'description' => 'Ver produtos e comprar pelo Telegram'],
                ['command' => 'entregas', 'description' => 'Acompanhar pedidos e entregas'],
                ['command' => 'conta', 'description' => 'Criar conta ou vincular cadastro'],
                ['command' => 'comunidade', 'description' => 'Acessar comunidade ativa Golden'],
                ['command' => 'ajuda', 'description' => 'Ver comandos disponíveis'],
            ],
        ]);

        return [
            'ok' => true,
            'mensagem' => 'Webhook e menu de comandos (/start, /fatura, /loja, /entregas, /conta, /comunidade) registrados no Telegram!',
        ];
    }

    /** @return array{ok: bool, mensagem: string} */
    public function removerWebhook(): array
    {
        if (! $this->configurado()) {
            return ['ok' => false, 'mensagem' => 'Bot do Telegram não configurado.'];
        }

        $res = $this->chamarDetalhada('deleteWebhook', ['drop_pending_updates' => false]);

        return ($res['ok'] ?? false)
            ? ['ok' => true, 'mensagem' => 'Webhook do Telegram removido com sucesso.']
            : ['ok' => false, 'mensagem' => 'Falha ao remover webhook: '.(string) ($res['description'] ?? 'erro')];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function chamarJson(string $metodo, array $payload = []): ?array
    {
        $res = $this->chamarDetalhada($metodo, $payload);

        return ($res['ok'] ?? false) ? (array) ($res['result'] ?? []) : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function chamarDetalhada(string $metodo, array $payload = []): array
    {
        $token = $this->token();
        if ($token === '') {
            return ['ok' => false, 'description' => 'Token ausente'];
        }

        try {
            $res = Http::connectTimeout(3)
                ->timeout(10)
                ->post($this->endpoint($metodo), $payload);

            $json = $res->json();

            if (! is_array($json)) {
                return ['ok' => false, 'description' => 'HTTP '.$res->status()];
            }

            if ($res->successful() && ($json['ok'] ?? false) === true) {
                return ['ok' => true, 'result' => $json['result'] ?? []];
            }

            Log::warning("TelegramBotApi: erro em {$metodo}", [
                'status' => $res->status(),
                'description' => $json['description'] ?? null,
            ]);

            return [
                'ok' => false,
                'description' => (string) ($json['description'] ?? 'HTTP '.$res->status()),
            ];
        } catch (Throwable $e) {
            Log::warning("TelegramBotApi: exceção em {$metodo}", ['erro' => $e->getMessage()]);

            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    private function endpoint(string $metodo): string
    {
        return self::BASE_URL.'/bot'.$this->token().'/'.$metodo;
    }

    /** @return array{bytes: string, filename: string} */
    private function prepararFotoParaTelegram(string $caminhoArquivo): array
    {
        $bytes = @file_get_contents($caminhoArquivo);
        if (! is_string($bytes) || $bytes === '') {
            return ['bytes' => '', 'filename' => basename($caminhoArquivo)];
        }

        $ext = strtolower(pathinfo($caminhoArquivo, PATHINFO_EXTENSION));
        if ($ext === 'webp' && function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $img = @imagecreatefromstring($bytes);
            if ($img !== false) {
                $largura = imagesx($img);
                $altura = imagesy($img);
                $tela = imagecreatetruecolor($largura, $altura);
                if ($tela !== false) {
                    $branco = imagecolorallocate($tela, 255, 255, 255);
                    imagefill($tela, 0, 0, $branco);
                    imagealphablending($tela, true);
                    imagecopy($tela, $img, 0, 0, 0, 0, $largura, $altura);

                    ob_start();
                    imagejpeg($tela, null, 90);
                    $jpegBytes = (string) ob_get_clean();

                    imagedestroy($tela);
                    imagedestroy($img);

                    if ($jpegBytes !== '') {
                        return [
                            'bytes' => $jpegBytes,
                            'filename' => pathinfo($caminhoArquivo, PATHINFO_FILENAME).'.jpg',
                        ];
                    }
                } else {
                    imagedestroy($img);
                }
            }
        }

        return ['bytes' => $bytes, 'filename' => basename($caminhoArquivo)];
    }

    private function resolverArquivoLocal(string $origem): ?string
    {
        $bruto = trim($origem);
        if ($bruto === '') {
            return null;
        }

        if (str_starts_with($bruto, 'http://') || str_starts_with($bruto, 'https://')) {
            $hostOrigem = strtolower((string) parse_url($bruto, PHP_URL_HOST));
            $hostApp = strtolower((string) parse_url(url('/'), PHP_URL_HOST));
            if ($hostOrigem === '' || $hostApp === '' || $hostOrigem !== $hostApp) {
                return null;
            }
            $bruto = (string) parse_url($bruto, PHP_URL_PATH);
        }

        $limpo = ltrim(strtok($bruto, '?') ?: '', '/');
        if ($limpo === '') {
            return null;
        }

        $candidatoStorage = str_starts_with($limpo, 'storage/')
            ? substr($limpo, strlen('storage/'))
            : $limpo;

        if ($candidatoStorage !== '' && Storage::disk('public')->exists($candidatoStorage)) {
            $caminho = Storage::disk('public')->path($candidatoStorage);
            if (is_file($caminho)) {
                return $caminho;
            }
        }

        $candidatoPublico = public_path($limpo);
        if (is_file($candidatoPublico)) {
            return $candidatoPublico;
        }

        return null;
    }

    private function resolverUrlPublica(string $origem): string
    {
        $limpo = trim($origem);
        if ($limpo === '') {
            return '';
        }

        if (str_starts_with($limpo, 'http://') || str_starts_with($limpo, 'https://')) {
            return $limpo;
        }

        $semBarra = ltrim($limpo, '/');
        if (! str_starts_with($semBarra, 'storage/') && Storage::disk('public')->exists($semBarra)) {
            return url('storage/'.$semBarra);
        }

        return url($semBarra);
    }
}
