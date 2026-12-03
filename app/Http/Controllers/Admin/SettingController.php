<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Setting;
use App\Services\Mail\Sonda as Correio;
use App\Services\MelhorEnvio\MelhorEnvioService;
use App\Services\Whmcs\Cliente as Financeiro;
use App\Support\ChavesDeIntegracao;
use App\Support\Fuso;
use App\Support\Notifica;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(Correio $correio, Financeiro $financeiro): View
    {
        return view('admin.settings.index', [
            'settings' => Setting::all_values(),
            'financeiro' => [
                'configurado' => $financeiro->configurado(),
                'faltando' => $financeiro->faltando(),
                'endpoint' => $financeiro->endpointParaExibir(),
                'espelho' => $financeiro->contagemEspelhoLocal(),
            ],
            // O mesmo resumo que a aba Financeiro faz do WHMCS, agora do outro lado da casa: sem
            // ele, a tela de chaves mostraria campos e nunca o que aqueles campos vão causar.
            'correio' => [
                'configurado' => $correio->configurado(),
                'faltando' => $correio->faltando(),
                'viagem' => $correio->viagem(),
            ],
            'veiculacao' => ChavesDeIntegracao::grupos()[ChavesDeIntegracao::GRUPO_VEICULACAO],
            // O fuso em vigor vai para a tela porque o campo pode estar vazio de propósito: vazio
            // é "manda o ambiente", e sem isto ninguém saberia o que está valendo hoje.
            'fuso' => ['opcoes' => Fuso::opcoes(), 'vigente' => Fuso::vigente()],
        ]);
    }

    /**
     * A tela de Configurações é dividida em abas, e cada aba grava só o que mandou.
     *
     * `_aba` diz de onde veio o POST: só *Contato e endereço* exige nome do site e WhatsApp
     * (as outras abas mandam o formulário sem eles), e só *Medição* mexe no interruptor de
     * coleta — que é checkbox, e checkbox desmarcado não viaja no POST. O que a aba não
     * manda fica fora do `$data` (o validador não devolve campo ausente), então salvar uma
     * aba nunca apaga o que está em outra.
     */
    public function update(Request $request): RedirectResponse
    {
        $aba = (string) $request->input('_aba');
        $aba = in_array($aba, ['contato', 'acessos', 'medicao', 'preloader'], true) ? $aba : 'contato';
        $contato = $aba === 'contato';

        $data = $request->validate([
            'site_nome' => [$contato ? 'required' : 'nullable', 'string', 'max:120'],
            'contato_whatsapp' => [$contato ? 'required' : 'nullable', 'string', 'max:32'],
            'contato_telefone' => ['nullable', 'string', 'max:60'],
            'contato_email' => ['nullable', 'email', 'max:160'],
            'empresa_cnpj' => ['nullable', 'string', 'max:24'],
            'empresa_endereco' => ['nullable', 'string', 'max:255'],
            'empresa_cidade' => ['nullable', 'string', 'max:120'],
            'empresa_cep' => ['nullable', 'string', 'max:12'],
            // Lista fechada de `config/golden.php`: fuso inventado aqui atrasaria o relógio de
            // todo o sistema, e é a escolha da tela — não do servidor — que tem que valer.
            'fuso_horario' => ['nullable', 'in:'.implode(',', array_keys(Fuso::opcoes()))],
            'acesso_financeiro_url' => ['nullable', 'url', 'max:255'],
            'acesso_servidor_1_url' => ['nullable', 'url', 'max:255'],
            'acesso_servidor_2_url' => ['nullable', 'url', 'max:255'],
            'acesso_botao_rotulo' => ['nullable', 'string', 'max:40'],
            'acesso_conta_rotulo' => ['nullable', 'string', 'max:60'],
            'acesso_area_titulo' => ['nullable', 'string', 'max:60'],
            'acesso_portal_titulo' => ['nullable', 'string', 'max:60'],
            'acesso_portal_desc' => ['nullable', 'string', 'max:80'],
            'acesso_financeiro_titulo' => ['nullable', 'string', 'max:60'],
            'acesso_financeiro_desc' => ['nullable', 'string', 'max:80'],
            'acesso_modal_titulo' => ['nullable', 'string', 'max:80'],
            'acesso_modal_desc' => ['nullable', 'string', 'max:160'],
            'acesso_servidor_1_titulo' => ['nullable', 'string', 'max:60'],
            'acesso_servidor_2_titulo' => ['nullable', 'string', 'max:60'],
            'acesso_servidor_1_icone' => ['nullable', 'string', 'in:'.implode(',', array_keys((array) config('golden.acessos.icones')))],
            'acesso_servidor_2_icone' => ['nullable', 'string', 'in:'.implode(',', array_keys((array) config('golden.acessos.icones')))],
            'acesso_ajuda' => ['nullable', 'string', 'max:120'],
            'acesso_ajuda_link' => ['nullable', 'string', 'max:60'],
            'tracking_enabled' => ['nullable', 'boolean'],
            'google_ads_tag_id' => ['nullable', 'string', 'max:60'],
            'google_ads_conversion_label' => ['nullable', 'string', 'max:100'],
            'ga_measurement_id' => ['nullable', 'string', 'max:60'],
            'meta_pixel_id' => ['nullable', 'string', 'max:60'],
            'gtm_id' => ['nullable', 'string', 'max:60'],
            'preloader_site_ativo' => ['nullable', 'boolean'],
            'preloader_admin_ativo' => ['nullable', 'boolean'],
            'preloader_portal_ativo' => ['nullable', 'boolean'],
            'preloader_estilo' => ['nullable', 'string', 'in:radar,orbita,pulso,satelite,telemetria,circuito,fluxo'],
            'preloader_fundo' => ['nullable', 'string', 'in:radial_dark,oled_black,glass_blur,aurora_gold'],
            'preloader_titulo' => ['nullable', 'string', 'max:80'],
            'preloader_subtitulo' => ['nullable', 'string', 'max:120'],
            'preloader_cor' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'preloader_cor_secundaria' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'preloader_icone_tipo' => ['nullable', 'string', 'in:icone,logo'],
            'preloader_icone' => ['nullable', 'string', 'max:60'],
            'preloader_badge_ativo' => ['nullable', 'boolean'],
            'preloader_badge_texto' => ['nullable', 'string', 'max:60'],
            'preloader_barra_ativa' => ['nullable', 'boolean'],
            'preloader_barra_estilo' => ['nullable', 'string', 'in:shimmer,pulso,laser'],
            'preloader_velocidade' => ['nullable', 'string', 'in:rapida,normal,suave'],
            'preloader_tempo_saida' => ['nullable', 'string', 'in:suave,cinema,instantaneo'],
            'preloader_timeout_max' => ['nullable', 'integer', 'between:1000,10000'],
        ]);

        if (isset($data['contato_whatsapp'])) {
            $data['contato_whatsapp'] = preg_replace('/\D/', '', $data['contato_whatsapp']);
        }

        if ($aba === 'medicao') {
            $data['tracking_enabled'] = $request->boolean('tracking_enabled') ? '1' : '0';
        }

        if ($aba === 'preloader') {
            $data['preloader_site_ativo'] = $request->boolean('preloader_site_ativo') ? '1' : '0';
            $data['preloader_admin_ativo'] = $request->boolean('preloader_admin_ativo') ? '1' : '0';
            $data['preloader_portal_ativo'] = $request->boolean('preloader_portal_ativo') ? '1' : '0';
            $data['preloader_badge_ativo'] = $request->boolean('preloader_badge_ativo') ? '1' : '0';
            $data['preloader_barra_ativa'] = $request->boolean('preloader_barra_ativa') ? '1' : '0';
        }

        foreach ($data as $chave => $valor) {
            Setting::set($chave, $valor);
        }

        $rotulos = [
            'contato' => 'Contato e endereço',
            'acessos' => 'Acessos do site',
            'medicao' => 'Medição e consentimento',
            'preloader' => 'Preloader personalizado',
        ];

        Activity::log('configuracao_salva', 'Configurações de '.$rotulos[$aba].' atualizadas.');

        return back()->with('success', $rotulos[$aba].' salvos.');
    }

    /**
     * Caixa multicanal de WhatsApp do site (botão flutuante). Cada canal pode apontar
     * para outro número; número vazio herda o principal da seção de contato.
     */
    /**
     * A caixa multicanal inteira, item por item: os textos do cabeçalho, o selo, a dica do
     * botão, o rodapé e a mensagem de abertura; e, em cada canal, nome, descrição, ícone,
     * número, mensagem pronta e o interruptor. Campo vazio apaga a linha do banco e devolve
     * aquele item ao padrão de `config('golden.whatsapp_box')` — nunca deixa buraco na tela.
     */
    public function whatsapp(Request $request): RedirectResponse
    {
        $icones = array_keys(config('golden.whatsapp_box.icones'));

        $regras = [
            'whatsapp_box_titulo' => ['nullable', 'string', 'max:120'],
            'whatsapp_box_subtitulo' => ['nullable', 'string', 'max:180'],
            'whatsapp_box_online' => ['nullable', 'string', 'max:60'],
            'whatsapp_box_flutuante' => ['nullable', 'string', 'max:60'],
            'whatsapp_box_rodape' => ['nullable', 'string', 'max:80'],
            'whatsapp_box_abertura' => ['nullable', 'string', 'max:300'],
        ];

        foreach (config('golden.whatsapp_box.canais') as $canal) {
            $chave = 'whatsapp_canal_'.$canal['id'];
            $regras[$chave.'_nome'] = ['nullable', 'string', 'max:60'];
            $regras[$chave.'_desc'] = ['nullable', 'string', 'max:120'];
            $regras[$chave.'_icone'] = ['nullable', Rule::in($icones)];
            $regras[$chave.'_numero'] = ['nullable', 'string', 'max:20'];
            $regras[$chave.'_msg'] = ['nullable', 'string', 'max:300'];
        }

        $data = $request->validate($regras);

        Setting::set('whatsapp_box_ativo', $request->boolean('whatsapp_box_ativo') ? '1' : '0');

        foreach (['titulo', 'subtitulo', 'online', 'flutuante', 'rodape', 'abertura'] as $campo) {
            Setting::set('whatsapp_box_'.$campo, trim((string) ($data['whatsapp_box_'.$campo] ?? '')));
        }

        foreach (config('golden.whatsapp_box.canais') as $canal) {
            $chave = 'whatsapp_canal_'.$canal['id'];
            Setting::set($chave.'_ativo', $request->boolean($chave.'_ativo') ? '1' : '0');
            Setting::set($chave.'_numero', preg_replace('/\D/', '', (string) ($data[$chave.'_numero'] ?? '')));
            Setting::set($chave.'_nome', trim((string) ($data[$chave.'_nome'] ?? '')));
            Setting::set($chave.'_desc', trim((string) ($data[$chave.'_desc'] ?? '')));
            Setting::set($chave.'_icone', (string) ($data[$chave.'_icone'] ?? ''));
            Setting::set($chave.'_msg', trim((string) ($data[$chave.'_msg'] ?? '')));
        }

        Activity::log('configuracao_salva', 'Caixa de WhatsApp do site atualizada.');

        return back()->with('success', 'Botão de WhatsApp atualizado.');
    }

    /**
     * As chaves de integração: o painel grava no banco e o banco passa a mandar.
     *
     * Três regras, todas de `ChavesDeIntegracao`, e a tela não inventa nenhuma:
     * campo vazio apaga a linha do banco (o `.env` volta a conduzir); segredo cifrado nunca
     * volta para o HTML; e um segredo deixado em branco sem o pedido explícito de apagar fica
     * como está — porque a caixa nasce vazia de propósito, e tratá-la como "limpar" apagaria
     * a chave do Google toda vez que alguém salvasse o SMTP.
     */
    public function chaves(Request $request): RedirectResponse
    {
        $grupo = $request->input('grupo');
        $definicao = ChavesDeIntegracao::grupos()[$grupo] ?? null;

        if ($definicao === null) {
            return back()->with('error', 'Grupo de chaves desconhecido.');
        }

        $campos = $definicao['campos'];
        $regras = [];
        $nomes = [];

        foreach ($campos as $campo) {
            // Toda chave admite vazio — é assim que se devolve um valor ao .env. O resto da regra
            // é de `ChavesDeIntegracao::regras()`, que conhece o tipo e a lista fechada de cada
            // campo: somar um `max:255` por cima transformaria "465" em string de 3 caracteres e
            // o validador acusaria um número que está certo.
            $regras[$campo['chave']] = array_merge(['nullable'], ChavesDeIntegracao::regras($campo));

            // O nome do campo na frase de erro é o rótulo da tela, não o nome da coluna do banco:
            // "assistente rodada conversa" é o que o validador inventaria sozinho, e ninguém
            // administra a máquina pelo nome de variável do config.
            $nomes[$campo['chave']] = $campo['label'];

            // Brasileiro escreve vírgula no megabyte. O validador da framework só conhece o ponto
            // (`is_numeric('6,5')` é falso), então a vírgula é trocada antes de validar — e o
            // `cast` float faz o resto na hora de gravar.
            if (($campo['cast'] ?? null) === 'float') {
                $decimal = str_replace(',', '.', (string) $request->input($campo['chave'], ''));

                // Vazio continua vazio — nulo, não string vazia, que é o que `nullable` aceita e
                // o que devolve o valor ao `.env`.
                $request->merge([$campo['chave'] => $decimal === '' ? null : $decimal]);
            }
        }

        $dados = $request->validate($regras, [], $nomes);
        $mexidas = 0;

        foreach ($campos as $campo) {
            $chave = $campo['chave'];
            $apagar = $request->boolean($chave.'_apagar');
            $valor = trim((string) ($dados[$chave] ?? ''));

            if ($valor === '' && ($campo['segredo'] ?? false) && ! $apagar) {
                continue;
            }

            if (ChavesDeIntegracao::guardar($chave, $apagar ? '' : $valor)) {
                $mexidas++;
            }
        }

        $rotulo = $definicao['rotulo'];
        Activity::log('chaves_integracao', "Chaves de integração de {$rotulo} atualizadas ({$mexidas} campo(s) com mudança).");

        return back()->with('success', $mexidas === 0
            ? "Nada mudou em {$rotulo}."
            : "{$rotulo}: {$mexidas} campo(s) atualizados. Vale a partir desta tela; o que ficou em branco voltou a obedecer ao .env.");
    }

    /**
     * A prova de que a conexão existe: uma pergunta real ao WHMCS, respondida em português.
     *
     * O e-mail consultado vem digitado pelo administrador, nunca de um cliente do portal — a
     * sonda serve para conferir credencial e leitura, não para expor a ficha de alguém. O
     * relatório completo vai como flash (`sonda`) para a aba mostrar o que aconteceu, e a mesma
     * frase sai como toastr, porque "testar" sem resposta visual é a mesma coisa que não ter
     * testado.
     */
    public function sondarWhmcs(Request $request, Financeiro $financeiro): RedirectResponse
    {
        $dados = $request->validate(
            ['sonda_email' => ['required', 'email', 'max:190']],
            [],
            ['sonda_email' => 'e-mail consultado'],
        );

        $resultado = $financeiro->sonda($dados['sonda_email']);
        $tom = match ($resultado['estado']) {
            'ok' => 'success',
            'sem_conta' => 'warning',
            default => 'error',
        };

        Activity::log('whmcs_sondado', "Conexão com o WHMCS testada ({$resultado['estado']}).");

        return back()->with('sonda', $resultado)->with($tom, $resultado['titulo'].' '.$resultado['texto']);
    }

    /**
     * Executa sincronização em lote do WHMCS para a base local (gateways, clientes, serviços,
     * faturas ou sincronização total v3.0.0).
     */
    public function sincronizarClientesWhmcs(Request $request, Financeiro $financeiro): RedirectResponse
    {
        $dados = $request->validate([
            'offset' => ['nullable', 'integer', 'min:0'],
            'escopo' => ['nullable', 'in:tudo,gateways,clientes,servicos,faturas'],
        ]);

        $offset = (int) ($dados['offset'] ?? 0);
        $escopo = (string) ($dados['escopo'] ?? 'clientes');

        $resultado = match ($escopo) {
            'tudo' => $financeiro->sincronizarTudoEmLote(100, 10),
            'gateways' => $financeiro->sincronizarGateways(),
            'servicos' => $financeiro->sincronizarServicosEmLote(100, $offset),
            'faturas' => $financeiro->sincronizarFaturasEmLote(100, $offset),
            default => $financeiro->sincronizarClientesEmLote(100, $offset),
        };

        $resultado['escopo'] = $escopo;

        if ($resultado['ok']) {
            Activity::log('whmcs_clientes_sincronizados', $resultado['mensagem']);
        }

        return back()
            ->with('sync_whmcs', $resultado)
            ->with($resultado['ok'] ? 'success' : 'error', $resultado['mensagem']);
    }

    /**
     * A prova do disparo: uma mensagem de verdade, pelo transporte do painel, para a caixa que o
     * administrador digitar.
     *
     * Ao contrário da consulta ao WHMCS, aqui o resultado é uma mensagem no inbox de alguém, e é
     * exatamente isso que a torna útil: credencial errada, porta errada e remetente que não é a
     * conta autenticada são três falhas que nenhum resumo de tela mostra — só o envio mostra. O
     * endereço testado é sempre digitado por quem administra, nunca tirado de uma ficha de cliente,
     * para o botão não virar ferramenta de assédio a cliente.
     */
    public function sondarEmail(Request $request, Correio $correio): RedirectResponse
    {
        $dados = $request->validate(
            ['sonda_email_destino' => ['required', 'email', 'max:190']],
            [],
            ['sonda_email_destino' => 'e-mail de destino do teste'],
        );

        $resultado = $correio->sonda($dados['sonda_email_destino']);
        $tom = match ($resultado['estado']) {
            'ok' => 'success',
            'sem_disparo' => 'warning',
            default => 'error',
        };

        Activity::log('email_sondado', "Disparo de e-mail testado ({$resultado['estado']}).");

        return back()->with('sonda_email', $resultado)->with($tom, $resultado['titulo'].' '.$resultado['texto']);
    }

    /** Dispara mensagem de teste real para o Bot/Grupo do Telegram. */
    public function sondarTelegram(Request $request): RedirectResponse
    {
        $token = trim((string) (ChavesDeIntegracao::vigente('notificacoes_telegram_token') ?: config('services.telegram.bot_token', '')));
        $chatId = trim((string) (ChavesDeIntegracao::vigente('notificacoes_telegram_chat_id') ?: config('services.telegram.chat_id', '')));

        if ($token === '' || $chatId === '') {
            return back()
                ->with('sonda_telegram', [
                    'estado' => 'erro',
                    'titulo' => 'Credenciais ausentes',
                    'texto' => 'Preencha e salve o Token do Bot e o Chat ID da Equipe no Telegram antes de testar.',
                ])
                ->with('error', 'Preencha e salve o Token do Bot e o Chat ID da Equipe no Telegram antes de testar.');
        }

        $ok = Notifica::enviarTelegram(
            $token,
            $chatId,
            'lead_novo',
            '⚡ Sonda de Conexão Telegram — Golden Rastreamento',
            'Parabéns! Teste de conexão disparado pelas Configurações do Painel. O bot e os alertas estão conectados com sucesso.',
            route('admin.telegram.index'),
            [
                'status' => 'Conectado com sucesso',
                'chat_id' => $chatId,
                'solicitado_por' => $request->user()->name,
            ]
        );

        Activity::log('telegram_sondado', 'Conexão com o Bot do Telegram testada ('.($ok ? 'ok' : 'falha').').');

        if ($ok) {
            return back()
                ->with('sonda_telegram', [
                    'estado' => 'ok',
                    'titulo' => 'Entrega confirmada',
                    'texto' => 'Mensagem de teste enviada com sucesso para o Telegram! Verifique o aplicativo.',
                ])
                ->with('success', 'Mensagem de teste enviada com sucesso para o Telegram! Verifique o aplicativo.');
        }

        return back()
            ->with('sonda_telegram', [
                'estado' => 'erro',
                'titulo' => 'Falha no envio',
                'texto' => 'Não foi possível entregar a mensagem no Telegram. Confira o Token do Bot e o Chat ID.',
            ])
            ->with('error', 'Não foi possível entregar a mensagem no Telegram. Confira o Token do Bot e o Chat ID.');
    }

    /** Liga/desliga a loja virtual imediatamente, sem recarregar o formulário. */
    public function loja(Request $request): RedirectResponse
    {
        $ativa = $request->boolean('ativa') ? '1' : '0';
        Setting::set('loja_ativa', $ativa);

        Activity::log('loja_toggle', 'Loja virtual '.($ativa === '1' ? 'ativada' : 'desativada').'.');

        return back()->with('success', $ativa === '1' ? 'Loja ativada.' : 'Loja desativada.');
    }

    /**
     * Regras comerciais da loja: frete (fixo, grátis acima de um valor ou liberado),
     * retirada na loja, chave Pix para o checkout e o e-mail que recebe alerta de venda.
     */
    public function regras(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'loja_frete' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'loja_frete_gratis_acima' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'loja_pix_chave' => ['nullable', 'string', 'max:120'],
            'loja_email_equipe' => ['nullable', 'email', 'max:160'],
            // Correios & Logística
            'correios_cep_origem' => ['nullable', 'string', 'max:12'],
            'correios_codigo_administrativo' => ['nullable', 'string', 'max:60'],
            'correios_cartao_postagem' => ['nullable', 'string', 'max:60'],
            'correios_usuario' => ['nullable', 'string', 'max:80'],
            'correios_senha' => ['nullable', 'string', 'max:120'],
            'correios_prazo_adicional' => ['nullable', 'integer', 'min:0', 'max:30'],
            'correios_taxa_manuseio' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'correios_instrucoes_coleta' => ['nullable', 'string', 'max:1000'],
            // Melhor Envio
            'melhor_envio_token' => ['nullable', 'string', 'max:3000'],
            'melhor_envio_cep_origem' => ['nullable', 'string', 'max:12'],
            'melhor_envio_prazo_adicional' => ['nullable', 'integer', 'min:0', 'max:30'],
            'melhor_envio_taxa_adicional' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'melhor_envio_peso_kg' => ['nullable', 'numeric', 'min:0.05', 'max:100'],
            'melhor_envio_largura_cm' => ['nullable', 'integer', 'min:11', 'max:200'],
            'melhor_envio_altura_cm' => ['nullable', 'integer', 'min:2', 'max:200'],
            'melhor_envio_comprimento_cm' => ['nullable', 'integer', 'min:16', 'max:200'],
            'melhor_envio_servicos' => ['nullable', 'string', 'max:120'],
            // Mercado Livre
            'mercado_livre_access_token' => ['nullable', 'string', 'max:500'],
            'mercado_livre_link_loja' => ['nullable', 'string', 'max:255'],
            'mercado_livre_instrucoes' => ['nullable', 'string', 'max:1000'],
            // Rastreamento universal (Wonca / Seu Rastreio)
            'rastreio_wonca_token' => ['nullable', 'string', 'max:300'],
        ]);

        Setting::set('loja_livre', $request->boolean('loja_livre') ? '1' : '0');
        Setting::set('loja_retirada', $request->boolean('loja_retirada') ? '1' : '0');
        Setting::set('loja_cobrar_primeira_mensalidade', $request->boolean('loja_cobrar_primeira_mensalidade') ? '1' : '0');
        Setting::set('loja_frete_cents', (int) round(((float) ($data['loja_frete'] ?? 0)) * 100));
        Setting::set('loja_frete_gratis_acima_cents', (int) round(((float) ($data['loja_frete_gratis_acima'] ?? 0)) * 100));
        Setting::set('loja_pix_chave', trim($data['loja_pix_chave'] ?? ''));
        Setting::set('loja_email_equipe', strtolower(trim($data['loja_email_equipe'] ?? '')));

        // Correios
        Setting::set('correios_ativo', $request->boolean('correios_ativo') ? '1' : '0');
        Setting::set('correios_coleta_empresa', $request->boolean('correios_coleta_empresa') ? '1' : '0');
        Setting::set('correios_possui_contrato', $request->boolean('correios_possui_contrato') ? '1' : '0');
        Setting::set('correios_sedex_ativo', $request->boolean('correios_sedex_ativo') ? '1' : '0');
        Setting::set('correios_pac_ativo', $request->boolean('correios_pac_ativo') ? '1' : '0');
        Setting::set('correios_cep_origem', trim($data['correios_cep_origem'] ?? ''));
        Setting::set('correios_codigo_administrativo', trim($data['correios_codigo_administrativo'] ?? ''));
        Setting::set('correios_cartao_postagem', trim($data['correios_cartao_postagem'] ?? ''));
        Setting::set('correios_usuario', trim($data['correios_usuario'] ?? ''));
        if (! empty($data['correios_senha'])) {
            Setting::set('correios_senha', trim($data['correios_senha']));
        }
        Setting::set('correios_prazo_adicional', (int) ($data['correios_prazo_adicional'] ?? 1));
        Setting::set('correios_taxa_manuseio_cents', (int) round(((float) ($data['correios_taxa_manuseio'] ?? 0)) * 100));
        Setting::set('correios_instrucoes_coleta', trim($data['correios_instrucoes_coleta'] ?? ''));

        // Melhor Envio
        Setting::set('melhor_envio_ativo', $request->boolean('melhor_envio_ativo') ? '1' : '0');
        Setting::set('melhor_envio_sandbox', $request->boolean('melhor_envio_sandbox') ? '1' : '0');
        if (! empty($data['melhor_envio_token'])) {
            Setting::set('melhor_envio_token', trim($data['melhor_envio_token']));
        }
        Setting::set('melhor_envio_cep_origem', trim($data['melhor_envio_cep_origem'] ?? ''));
        Setting::set('melhor_envio_prazo_adicional', (int) ($data['melhor_envio_prazo_adicional'] ?? 1));
        Setting::set('melhor_envio_taxa_adicional_cents', (int) round(((float) ($data['melhor_envio_taxa_adicional'] ?? 0)) * 100));
        Setting::set('melhor_envio_peso_kg', (string) ($data['melhor_envio_peso_kg'] ?? '0.35'));
        Setting::set('melhor_envio_largura_cm', (int) ($data['melhor_envio_largura_cm'] ?? 16));
        Setting::set('melhor_envio_altura_cm', (int) ($data['melhor_envio_altura_cm'] ?? 8));
        Setting::set('melhor_envio_comprimento_cm', (int) ($data['melhor_envio_comprimento_cm'] ?? 22));
        Setting::set('melhor_envio_servicos', preg_replace('/\s+/', '', trim($data['melhor_envio_servicos'] ?? '')) ?? '');

        // Mercado Livre
        Setting::set('mercado_livre_envio_ativo', $request->boolean('mercado_livre_envio_ativo') ? '1' : '0');
        if (! empty($data['mercado_livre_access_token'])) {
            Setting::set('mercado_livre_access_token', trim($data['mercado_livre_access_token']));
        }
        Setting::set('mercado_livre_link_loja', trim($data['mercado_livre_link_loja'] ?? ''));
        Setting::set('mercado_livre_instrucoes', trim($data['mercado_livre_instrucoes'] ?? ''));

        if (! empty($data['rastreio_wonca_token'])) {
            Setting::set('rastreio_wonca_token', trim($data['rastreio_wonca_token']));
        }

        Activity::log('loja_regras', 'Regras comerciais e logística da loja atualizadas.');

        return back()->with('success', 'Regras da loja e logística salvas com sucesso.');
    }

    public function testarMelhorEnvio(MelhorEnvioService $melhorEnvio): RedirectResponse
    {
        $res = $melhorEnvio->testarConexao();

        return back()->with($res['ok'] ? 'success' : 'error', $res['mensagem']);
    }

    public function limparCache(): RedirectResponse
    {
        Artisan::call('optimize:clear');
        Cache::flush();

        Activity::log('sistema_cache_limpo', 'Cache do sistema (aplicação, views, rotas e configurações) limpo manualmente pelo painel.');

        return back()->with('success', 'Cache do sistema limpo com sucesso (aplicação, views, rotas e configurações).');
    }
}
