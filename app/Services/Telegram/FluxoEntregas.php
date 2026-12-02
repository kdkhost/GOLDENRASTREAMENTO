<?php

namespace App\Services\Telegram;

use App\Models\Order;
use App\Models\TelegramSessao;
use App\Services\RastreioEncomendaService;

/**
 * Consulta e acompanhamento em tempo real de pedidos e entregas pelo Telegram.
 */
final class FluxoEntregas
{
    public const FLUXO = 'entrega';

    public function __construct(
        private readonly TelegramBotApi $api,
        private readonly RastreioEncomendaService $rastreio,
    ) {}

    public function iniciar(TelegramSessao $sessao): void
    {
        $chatId = (string) $sessao->chat_id;
        $cliente = $sessao->clienteVinculado();

        if ($cliente !== null) {
            $pedidos = $cliente->orders()->latest()->limit(5)->get();

            if ($pedidos->isNotEmpty()) {
                $botoes = [];
                foreach ($pedidos as $pedido) {
                    $status = $pedido->statusLabel();
                    $rastreio = $pedido->codigo_rastreio ? " · {$pedido->codigo_rastreio}" : '';
                    $botoes[] = [[
                        'text' => "📦 {$pedido->numero} ({$status}{$rastreio})",
                        'callback_data' => 'entrega:pedido:'.$pedido->numero,
                    ]];
                }
                $botoes[] = [['text' => '🔍 Consultar outro código / pedido', 'callback_data' => 'entrega:outro']];
                $botoes[] = [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']];

                $sessao->encerrarFluxo();
                $this->api->enviarMensagem(
                    $chatId,
                    "📦 <b>Acompanhamento de Entregas</b>\n\nSelecione um dos seus pedidos ou consulte outro código:",
                    $botoes
                );

                return;
            }
        }

        $sessao->iniciarFluxo(self::FLUXO, 'codigo', [], 15);
        $this->api->enviarMensagem(
            $chatId,
            "📦 <b>Acompanhar Entrega</b>\n\nEnvie o <b>código de rastreio</b> (ex: <code>BR123456789BR</code>) ou o <b>número do pedido</b> (ex: <code>GR26-00001</code>):",
            TecladoTelegram::cancelar()
        );
    }

    public function processarCallback(TelegramSessao $sessao, string $acao): void
    {
        $chatId = (string) $sessao->chat_id;

        if ($acao === 'entrega:outro') {
            $sessao->iniciarFluxo(self::FLUXO, 'codigo', [], 15);
            $this->api->enviarMensagem(
                $chatId,
                '🔍 Envie o <b>código de rastreio</b> ou o <b>número do pedido</b>:',
                TecladoTelegram::cancelar()
            );

            return;
        }

        if (str_starts_with($acao, 'entrega:pedido:')) {
            $identificador = substr($acao, strlen('entrega:pedido:'));
            $this->consultarCodigo($sessao, $identificador, false);

            return;
        }

        if (str_starts_with($acao, 'entrega:atualizar:')) {
            $identificador = substr($acao, strlen('entrega:atualizar:'));
            $this->consultarCodigo($sessao, $identificador, true);
        }
    }

    public function processarTexto(TelegramSessao $sessao, string $texto): void
    {
        $identificador = strtoupper(trim($texto));
        if (mb_strlen($identificador) < 4) {
            $this->api->enviarMensagem((string) $sessao->chat_id, 'Informe um código de rastreio ou número de pedido válido:', TecladoTelegram::cancelar());

            return;
        }

        $this->consultarCodigo($sessao, $identificador, false);
    }

    public function consultarCodigo(TelegramSessao $sessao, string $identificador, bool $forcarAtualizacao = false): void
    {
        $chatId = (string) $sessao->chat_id;
        $termo = strtoupper(trim($identificador));
        $cliente = $sessao->clienteVinculado();

        $pedido = Order::with('histories')
            ->where('numero', $termo)
            ->orWhere('codigo_rastreio', $termo)
            ->first();

        $eCodigoRastreioPublico = $pedido !== null && strtoupper((string) $pedido->codigo_rastreio) === $termo;
        $pertenceAoCliente = $pedido !== null && $cliente !== null && (int) $pedido->customer_id === (int) $cliente->id;

        if ($pedido === null) {
            // Pode ser um código direto de transportadora sem pedido vinculado
            $dados = $this->rastreio->rastrear($termo, $forcarAtualizacao);
            $eventos = (array) ($dados['eventos'] ?? []);
            if ($eventos === []) {
                $sessao->encerrarFluxo();
                $this->api->enviarMensagem(
                    $chatId,
                    "❌ Não encontrei informações de entrega para <code>{$this->esc($termo)}</code>. Confira o código ou faça vínculo da sua conta.",
                    TecladoTelegram::menuPrincipal()
                );

                return;
            }
            $this->enviarResumoEventos($sessao, $termo, $dados, null);

            return;
        }

        // Segurança: sem conta vinculada dona do pedido, aceita pesquisa direta pelo código de rastreio
        // da transportadora (como a consulta pública /rastreamento), sem expor dados cadastrais pelo nº de pedido.
        if (! $pertenceAoCliente && ! $eCodigoRastreioPublico) {
            $sessao->encerrarFluxo();
            $this->api->enviarMensagem(
                $chatId,
                "🔒 O pedido <b>{$this->esc($pedido->numero)}</b> não está vinculado a este Telegram.\n\n"
                    .'Para acompanhar pedidos pelo número, vincule sua conta em <b>👤 Minha Conta</b> ou informe o <b>código de rastreio</b> dos Correios/transportadora.',
                [
                    [['text' => '🔗 Vincular Minha Conta', 'callback_data' => 'menu:conta']],
                    [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']],
                ]
            );

            return;
        }

        $chaveConsulta = $pedido->codigo_rastreio ?: $pedido->numero;
        $dados = $this->rastreio->rastrear($chaveConsulta, $forcarAtualizacao);
        $this->enviarResumoEventos($sessao, $chaveConsulta, $dados, $pertenceAoCliente ? $pedido : null);
    }

    /** @param array<string, mixed> $dados */
    private function enviarResumoEventos(TelegramSessao $sessao, string $identificador, array $dados, ?Order $pedido): void
    {
        $chatId = (string) $sessao->chat_id;
        $sessao->encerrarFluxo();

        $linhas = ['📦 <b>Rastreamento da Entrega</b>', ''];
        if ($pedido !== null) {
            $linhas[] = '• <b>Pedido:</b> '.$this->esc($pedido->numero).' — <b>'.$this->esc($pedido->statusLabel()).'</b>';
            $linhas[] = '• <b>Transportadora:</b> '.$this->esc($pedido->transportadoraLabel());
            if ($pedido->codigo_rastreio) {
                $linhas[] = '• <b>Código de rastreio:</b> <code>'.$this->esc((string) $pedido->codigo_rastreio).'</code>';
            }
        } else {
            $linhas[] = '• <b>Objeto:</b> <code>'.$this->esc($identificador).'</code>';
            $linhas[] = '• <b>Situação:</b> '.$this->esc((string) ($dados['status'] ?? 'Em acompanhamento'));
        }

        $eventos = array_slice((array) ($dados['eventos'] ?? []), 0, 5);
        if ($eventos !== []) {
            $linhas[] = "\n📍 <b>Últimas movimentações:</b>";
            foreach ($eventos as $ev) {
                $dataHora = trim(((string) ($ev['data'] ?? '')).' '.((string) ($ev['hora'] ?? '')));
                $titulo = (string) ($ev['status'] ?? ($ev['titulo'] ?? 'Atualização'));
                $local = (string) ($ev['local'] ?? '');
                $detalhe = (string) ($ev['detalhe'] ?? ($ev['descricao'] ?? ''));

                $linha = '• '.($dataHora !== '' ? "<b>{$this->esc($dataHora)}</b> — " : '').$this->esc($titulo);
                if ($local !== '') {
                    $linha .= ' ('.$this->esc($local).')';
                }
                if ($detalhe !== '') {
                    $linha .= "\n  <i>".$this->esc($detalhe).'</i>';
                }
                $linhas[] = $linha;
            }
        } elseif ($pedido !== null) {
            $linhas[] = "\n⏳ Pedido registrado. Assim que houver novas paradas na transportadora, você também receberá atualização automática aqui no Telegram.";
        }

        $urlSite = $pedido !== null ? $pedido->rastreioUrl() : route('site.rastreio.show', ['codigo' => $identificador]);

        $teclado = [
            [
                ['text' => '🔄 Atualizar rastreio', 'callback_data' => 'entrega:atualizar:'.($pedido?->numero ?? $identificador)],
                ['text' => '🌐 Abrir no Site', 'url' => $urlSite],
            ],
            [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']],
        ];

        $this->api->enviarMensagem($chatId, implode("\n", $linhas), $teclado);
    }

    private function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
