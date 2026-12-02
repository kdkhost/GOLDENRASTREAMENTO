<?php

namespace App\Services\Telegram;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\TelegramSessao;
use App\Services\Assistente\Verificacao;
use App\Services\Whmcs\Cliente as Financeiro;
use App\Support\PortalDoCliente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Criação de conta de usuário e vínculo seguro de cadastros existentes pelo Telegram.
 *
 * Reutiliza `PortalDoCliente` (reaproveitando fichas CRM existentes por CPF/CNPJ ou e-mail)
 * e espelha imediatamente no WHMCS para unificar faturas, pedidos e portal web.
 */
final class FluxoContaUsuario
{
    public const FLUXO_CADASTRO = 'cadastro';

    public const FLUXO_VINCULAR = 'vincular';

    public function __construct(
        private readonly TelegramBotApi $api,
        private readonly Financeiro $financeiro,
    ) {}

    public function mostrar(TelegramSessao $sessao): void
    {
        $chatId = (string) $sessao->chat_id;
        $cliente = $sessao->clienteVinculado();

        if ($cliente !== null) {
            $doc = (string) ($cliente->documento ?? '');
            $docMascarado = strlen($doc) >= 4 ? '***'.substr($doc, -4) : 'Não informado';
            $whmcsTexto = $cliente->whmcs_id ? '#'.$cliente->whmcs_id.' (vinculado)' : 'Ainda não espelhado';

            $texto = "👤 <b>Sua Conta Golden</b>\n\n"
                .'• <b>Nome:</b> '.$this->esc($cliente->nome)."\n"
                .'• <b>E-mail de acesso:</b> '.$this->esc((string) $cliente->emailDeAcesso())."\n"
                ."• <b>Documento:</b> {$docMascarado}\n"
                ."• <b>Sistema WHMCS:</b> {$whmcsTexto}\n\n"
                .'Por aqui você pode emitir 2ª via de faturas, comprar produtos e acompanhar entregas com 1 clique.';

            $teclado = [
                [
                    ['text' => '📄 2ª Via WHMCS', 'callback_data' => 'menu:fatura'],
                    ['text' => '📦 Minhas Entregas', 'callback_data' => 'menu:entregas'],
                ],
                [
                    ['text' => '🛒 Ver Produtos', 'callback_data' => 'menu:loja'],
                    ['text' => '🌐 Abrir Portal Web', 'url' => route('portal.login')],
                ],
                [
                    ['text' => '🔄 Sincronizar WHMCS', 'callback_data' => 'conta:sincronizar'],
                    ['text' => '🔓 Desvincular Telegram', 'callback_data' => 'conta:desvincular'],
                ],
                [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']],
            ];

            $this->api->enviarMensagem($chatId, $texto, $teclado);

            return;
        }

        $texto = "👤 <b>Conta do Cliente · Golden Rastreamento</b>\n\n"
            .'Crie sua conta diretamente pelo Telegram com vínculo automático ao portal e ao WHMCS, ou vincule seu cadastro existente com verificação de segurança.';

        $teclado = [
            [['text' => '🆕 Criar Minha Conta Agora', 'callback_data' => 'conta:criar']],
            [['text' => '🔗 Já Sou Cliente (Vincular Conta)', 'callback_data' => 'conta:vincular']],
            [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']],
        ];

        $this->api->enviarMensagem($chatId, $texto, $teclado);
    }

    public function processarCallback(TelegramSessao $sessao, string $acao): void
    {
        $chatId = (string) $sessao->chat_id;

        if ($acao === 'conta:criar') {
            $sessao->iniciarFluxo(self::FLUXO_CADASTRO, 'nome', [], 25);
            $this->api->enviarMensagem(
                $chatId,
                "🆕 <b>Criar Conta Golden</b>\n\nQual é o seu <b>nome completo</b> (ou razão social)?",
                TecladoTelegram::cancelar()
            );

            return;
        }

        if ($acao === 'conta:vincular') {
            $sessao->iniciarFluxo(self::FLUXO_VINCULAR, 'email', [], Verificacao::minutos());
            $this->api->enviarMensagem(
                $chatId,
                "🔗 <b>Vincular Cadastro Existente</b>\n\nDigite o <b>e-mail</b> da sua conta cadastrada:",
                TecladoTelegram::cancelar()
            );

            return;
        }

        if ($acao === 'conta:senha_auto' && $sessao->fluxo === self::FLUXO_CADASTRO && $sessao->passo === 'senha') {
            $senhaAuto = Str::password(12, letters: true, numbers: true, symbols: false);
            $this->concluirCadastro($sessao, $senhaAuto, true);

            return;
        }

        if ($acao === 'conta:sincronizar') {
            $cliente = $sessao->clienteVinculado();
            if ($cliente === null) {
                $this->mostrar($sessao);

                return;
            }
            $whmcsId = $this->financeiro->espelharCliente($cliente);
            $this->api->enviarMensagem(
                $chatId,
                $whmcsId
                    ? "✅ Cadastro sincronizado com o WHMCS (Cliente #{$whmcsId})."
                    : '⚠️ O WHMCS não respondeu agora ou ainda não está ativo nas configurações.',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        if ($acao === 'conta:desvincular') {
            $cliente = $sessao->clienteVinculado();
            if ($cliente !== null) {
                $cliente->forceFill([
                    'telegram_chat_id' => null,
                    'telegram_username' => null,
                    'telegram_vinculado_em' => null,
                ])->saveQuietly();
            }
            $sessao->forceFill(['customer_id' => null])->saveQuietly();
            $sessao->encerrarFluxo();

            $this->api->enviarMensagem(
                $chatId,
                '🔓 Seu Telegram foi desvinculado da conta com sucesso.',
                TecladoTelegram::menuPrincipal()
            );
        }
    }

    public function processarTexto(TelegramSessao $sessao, string $texto): void
    {
        if ($sessao->fluxoExpirado()) {
            $sessao->encerrarFluxo();
            $this->api->enviarMensagem((string) $sessao->chat_id, '⏱ Tempo esgotado. Vamos recomeçar quando quiser.', TecladoTelegram::menuPrincipal());

            return;
        }

        if ($sessao->fluxo === self::FLUXO_CADASTRO) {
            $this->tratarCadastro($sessao, $texto);

            return;
        }

        if ($sessao->fluxo === self::FLUXO_VINCULAR) {
            $this->tratarVinculo($sessao, $texto);
        }
    }

    private function tratarCadastro(TelegramSessao $sessao, string $texto): void
    {
        $chatId = (string) $sessao->chat_id;
        $dados = (array) ($sessao->dados_json ?? []);
        $limpo = trim($texto);

        switch ($sessao->passo) {
            case 'nome':
                if (mb_strlen($limpo) < 3) {
                    $this->api->enviarMensagem($chatId, 'Informe seu nome completo (pelo menos 3 letras):', TecladoTelegram::cancelar());

                    return;
                }
                $dados['nome'] = mb_substr($limpo, 0, 120);
                $sessao->avancarPasso('email', $dados);
                $this->api->enviarMensagem($chatId, 'Ótimo, <b>'.$this->esc($dados['nome'])."</b>!\nAgora digite o seu <b>e-mail</b>:", TecladoTelegram::cancelar());

                return;

            case 'email':
                $email = Str::lower($limpo);
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $this->api->enviarMensagem($chatId, '❌ E-mail inválido. Digite no formato <code>nome@dominio.com.br</code>:', TecladoTelegram::cancelar());

                    return;
                }
                if (PortalDoCliente::emailEmUso($email)) {
                    $sessao->encerrarFluxo();
                    $this->api->enviarMensagem(
                        $chatId,
                        "ℹ️ O e-mail <b>{$this->esc($email)}</b> já possui conta no Portal Golden! Você pode vincular esta conta ao Telegram com conferência de segurança:",
                        [
                            [['text' => '🔗 Vincular Minha Conta Agora', 'callback_data' => 'conta:vincular']],
                            [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']],
                        ]
                    );

                    return;
                }
                $dados['email'] = $email;
                $sessao->avancarPasso('documento', $dados);
                $this->api->enviarMensagem($chatId, 'Agora informe seu <b>CPF ou CNPJ</b> (somente números ou com pontuação):', TecladoTelegram::cancelar());

                return;

            case 'documento':
                $doc = PortalDoCliente::documento($limpo);
                if (! in_array(strlen($doc), [11, 14], true)) {
                    $this->api->enviarMensagem($chatId, '❌ Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido:', TecladoTelegram::cancelar());

                    return;
                }
                $dados['documento'] = $doc;
                $sessao->avancarPasso('telefone', $dados);
                $this->api->enviarMensagem($chatId, 'Digite seu <b>WhatsApp / Telefone com DDD</b> (ex: 35999998888):', TecladoTelegram::cancelar());

                return;

            case 'telefone':
                $tel = preg_replace('/\D/', '', $limpo) ?: '';
                if (strlen($tel) < 10) {
                    $this->api->enviarMensagem($chatId, '❌ Informe o telefone com DDD (mínimo 10 dígitos):', TecladoTelegram::cancelar());

                    return;
                }
                $dados['telefone'] = $tel;
                $sessao->avancarPasso('senha', $dados);
                $this->api->enviarMensagem(
                    $chatId,
                    'Por último, digite uma <b>senha de acesso ao Portal</b> (mínimo 8 caracteres) ou gere uma senha automática clicando abaixo:',
                    [
                        [['text' => '🔑 Gerar senha automática segura', 'callback_data' => 'conta:senha_auto']],
                        [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']],
                    ]
                );

                return;

            case 'senha':
                if (mb_strlen($limpo) < 8) {
                    $this->api->enviarMensagem($chatId, '❌ A senha precisa ter pelo menos 8 caracteres (ou clique em "Gerar senha automática segura"):', [
                        [['text' => '🔑 Gerar senha automática segura', 'callback_data' => 'conta:senha_auto']],
                        [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']],
                    ]);

                    return;
                }
                $this->concluirCadastro($sessao, $limpo, false);

                return;
        }
    }

    private function concluirCadastro(TelegramSessao $sessao, string $senha, bool $senhaGerada): void
    {
        $chatId = (string) $sessao->chat_id;
        $dados = (array) ($sessao->dados_json ?? []);

        $cliente = DB::transaction(function () use ($sessao, $dados, $senha, $chatId): Customer {
            $ficha = PortalDoCliente::candidatas((string) $dados['documento'], (string) $dados['email'])->first();

            $criada = PortalDoCliente::vincular([
                'nome' => (string) $dados['nome'],
                'email' => (string) $dados['email'],
                'telefone' => (string) $dados['telefone'],
                'documento' => (string) $dados['documento'],
                'password' => $senha,
            ], $ficha);

            $donoExistente = Customer::porTelegramChatId($chatId);
            if ($donoExistente === null || $donoExistente->id === $criada->id) {
                $criada->forceFill([
                    'telegram_chat_id' => $chatId,
                    'telegram_username' => $sessao->telegram_username,
                    'telegram_vinculado_em' => now(),
                ])->saveQuietly();
            }

            $criada->vincularPedidosSemFicha();

            Activity::log(
                'telegram_criou_conta',
                'Conta de cliente criada e vinculada pelo Bot do Telegram.',
                $criada,
                ['chat_id' => $chatId],
                $criada->nome
            );

            return $criada;
        });

        $whmcsId = $this->financeiro->espelharCliente($cliente);

        $sessao->forceFill(['customer_id' => $cliente->id])->saveQuietly();
        $sessao->encerrarFluxo();

        $msg = "🎉 <b>Conta criada e vinculada com sucesso!</b>\n\n"
            .'• <b>Cliente:</b> '.$this->esc($cliente->nome)."\n"
            .'• <b>Login do Portal:</b> '.$this->esc((string) $cliente->emailDeAcesso())."\n"
            .($whmcsId ? "• <b>WHMCS:</b> Cliente #{$whmcsId} sincronizado\n" : '')
            .($senhaGerada ? "• <b>Senha gerada:</b> <code>{$this->esc($senha)}</code> (você pode alterá-la no Portal)\n" : '');

        $comunidadeUrl = $this->api->urlComunidade();
        $teclado = [
            [
                ['text' => '🛒 Comprar na Loja', 'callback_data' => 'menu:loja'],
                ['text' => '📄 2ª Via WHMCS', 'callback_data' => 'menu:fatura'],
            ],
            [
                ['text' => '📦 Minhas Entregas', 'callback_data' => 'menu:entregas'],
                ['text' => '🌐 Entrar no Portal Web', 'url' => route('portal.login')],
            ],
        ];
        if ($comunidadeUrl !== '') {
            $teclado[] = [['text' => '👥 Entrar na Comunidade Golden', 'url' => $comunidadeUrl]];
        }

        $this->api->enviarMensagem($chatId, $msg, $teclado);
    }

    private function tratarVinculo(TelegramSessao $sessao, string $texto): void
    {
        $chatId = (string) $sessao->chat_id;
        $dados = (array) ($sessao->dados_json ?? []);

        if ($sessao->passo === 'email') {
            $email = Str::lower(trim($texto));
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $this->api->enviarMensagem($chatId, '❌ E-mail inválido. Digite o e-mail completo:', TecladoTelegram::cancelar());

                return;
            }

            $ficha = Customer::porEmail($email);
            if ($ficha === null) {
                $this->api->enviarMensagem($chatId, '❌ Nenhuma conta encontrada com esse e-mail. Verifique ou crie uma nova conta no menu.', TecladoTelegram::menuPrincipal());
                $sessao->encerrarFluxo();

                return;
            }

            $conferiveis = Verificacao::exigiveis($ficha);
            if ($conferiveis === []) {
                $sessao->encerrarFluxo();
                $this->api->enviarMensagem($chatId, '🔒 Sua ficha não tem dados conferíveis para vínculo automático aqui. Fale com a equipe para ativar.', TecladoTelegram::menuPrincipal());

                return;
            }

            $sessao->avancarPasso('conferir', [
                'ficha_id' => $ficha->id,
                'conferindo' => $conferiveis,
                'acertos' => 0,
                'necessarios' => min(Verificacao::minimo(), count($conferiveis)),
            ], 0, Verificacao::minutos());

            $this->api->enviarMensagem($chatId, '🔐 '.Verificacao::pergunta($conferiveis[0]), TecladoTelegram::cancelar());

            return;
        }

        if ($sessao->passo === 'conferir') {
            $ficha = Customer::find((int) ($dados['ficha_id'] ?? 0));
            $campo = (string) ($dados['conferindo'][0] ?? '');

            if ($ficha === null || $campo === '') {
                $sessao->encerrarFluxo();
                $this->mostrar($sessao);

                return;
            }

            if (! Verificacao::confere($ficha, $campo, $texto)) {
                $tentativas = (int) $sessao->tentativas + 1;
                if ($tentativas >= Verificacao::tentativas()) {
                    $sessao->encerrarFluxo();
                    $this->api->enviarMensagem($chatId, '🔒 Os dados informados não conferem com o cadastro. Vínculo bloqueado por segurança.', TecladoTelegram::menuPrincipal());

                    return;
                }
                $sessao->avancarPasso('conferir', $dados, $tentativas, Verificacao::minutos());
                $this->api->enviarMensagem($chatId, '❌ Não bateu com o cadastro. '.Verificacao::pergunta($campo), TecladoTelegram::cancelar());

                return;
            }

            $faltam = array_slice((array) ($dados['conferindo'] ?? []), 1);
            $dados['conferindo'] = $faltam;
            $dados['acertos'] = (int) ($dados['acertos'] ?? 0) + 1;

            if ($faltam !== [] && $dados['acertos'] < (int) ($dados['necessarios'] ?? 1)) {
                $sessao->avancarPasso('conferir', $dados, null, Verificacao::minutos());
                $this->api->enviarMensagem($chatId, '✅ Correto! '.Verificacao::pergunta($faltam[0]), TecladoTelegram::cancelar());

                return;
            }

            $ficha->forceFill([
                'telegram_chat_id' => $chatId,
                'telegram_username' => $sessao->telegram_username,
                'telegram_vinculado_em' => now(),
            ])->saveQuietly();

            $this->financeiro->espelharCliente($ficha);

            $sessao->forceFill(['customer_id' => $ficha->id])->saveQuietly();
            $sessao->encerrarFluxo();

            Activity::log('telegram_conta_vinculada', 'Conta vinculada ao Telegram após conferência.', $ficha, ['chat_id' => $chatId], $ficha->nome);

            $this->api->enviarMensagem(
                $chatId,
                '✅ <b>Conta vinculada com sucesso!</b> Bem-vindo(a), <b>'.$this->esc($ficha->nome).'</b>.',
                TecladoTelegram::menuPrincipal()
            );
        }
    }

    private function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
