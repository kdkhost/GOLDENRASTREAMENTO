<?php

namespace App\Services\Telegram;

use App\Models\TelegramComunidadePost;
use App\Models\TelegramSessao;
use Illuminate\Support\Str;

/**
 * Orquestrador único das mensagens, comandos e callbacks recebidos pelo Bot do Telegram.
 */
final class BotAtendedor
{
    public function __construct(
        private readonly TelegramBotApi $api,
        private readonly FluxoFaturaWhmcs $fatura,
        private readonly FluxoContaUsuario $conta,
        private readonly FluxoLojaTelegram $loja,
        private readonly FluxoEntregas $entregas,
    ) {}

    /** @param array<string, mixed> $update */
    public function processarAtualizacao(array $update): void
    {
        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            $this->tratarCallback($update['callback_query']);

            return;
        }

        if (isset($update['message']) && is_array($update['message'])) {
            $this->tratarMensagem($update['message']);
        }
    }

    /** @param array<string, mixed> $callback */
    private function tratarCallback(array $callback): void
    {
        $callbackId = (string) ($callback['id'] ?? '');
        $acao = trim((string) ($callback['data'] ?? ''));
        $mensagem = (array) ($callback['message'] ?? []);
        $chat = (array) ($mensagem['chat'] ?? []);
        $chatId = (string) ($chat['id'] ?? '');
        $from = (array) ($callback['from'] ?? []);

        $this->api->responderCallback($callbackId);

        if ($chatId === '' || $acao === '') {
            return;
        }

        $sessao = $this->obterSessao($chatId, $from);

        if ($acao === 'menu:inicio') {
            $sessao->encerrarFluxo();
            $this->enviarBoasVindas($sessao);

            return;
        }

        if ($acao === 'menu:ajuda') {
            $sessao->encerrarFluxo();
            $this->enviarAjuda($chatId);

            return;
        }

        if ($acao === 'menu:comunidade') {
            $sessao->encerrarFluxo();
            $this->enviarComunidade($chatId);

            return;
        }

        if ($acao === 'menu:fatura' || str_starts_with($acao, 'fatura:')) {
            $this->fatura->processarCallback($sessao, $acao);

            return;
        }

        if ($acao === 'menu:conta' || str_starts_with($acao, 'conta:')) {
            $acaoFinal = $acao === 'menu:conta' ? '' : $acao;
            if ($acaoFinal === '') {
                $sessao->encerrarFluxo();
                $this->conta->mostrar($sessao);
            } else {
                $this->conta->processarCallback($sessao, $acaoFinal);
            }

            return;
        }

        if ($acao === 'menu:loja' || str_starts_with($acao, 'loja:') || str_starts_with($acao, 'prod:') || str_starts_with($acao, 'comprar:')) {
            $acaoLoja = $acao === 'menu:loja' ? 'loja:lista:0' : $acao;
            $this->loja->processarCallback($sessao, $acaoLoja);

            return;
        }

        if ($acao === 'menu:entregas' || str_starts_with($acao, 'entrega:')) {
            if ($acao === 'menu:entregas') {
                $this->entregas->iniciar($sessao);
            } else {
                $this->entregas->processarCallback($sessao, $acao);
            }
        }
    }

    /** @param array<string, mixed> $mensagem */
    private function tratarMensagem(array $mensagem): void
    {
        $chat = (array) ($mensagem['chat'] ?? []);
        $chatId = (string) ($chat['id'] ?? '');
        $tipoChat = (string) ($chat['type'] ?? 'private');
        $from = (array) ($mensagem['from'] ?? []);

        if ($chatId === '') {
            return;
        }

        // Saudação automática quando novos participantes entram na comunidade ativa
        if (! empty($mensagem['new_chat_members']) && is_array($mensagem['new_chat_members'])) {
            $this->saudarNovosMembrosComunidade($chatId, $mensagem['new_chat_members']);

            return;
        }

        $texto = trim((string) ($mensagem['text'] ?? ''));
        if ($texto === '') {
            return;
        }

        // Em grupos/canais, responde apenas comandos direcionados (/loja, /comunidade, /fatura...)
        if ($tipoChat !== 'private') {
            if (str_starts_with($texto, '/')) {
                $this->tratarComandoEmGrupo($chatId, $texto);
            }

            return;
        }

        $sessao = $this->obterSessao($chatId, $from);

        if (str_starts_with($texto, '/')) {
            $this->tratarComandoPrivado($sessao, $texto);

            return;
        }

        if ($sessao->fluxo !== null) {
            match ($sessao->fluxo) {
                FluxoFaturaWhmcs::FLUXO => $this->fatura->processarTexto($sessao, $texto),
                FluxoContaUsuario::FLUXO_CADASTRO, FluxoContaUsuario::FLUXO_VINCULAR => $this->conta->processarTexto($sessao, $texto),
                FluxoLojaTelegram::FLUXO => $this->loja->processarTexto($sessao, $texto),
                FluxoEntregas::FLUXO => $this->entregas->processarTexto($sessao, $texto),
                default => $this->enviarBoasVindas($sessao),
            };

            return;
        }

        $this->tratarIntencaoLivre($sessao, $texto);
    }

    private function tratarComandoPrivado(TelegramSessao $sessao, string $texto): void
    {
        $partes = preg_split('/\s+/', trim($texto), 2) ?: [];
        $comandoBruto = Str::lower((string) ($partes[0] ?? ''));
        $comando = Str::before($comandoBruto, '@');
        $argumento = trim((string) ($partes[1] ?? ''));

        if ($comando === '/start' && $argumento !== '') {
            if (str_starts_with($argumento, 'prod_')) {
                $this->loja->mostrarProduto((string) $sessao->chat_id, substr($argumento, 5));

                return;
            }
            if (str_starts_with($argumento, 'rastrear_')) {
                $this->entregas->consultarCodigo($sessao, substr($argumento, 9), false);

                return;
            }
            if ($argumento === 'fatura') {
                $this->fatura->iniciar($sessao);

                return;
            }
            if ($argumento === 'conta') {
                $this->conta->mostrar($sessao);

                return;
            }
        }

        match ($comando) {
            '/start', '/menu', '/cancelar' => (function () use ($sessao): void {
                $sessao->encerrarFluxo();
                $this->enviarBoasVindas($sessao);
            })(),
            '/fatura', '/2via', '/boleto' => $this->fatura->iniciar($sessao),
            '/loja', '/produtos', '/comprar' => $this->loja->listarCatalogo($sessao),
            '/entregas', '/rastrear', '/pedidos' => $argumento !== ''
                ? $this->entregas->consultarCodigo($sessao, $argumento, false)
                : $this->entregas->iniciar($sessao),
            '/conta', '/cadastro' => (function () use ($sessao): void {
                $sessao->encerrarFluxo();
                $this->conta->mostrar($sessao);
            })(),
            '/comunidade' => $this->enviarComunidade((string) $sessao->chat_id),
            '/ajuda', '/help' => $this->enviarAjuda((string) $sessao->chat_id),
            default => $this->enviarBoasVindas($sessao),
        };
    }

    private function tratarComandoEmGrupo(string $chatId, string $texto): void
    {
        $comando = Str::before(Str::lower(strtok($texto, " \n\t") ?: ''), '@');

        if (! in_array($comando, ['/start', '/loja', '/fatura', '/entregas', '/conta', '/comunidade', '/ajuda'], true)) {
            return;
        }

        $urlBot = $this->api->urlBot();
        $teclado = [];
        if ($urlBot !== null) {
            $teclado[] = [
                ['text' => '🤖 Abrir Atendimento no Privado', 'url' => $urlBot],
                ['text' => '🛒 Ver Produtos no Bot', 'url' => $this->api->urlBot() ?? $urlBot],
            ];
        } else {
            $teclado[] = [['text' => '🌐 Visitar Loja Golden', 'url' => route('site.loja.index')]];
        }

        $this->api->enviarMensagem(
            $chatId,
            '👋 Para emitir <b>2ª via WHMCS</b>, <b>comprar rastreadores</b>, <b>criar conta</b> ou <b>rastrear entregas</b> com privacidade, fale comigo no chat privado do bot!',
            $teclado
        );
    }

    private function tratarIntencaoLivre(TelegramSessao $sessao, string $texto): void
    {
        $limpo = Str::lower((string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto));

        if (preg_match('/\b(fatura|boleto|2\s*via|segunda\s*via|cobranca|pix|whmcs)\b/', $limpo) === 1) {
            $this->fatura->iniciar($sessao);

            return;
        }

        if (preg_match('/\b(entrega|rastrear|rastreio|pedido|correios|encomenda)\b/', $limpo) === 1) {
            $this->entregas->iniciar($sessao);

            return;
        }

        if (preg_match('/\b(loja|produto|produtos|rastreador|comprar|chip|plano|preco)\b/', $limpo) === 1) {
            $this->loja->listarCatalogo($sessao);

            return;
        }

        if (preg_match('/\b(conta|cadastro|cadastrar|vincular|entrar|login)\b/', $limpo) === 1) {
            $this->conta->mostrar($sessao);

            return;
        }

        if (preg_match('/\b(comunidade|grupo|canal|novidade)\b/', $limpo) === 1) {
            $this->enviarComunidade((string) $sessao->chat_id);

            return;
        }

        $this->enviarBoasVindas($sessao);
    }

    private function enviarBoasVindas(TelegramSessao $sessao): void
    {
        $chatId = (string) $sessao->chat_id;
        $cliente = $sessao->clienteVinculado();
        $nome = $cliente?->nome ?: $sessao->telegram_nome ?: 'cliente';
        $primeiroNome = Str::before(trim($nome), ' ');

        $saudacao = "👋 Olá, <b>{$this->esc($primeiroNome)}</b>! Seja bem-vindo(a) ao atendimento oficial da <b>Golden Rastreamento</b>.\n\n"
            ."Aqui no Telegram você resolve tudo direto:\n"
            ."• 📄 <b>2ª Via de Faturas WHMCS</b> com conferência segura\n"
            ."• 🛒 <b>Loja com foto e compra imediata</b>\n"
            ."• 📦 <b>Acompanhamento de entregas</b> passo a passo\n"
            ."• 👤 <b>Criação e vínculo de conta</b>\n"
            .'• 👥 <b>Comunidade Ativa Golden</b>';

        $urlComunidade = $this->api->urlComunidade();
        $this->api->enviarMensagem($chatId, $saudacao, TecladoTelegram::menuPrincipal($urlComunidade ?: null));
    }

    private function enviarComunidade(string $chatId): void
    {
        $urlComunidade = $this->api->urlComunidade();
        $ultimos = TelegramComunidadePost::where('status', 'enviado')->latest('enviado_em')->limit(3)->get();

        $linhas = [
            '👥 <b>Comunidade Oficial Golden Rastreamento</b>',
            '',
            'Participe do nosso grupo/canal ativo para receber ofertas de rastreadores, novidades da plataforma, dicas de segurança e avisos em primeira mão.',
        ];

        if ($ultimos->isNotEmpty()) {
            $linhas[] = "\n📣 <b>Destaques recentes da comunidade:</b>";
            foreach ($ultimos as $post) {
                $data = $post->enviado_em ? $post->enviado_em->format('d/m') : '';
                $linhas[] = '• '.($data !== '' ? "[{$data}] " : '').'<b>'.$this->esc($post->titulo).'</b>';
            }
        }

        $teclado = [];
        if ($urlComunidade !== '') {
            $teclado[] = [['text' => '🚀 Entrar na Comunidade Agora', 'url' => $urlComunidade]];
        }
        $teclado[] = [
            ['text' => '🛒 Ver Ofertas da Loja', 'callback_data' => 'menu:loja'],
            ['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio'],
        ];

        $this->api->enviarMensagem($chatId, implode("\n", $linhas), $teclado);
    }

    private function enviarAjuda(string $chatId): void
    {
        $texto = "❓ <b>Comandos rápidos disponíveis</b>\n\n"
            ."• /fatura — Emitir 2ª via da fatura WHMCS (PDF + Pix)\n"
            ."• /loja — Ver catálogo com fotos e comprar pelo Telegram\n"
            ."• /entregas — Acompanhar status e rastreio dos seus pedidos\n"
            ."• /conta — Criar conta no portal/WHMCS ou vincular cadastro\n"
            ."• /comunidade — Acessar a comunidade oficial e novidades\n"
            .'• /menu — Voltar ao menu principal';

        $this->api->enviarMensagem($chatId, $texto, TecladoTelegram::menuPrincipal($this->api->urlComunidade() ?: null));
    }

    /** @param array<int, array<string, mixed>> $novosMembros */
    private function saudarNovosMembrosComunidade(string $chatId, array $novosMembros): void
    {
        $nomes = [];
        foreach ($novosMembros as $membro) {
            if (! is_array($membro) || ! empty($membro['is_bot'])) {
                continue;
            }
            $n = trim((string) ($membro['first_name'] ?? ''));
            if ($n !== '') {
                $nomes[] = $this->esc($n);
            }
        }

        if ($nomes === []) {
            return;
        }

        $lista = implode(', ', $nomes);
        $urlBot = $this->api->urlBot();
        $teclado = [];
        if ($urlBot !== null) {
            $teclado[] = [
                ['text' => '🛒 Loja no Bot', 'url' => $urlBot],
                ['text' => '📄 2ª Via WHMCS', 'url' => $this->api->urlBot('fatura') ?? $urlBot],
            ];
            $teclado[] = [
                ['text' => '👤 Criar Conta', 'url' => $this->api->urlBot('conta') ?? $urlBot],
                ['text' => '🌐 Visitar Site', 'url' => route('site.home')],
            ];
        } else {
            $teclado[] = [['text' => '🌐 Visitar Loja Oficial', 'url' => route('site.loja.index')]];
        }

        $this->api->enviarMensagem(
            $chatId,
            "👋 Seja muito bem-vindo(a) à <b>Comunidade Golden Rastreamento</b>, <b>{$lista}</b>!\n\n"
                .'Por aqui compartilhamos novidades, suporte da plataforma, rastreadores e promoções exclusivas. Para atendimento privado (faturas, compras e entregas), chame nosso bot nos botões abaixo!',
            $teclado
        );
    }

    /** @param array<string, mixed> $from */
    private function obterSessao(string $chatId, array $from): TelegramSessao
    {
        $sessao = TelegramSessao::firstOrCreate(
            ['chat_id' => $chatId],
            [
                'telegram_user_id' => isset($from['id']) ? (string) $from['id'] : null,
                'telegram_username' => isset($from['username']) ? (string) $from['username'] : null,
                'telegram_nome' => trim(((string) ($from['first_name'] ?? '')).' '.((string) ($from['last_name'] ?? ''))) ?: null,
                'ultimo_contato_em' => now(),
            ]
        );

        $sessao->forceFill([
            'telegram_user_id' => isset($from['id']) ? (string) $from['id'] : $sessao->telegram_user_id,
            'telegram_username' => isset($from['username']) ? (string) $from['username'] : $sessao->telegram_username,
            'telegram_nome' => (trim(((string) ($from['first_name'] ?? '')).' '.((string) ($from['last_name'] ?? ''))) ?: $sessao->telegram_nome),
            'ultimo_contato_em' => now(),
        ])->saveQuietly();

        return $sessao;
    }

    private function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
