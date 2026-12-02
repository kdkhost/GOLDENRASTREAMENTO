<?php

namespace App\Services\Telegram;

use App\Mail\SegundaViaFatura as EmailDaSegundaVia;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\TelegramSessao;
use App\Services\Assistente\Verificacao;
use App\Services\Fatura\FaturaPdfService;
use App\Services\Whmcs\Cliente as Financeiro;
use App\Services\Whmcs\Veiculacao;
use App\Support\Notifica;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emissão de 2ª via de faturas WHMCS direto pelo Telegram.
 *
 * Aplica rigorosamente as mesmas regras de segurança do atendimento novo (`Verificacao`,
 * `Veiculacao::segundaVia()` e envio de e-mail apenas ao endereço da ficha), entregando o
 * PDF gerado pelo `FaturaPdfService` diretamente na conversa.
 */
final class FluxoFaturaWhmcs
{
    public const FLUXO = 'segunda_via';

    public function __construct(
        private readonly TelegramBotApi $api,
        private readonly Financeiro $financeiro,
        private readonly FaturaPdfService $pdfService,
    ) {}

    public function iniciar(TelegramSessao $sessao): void
    {
        $chatId = (string) $sessao->chat_id;

        if (! Veiculacao::segundaVia()) {
            $sessao->encerrarFluxo();
            $this->api->enviarMensagem(
                $chatId,
                '📄 A emissão automática de 2ª via está temporariamente desativada no painel. '
                    .'Você pode consultar no portal do cliente ou falar com nossa equipe.',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        if (! $this->financeiro->configurado()) {
            $sessao->encerrarFluxo();
            $this->api->enviarMensagem(
                $chatId,
                '⚠️ O financeiro (WHMCS) não está configurado neste momento. Já acionamos o suporte para ajudar.',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        $ficha = $sessao->clienteVinculado();
        if ($ficha !== null) {
            $this->iniciarConferencia($sessao, $ficha, "Olá, <b>{$this->esc($ficha->nome)}</b>! Localizei sua conta vinculada.\n\nPor segurança, antes de emitir a 2ª via no WHMCS, preciso confirmar um dado do seu cadastro:\n\n");

            return;
        }

        $sessao->iniciarFluxo(self::FLUXO, 'email', [], Verificacao::minutos());

        $this->api->enviarMensagem(
            $chatId,
            "📄 <b>2ª Via de Faturas (WHMCS)</b>\n\n"
                .'Informe o <b>e-mail do seu cadastro</b> (o mesmo usado no portal/WHMCS) para localizarmos sua conta.',
            TecladoTelegram::cancelar()
        );
    }

    public function processarTexto(TelegramSessao $sessao, string $texto): void
    {
        $chatId = (string) $sessao->chat_id;

        if ($sessao->fluxoExpirado()) {
            $sessao->encerrarFluxo();
            $this->api->enviarMensagem(
                $chatId,
                '⏱ A conferência ficou parada por muito tempo e expirou por segurança. Vamos recomeçar:',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        if ($sessao->passo === 'email') {
            $this->tratarEmail($sessao, $texto);

            return;
        }

        if ($sessao->passo === 'conferir') {
            $this->tratarConferencia($sessao, $texto);

            return;
        }

        if ($sessao->passo === 'completar_nascimento') {
            $this->tratarComplementoNascimento($sessao, $texto);

            return;
        }

        $this->iniciar($sessao);
    }

    public function processarCallback(TelegramSessao $sessao, string $acao): void
    {
        $chatId = (string) $sessao->chat_id;

        if ($acao === 'fatura:iniciar') {
            $this->iniciar($sessao);

            return;
        }

        if ($acao === 'fatura:pular_nascimento' && $sessao->fluxo === self::FLUXO && $sessao->passo === 'completar_nascimento') {
            $dados = (array) ($sessao->dados_json ?? []);
            $ficha = Customer::find((int) ($dados['ficha_id'] ?? 0));
            if ($ficha !== null) {
                $this->emitirFatura($sessao, $ficha, null, 'Tudo certo! ');
            }

            return;
        }

        if (str_starts_with($acao, 'fatura:emitir:')) {
            $faturaId = (int) substr($acao, strlen('fatura:emitir:'));
            $ficha = $this->fichaVerificadaRecente($sessao);
            if ($ficha === null) {
                $this->iniciar($sessao);

                return;
            }
            $this->emitirFatura($sessao, $ficha, $faturaId);

            return;
        }

        if (str_starts_with($acao, 'fatura:email:')) {
            $faturaId = (int) substr($acao, strlen('fatura:email:'));
            $ficha = $this->fichaVerificadaRecente($sessao);
            if ($ficha === null) {
                $this->iniciar($sessao);

                return;
            }
            $this->enviarPorEmailCadastrado($chatId, $ficha, $faturaId);
        }
    }

    private function tratarEmail(TelegramSessao $sessao, string $texto): void
    {
        $chatId = (string) $sessao->chat_id;
        $email = Str::lower(trim($texto));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->registrarTentativaOuEscalar($sessao, 'E-mail inválido informado na emissão de 2ª via pelo Telegram.', 'Isso não parece um e-mail válido. Envie o endereço completo (ex: nome@dominio.com.br).');

            return;
        }

        $ficha = Customer::porEmail($email);

        if ($ficha === null) {
            $this->registrarTentativaOuEscalar($sessao, "Conta não localizada no e-mail {$email} pelo Telegram.", 'Não localizei nenhuma conta com esse e-mail. Confira se é o mesmo do portal e tente novamente.');

            return;
        }

        $this->iniciarConferencia($sessao, $ficha, "Conta encontrada!\n\n");
    }

    private function iniciarConferencia(TelegramSessao $sessao, Customer $ficha, string $abertura): void
    {
        $chatId = (string) $sessao->chat_id;
        $conferiveis = Verificacao::exigiveis($ficha);

        if ($conferiveis === []) {
            $this->escalarParaEquipe($sessao, $ficha, 'A ficha '.$ficha->id.' não possui campos elegíveis para conferência no Telegram.');
            $this->api->enviarMensagem(
                $chatId,
                '🔒 Sua conta ainda não possui os dados necessários para conferência automática aqui no Telegram. Já chamei a equipe para atender você.',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        $dados = [
            'ficha_id' => $ficha->id,
            'conferindo' => $conferiveis,
            'acertos' => 0,
            'necessarios' => min(Verificacao::minimo(), count($conferiveis)),
        ];

        $sessao->iniciarFluxo(self::FLUXO, 'conferir', $dados, Verificacao::minutos());

        $this->api->enviarMensagem(
            $chatId,
            $abertura.'🔐 '.Verificacao::pergunta($conferiveis[0]),
            TecladoTelegram::cancelar()
        );
    }

    private function tratarConferencia(TelegramSessao $sessao, string $texto): void
    {
        $chatId = (string) $sessao->chat_id;
        $dados = (array) ($sessao->dados_json ?? []);
        $ficha = Customer::find((int) ($dados['ficha_id'] ?? 0));
        $campo = (string) ($dados['conferindo'][0] ?? '');

        if ($ficha === null || $campo === '') {
            $this->iniciar($sessao);

            return;
        }

        if (! Verificacao::confere($ficha, $campo, $texto)) {
            $tentativas = (int) $sessao->tentativas + 1;
            if ($tentativas >= Verificacao::tentativas()) {
                $this->escalarParaEquipe($sessao, $ficha, "A conferência da ficha {$ficha->id} no Telegram falhou após {$tentativas} tentativas.");
                $this->api->enviarMensagem(
                    $chatId,
                    '🔒 Os dados informados não bateram com o cadastro. Por segurança, não emitimos a fatura automaticamente e já acionamos a equipe para continuar.',
                    TecladoTelegram::menuPrincipal()
                );

                return;
            }

            $sessao->avancarPasso('conferir', $dados, $tentativas, Verificacao::minutos());
            $this->api->enviarMensagem(
                $chatId,
                "❌ Não bateu com o cadastro. Confira e tente novamente:\n\n🔐 ".Verificacao::pergunta($campo),
                TecladoTelegram::cancelar()
            );

            return;
        }

        $faltam = array_slice((array) ($dados['conferindo'] ?? []), 1);
        $dados['conferindo'] = $faltam;
        $dados['acertos'] = (int) ($dados['acertos'] ?? 0) + 1;

        if ($faltam !== [] && $dados['acertos'] < (int) ($dados['necessarios'] ?? 1)) {
            $sessao->avancarPasso('conferir', $dados, null, Verificacao::minutos());
            $this->api->enviarMensagem(
                $chatId,
                '✅ Conferido! '.Verificacao::pergunta($faltam[0]),
                TecladoTelegram::cancelar()
            );

            return;
        }

        if (Verificacao::completaNascimento() && blank($ficha->nascimento)) {
            $dados['conferindo'] = [];
            $dados['completando_tentativas'] = 0;
            $sessao->avancarPasso('completar_nascimento', $dados, 0, Verificacao::minutos());
            $this->api->enviarMensagem(
                $chatId,
                '✅ Identidade confirmada! Antes de gerar sua fatura, notei que sua <b>data de nascimento</b> está em branco no cadastro. '
                    .'Me diga no formato <code>dia/mês/ano</code> para atualizar (ou clique em pular):',
                [[['text' => '⏭️ Pular e emitir fatura agora', 'callback_data' => 'fatura:pular_nascimento']]]
            );

            return;
        }

        $this->emitirFatura($sessao, $ficha);
    }

    private function tratarComplementoNascimento(TelegramSessao $sessao, string $texto): void
    {
        $dados = (array) ($sessao->dados_json ?? []);
        $ficha = Customer::find((int) ($dados['ficha_id'] ?? 0));

        if ($ficha === null) {
            $this->iniciar($sessao);

            return;
        }

        $data = Verificacao::dataDaResposta($texto);
        if ($data !== null) {
            $ficha->update(['nascimento' => $data]);
            Activity::log('cliente_nascimento_pelo_telegram', 'Data de nascimento atualizada após conferência no Telegram.', $ficha, [], 'Telegram Bot');
            $this->emitirFatura($sessao, $ficha, null, '📝 Data de nascimento atualizada! ');

            return;
        }

        $tentativas = (int) ($dados['completando_tentativas'] ?? 0) + 1;
        if ($tentativas >= 2 || in_array(Str::lower(trim($texto)), ['depois', 'pular', 'nao', 'não'], true)) {
            $this->emitirFatura($sessao, $ficha);

            return;
        }

        $dados['completando_tentativas'] = $tentativas;
        $sessao->avancarPasso('completar_nascimento', $dados, null, Verificacao::minutos());
        $this->api->enviarMensagem(
            (string) $sessao->chat_id,
            'Não entendi a data. Informe no formato <code>27/10/1990</code> ou clique abaixo para emitir a fatura:',
            [[['text' => '⏭️ Pular e emitir fatura agora', 'callback_data' => 'fatura:pular_nascimento']]]
        );
    }

    private function emitirFatura(TelegramSessao $sessao, Customer $ficha, ?int $faturaIdEspecifica = null, string $abertura = ''): void
    {
        $chatId = (string) $sessao->chat_id;
        $emailDestino = (string) $ficha->emailDeAcesso();

        $this->vincularChatAoCliente($sessao, $ficha);

        // Marca verificação aprovada na sessão durante a janela de validade
        $sessao->forceFill([
            'customer_id' => $ficha->id,
            'fluxo' => null,
            'passo' => null,
            'tentativas' => 0,
            'dados_json' => [
                'verificado_ficha_id' => $ficha->id,
                'verificado_ate' => now()->addMinutes(Verificacao::minutos())->timestamp,
            ],
            'expira_em' => null,
            'ultimo_contato_em' => now(),
        ])->save();

        $whmcsId = $ficha->whmcs_id ?: $this->financeiro->idDoCliente($emailDestino);
        if ($whmcsId === null) {
            $this->escalarParaEquipe($sessao, $ficha, "Ficha {$ficha->id} sem vínculo no WHMCS ao pedir 2ª via no Telegram.");
            $this->api->enviarMensagem(
                $chatId,
                $abertura.'⚠️ Não encontrei sua conta vinculada no WHMCS neste momento. Já acionei a equipe para regularizar seu vínculo.',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        if ($ficha->whmcs_id === null) {
            $ficha->updateQuietly(['whmcs_id' => $whmcsId]);
        }

        $faturas = $this->financeiro->faturas($whmcsId, 10);
        if ($faturas === null) {
            $this->api->enviarMensagem(
                $chatId,
                $abertura.'⚠️ O sistema WHMCS não respondeu agora. Tente novamente em instantes ou fale com a equipe.',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        $emAberto = array_values(array_filter(
            $faturas,
            fn (array $f): bool => Veiculacao::faturaEmAberto($f)
        ));

        if ($emAberto === []) {
            $this->api->enviarMensagem(
                $chatId,
                $abertura.'✅ Boa notícia: não há nenhuma fatura em aberto no seu cadastro WHMCS no momento!',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        $fatura = $emAberto[0];
        if ($faturaIdEspecifica !== null) {
            foreach ($emAberto as $candidata) {
                if ((int) ($candidata['id'] ?? 0) === $faturaIdEspecifica) {
                    $fatura = $candidata;
                    break;
                }
            }
        }

        $faturaId = (int) ($fatura['id'] ?? 0);
        $detalhes = $faturaId > 0 ? $this->financeiro->detalharFatura($faturaId, $whmcsId) : null;
        $dadosPdf = $this->montarDadosPdf($ficha, $fatura, $detalhes);

        try {
            $binario = $this->pdfService->gerarPdfBinario($dadosPdf);
        } catch (Throwable $e) {
            report($e);
            $this->api->enviarMensagem(
                $chatId,
                '⚠️ Seus dados foram confirmados, mas não consegui montar o PDF agora. Você pode acessar pelo portal ou solicitar ajuda.',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        $numero = (string) ($dadosPdf['numero'] ?? $faturaId);
        $numeroArquivo = preg_replace('/[^A-Za-z0-9._-]+/', '-', $numero) ?: (string) $faturaId;
        $vencimento = $dadosPdf['vencimento'] ? $dadosPdf['vencimento']->format('d/m/Y') : '-';
        $valor = brl((int) ($dadosPdf['total_cents'] ?? 0));

        $legenda = "{$abertura}📄 <b>2ª Via da Fatura #{$this->esc($numero)}</b>\n"
            ."💰 <b>Valor:</b> {$valor}\n"
            ."📅 <b>Vencimento:</b> {$vencimento}\n"
            .'🔗 <b>WHMCS:</b> Cliente #'.$whmcsId;

        $pix = trim((string) ($dadosPdf['pix_copia_cola'] ?? ''));
        $linhaDigitavel = trim((string) ($dadosPdf['linha_digitavel'] ?? ''));

        $botoes = [];
        if (Veiculacao::mostraLink() && ! empty($dadosPdf['url'])) {
            $botoes[] = [['text' => '💳 Pagar Fatura Agora', 'url' => (string) $dadosPdf['url']]];
        }
        $botoes[] = [['text' => '📧 Enviar PDF no e-mail cadastrado', 'callback_data' => 'fatura:email:'.$faturaId]];

        foreach (array_slice($emAberto, 0, 4) as $outra) {
            $outraId = (int) ($outra['id'] ?? 0);
            if ($outraId > 0 && $outraId !== $faturaId) {
                $botoes[] = [[
                    'text' => '📄 Emitir outra fatura #'.($outra['numero'] ?? $outraId).' ('.brl((int) ($outra['total_cents'] ?? 0)).')',
                    'callback_data' => 'fatura:emitir:'.$outraId,
                ]];
            }
        }
        $botoes[] = [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']];

        $this->api->enviarDocumento($chatId, $binario, "Fatura-{$numeroArquivo}.pdf", $legenda, $botoes);

        if ($pix !== '' || $linhaDigitavel !== '') {
            $extras = ["💳 <b>Dados rápidos para pagamento da Fatura #{$this->esc($numero)}:</b>"];
            if ($pix !== '') {
                $extras[] = "\n<b>Pix Copia e Cola:</b>\n<code>{$this->esc($pix)}</code>";
            }
            if ($linhaDigitavel !== '') {
                $extras[] = "\n<b>Linha digitável do boleto:</b>\n<code>{$this->esc($linhaDigitavel)}</code>";
            }
            $this->api->enviarMensagem($chatId, implode("\n", $extras));
        }

        Activity::log('segunda_via_telegram', "2ª via da fatura #{$numero} emitida pelo Telegram (WHMCS #{$whmcsId}).", $ficha, [], 'Telegram Bot');
    }

    private function enviarPorEmailCadastrado(string $chatId, Customer $ficha, int $faturaId): void
    {
        $whmcsId = $ficha->whmcs_id ?: $this->financeiro->idDoCliente((string) $ficha->emailDeAcesso());
        if ($whmcsId === null) {
            $this->api->enviarMensagem($chatId, '⚠️ Não foi possível localizar sua conta no WHMCS.');

            return;
        }

        $detalhes = $this->financeiro->detalharFatura($faturaId, $whmcsId);
        if (! is_array($detalhes)) {
            $this->api->enviarMensagem($chatId, '⚠️ Fatura não encontrada para o seu cadastro.');

            return;
        }

        try {
            Mail::to((string) $ficha->emailDeAcesso())->send(new EmailDaSegundaVia($ficha, $detalhes));
            Activity::log('segunda_via_email_telegram', '2ª via da fatura #'.($detalhes['numero'] ?? $faturaId).' enviada ao e-mail cadastrado pelo Telegram.', $ficha, [], 'Telegram Bot');
            $this->api->enviarMensagem($chatId, '📧 Enviado! A 2ª via também foi encaminhada para o seu e-mail de cadastro.');
        } catch (Throwable $e) {
            report($e);
            $this->api->enviarMensagem($chatId, '⚠️ Não consegui enviar o e-mail agora, mas você já tem o PDF completo acima.');
        }
    }

    private function fichaVerificadaRecente(TelegramSessao $sessao): ?Customer
    {
        $dados = (array) ($sessao->dados_json ?? []);
        $fichaId = (int) ($dados['verificado_ficha_id'] ?? 0);
        $ate = (int) ($dados['verificado_ate'] ?? 0);

        if ($fichaId <= 0 || $ate < now()->timestamp) {
            return null;
        }

        return Customer::find($fichaId);
    }

    /**
     * @param  array<string, mixed>  $fatura
     * @param  array<string, mixed>|null  $detalhes
     * @return array<string, mixed>
     */
    private function montarDadosPdf(Customer $ficha, array $fatura, ?array $detalhes): array
    {
        $base = is_array($detalhes) ? array_merge($fatura, $detalhes) : $fatura;
        $clientePdf = is_array($base['cliente'] ?? null) ? $base['cliente'] : [];

        $base['cliente'] = [
            'nome' => trim((string) ($clientePdf['nome'] ?? '')) ?: (string) $ficha->nome,
            'empresa' => trim((string) ($clientePdf['empresa'] ?? '')),
            'documento' => trim((string) ($clientePdf['documento'] ?? '')) ?: (string) ($ficha->documento ?? ''),
            'email' => trim((string) ($clientePdf['email'] ?? '')) ?: (string) $ficha->emailDeAcesso(),
            'telefone' => trim((string) ($clientePdf['telefone'] ?? '')) ?: (string) ($ficha->telefone ?? ''),
            'endereco' => trim((string) ($clientePdf['endereco'] ?? '')) ?: (string) ($ficha->endereco ?? ''),
            'cidade' => trim((string) ($clientePdf['cidade'] ?? '')) ?: (string) ($ficha->cidade ?? ''),
            'uf' => trim((string) ($clientePdf['uf'] ?? '')) ?: (string) ($ficha->uf ?? ''),
            'cep' => trim((string) ($clientePdf['cep'] ?? '')) ?: (string) ($ficha->cep ?? ''),
        ];

        return $base;
    }

    private function vincularChatAoCliente(TelegramSessao $sessao, Customer $ficha): void
    {
        $chatId = (string) $sessao->chat_id;
        $donoAtual = Customer::porTelegramChatId($chatId);

        if ($donoAtual !== null && $donoAtual->id !== $ficha->id) {
            return;
        }

        if ($ficha->telegram_chat_id === null) {
            $ficha->forceFill([
                'telegram_chat_id' => $chatId,
                'telegram_username' => $sessao->telegram_username,
                'telegram_vinculado_em' => now(),
            ])->saveQuietly();
        }
    }

    private function registrarTentativaOuEscalar(TelegramSessao $sessao, string $prova, string $mensagemErro): void
    {
        $tentativas = (int) $sessao->tentativas + 1;
        if ($tentativas >= Verificacao::tentativas()) {
            $this->escalarParaEquipe($sessao, null, $prova);
            $this->api->enviarMensagem(
                (string) $sessao->chat_id,
                '🔒 Não consegui confirmar os dados por aqui. Acionei nossa equipe no atendimento para ajudar você.',
                TecladoTelegram::menuPrincipal()
            );

            return;
        }

        $sessao->avancarPasso('email', (array) ($sessao->dados_json ?? []), $tentativas, Verificacao::minutos());
        $this->api->enviarMensagem((string) $sessao->chat_id, $mensagemErro, TecladoTelegram::cancelar());
    }

    private function escalarParaEquipe(TelegramSessao $sessao, ?Customer $ficha, string $prova): void
    {
        $sessao->encerrarFluxo();

        Notifica::disparar(
            'chamado_aberto',
            'Verificação pendente no Telegram · '.($ficha?->nome ?? $sessao->telegram_nome ?? $sessao->chat_id),
            $prova,
            null,
            [
                'canal' => 'Telegram Bot',
                'chat_id' => $sessao->chat_id,
                'username' => $sessao->telegram_username ?: '-',
                'cliente_id' => $ficha?->id,
            ]
        );
    }

    private function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
