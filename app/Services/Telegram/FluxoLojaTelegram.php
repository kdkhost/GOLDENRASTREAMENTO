<?php

namespace App\Services\Telegram;

use App\Mail\PedidoNovoEquipe;
use App\Mail\PedidoRecebido;
use App\Models\Activity;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\TelegramSessao;
use App\Services\Correios\CorreiosService;
use App\Services\MelhorEnvio\MelhorEnvioService;
use App\Services\Whmcs\Cliente as Financeiro;
use App\Support\Carrinho;
use App\Support\Notifica;
use App\Support\PortalDoCliente;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Vitrine, detalhes de produto com foto e checkout completo direto no Bot do Telegram.
 */
final class FluxoLojaTelegram
{
    public const FLUXO = 'compra';

    private const POR_PAGINA = 6;

    public function __construct(
        private readonly TelegramBotApi $api,
        private readonly Financeiro $financeiro,
        private readonly CorreiosService $correios,
        private readonly MelhorEnvioService $melhorEnvio,
    ) {}

    public function listarCatalogo(TelegramSessao $sessao, ?string $categoriaSlug = null, int $pagina = 0): void
    {
        $chatId = (string) $sessao->chat_id;
        $sessao->encerrarFluxo();

        if (Setting::get('loja_ativa', '1') !== '1') {
            $this->api->enviarMensagem(
                $chatId,
                '🛒 A loja virtual está temporariamente pausada. Entre em contato com nossa equipe comercial para orçamentos.',
                TecladoTelegram::menuPrincipal($this->api->urlComunidade() ?: null)
            );

            return;
        }

        $produtos = collect(Product::catalogoParaSite())
            ->when($categoriaSlug !== null && $categoriaSlug !== '', fn ($c) => $c->where('categoria_slug', $categoriaSlug))
            ->values();

        if ($produtos->isEmpty()) {
            $this->api->enviarMensagem($chatId, '🛒 Nenhum produto disponível nessa categoria no momento.', TecladoTelegram::menuPrincipal());

            return;
        }

        $paginaSegura = max(0, $pagina);
        $fatia = $produtos->slice($paginaSegura * self::POR_PAGINA, self::POR_PAGINA);
        $temProxima = $produtos->count() > (($paginaSegura + 1) * self::POR_PAGINA);

        $teclado = [];

        // Filtros rápidos de categorias na primeira linha
        $categorias = collect(Product::categoriasDaVitrine())->where('slug', '!=', '')->take(4);
        if ($categorias->isNotEmpty() && ($categoriaSlug === null || $categoriaSlug === '')) {
            $linhaCats = [];
            foreach ($categorias as $cat) {
                $linhaCats[] = ['text' => '🏷️ '.mb_substr((string) $cat['nome'], 0, 18), 'callback_data' => 'loja:cat:'.$cat['slug'].':0'];
                if (count($linhaCats) === 2) {
                    $teclado[] = $linhaCats;
                    $linhaCats = [];
                }
            }
            if ($linhaCats !== []) {
                $teclado[] = $linhaCats;
            }
        } elseif ($categoriaSlug !== null && $categoriaSlug !== '') {
            $teclado[] = [['text' => '📋 Ver todas as categorias', 'callback_data' => 'loja:lista:0']];
        }

        foreach ($fatia as $p) {
            $preco = ($p['sob_consulta'] ?? false)
                ? 'Sob consulta'
                : brl((int) ($p['preco'] ?? 0));
            $teclado[] = [[
                'text' => mb_substr((string) $p['nome'], 0, 28)." — {$preco}",
                'callback_data' => 'prod:ver:'.$p['id'],
            ]];
        }

        $paginacao = [];
        $baseCallback = ($categoriaSlug !== null && $categoriaSlug !== '') ? 'loja:cat:'.$categoriaSlug.':' : 'loja:lista:';
        if ($paginaSegura > 0) {
            $paginacao[] = ['text' => '⬅️ Anteriores', 'callback_data' => $baseCallback.($paginaSegura - 1)];
        }
        if ($temProxima) {
            $paginacao[] = ['text' => 'Próximos ➡️', 'callback_data' => $baseCallback.($paginaSegura + 1)];
        }
        if ($paginacao !== []) {
            $teclado[] = $paginacao;
        }

        $teclado[] = [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']];

        $tituloCat = ($categoriaSlug !== null && $categoriaSlug !== '') ? " ({$this->esc($categoriaSlug)})" : '';
        $this->api->enviarMensagem(
            $chatId,
            "🛒 <b>Catálogo Golden Rastreamento{$tituloCat}</b>\n\nEscolha um produto abaixo para ver detalhes completos, foto e botão de compra:",
            $teclado
        );
    }

    public function mostrarProduto(string $chatId, int|string $identificador): void
    {
        if (Setting::get('loja_ativa', '1') !== '1') {
            $this->api->enviarMensagem($chatId, '🛒 A loja virtual está temporariamente pausada.', TecladoTelegram::menuPrincipal());

            return;
        }

        $produto = is_numeric($identificador)
            ? Product::doCatalogo((int) $identificador)
            : Product::paraSite((string) $identificador);

        if ($produto === null) {
            $this->api->enviarMensagem($chatId, '❌ Este produto não foi encontrado ou não está mais disponível.', TecladoTelegram::menuPrincipal());

            return;
        }

        $linhas = ["📡 <b>{$this->esc((string) $produto['nome'])}</b>"];
        if (! empty($produto['categoria'])) {
            $linhas[] = '🏷️ Categoria: <i>'.$this->esc((string) $produto['categoria']).'</i>';
        }
        if (! empty($produto['resumo'])) {
            $linhas[] = "\n".$this->esc((string) $produto['resumo']);
        }

        $recursos = array_slice((array) ($produto['recursos_itens'] ?? []), 0, 4);
        if ($recursos !== []) {
            $linhas[] = "\n✨ <b>Destaques inclusos:</b>";
            foreach ($recursos as $rec) {
                $linhas[] = '• '.$this->esc((string) ($rec['titulo'] ?? ''));
            }
        }

        $linhas[] = '';
        if (! empty($produto['sob_consulta'])) {
            $linhas[] = '💰 <b>Investimento:</b> Sob consulta personalizada';
        } else {
            if (! empty($produto['promocao'])) {
                $linhas[] = '🔥 <b>Oferta:</b> <s>'.brl((int) $produto['preco_cents']).'</s> <b>'.brl((int) $produto['preco']).'</b>';
            } else {
                $linhas[] = '💰 <b>Valor / Adesão:</b> <b>'.brl((int) ($produto['preco'] ?? 0)).'</b>';
            }
            if ((int) ($produto['mensalidade'] ?? 0) > 0) {
                $linhas[] = '🔁 <b>Mensalidade plataforma/chip:</b> '.brl((int) $produto['mensalidade']).'/mês';
            }
        }

        $badges = [];
        if (! empty($produto['anatel_homologado'])) {
            $badges[] = '✅ Homologado Anatel';
        }
        if (! empty($produto['garantia'])) {
            $badges[] = '🛡️ Garantia: '.$this->esc((string) $produto['garantia']);
        }
        $badges[] = ! empty($produto['disponivel']) ? '🟢 Pronta entrega' : '🔴 Esgotado no momento';
        $linhas[] = implode(' · ', $badges);

        $teclado = [];
        if (! empty($produto['sob_consulta'])) {
            $whats = preg_replace('/\D/', '', (string) config('golden.whatsapp', Setting::get('contato_whatsapp', '')));
            if ($whats !== '') {
                $teclado[] = [['text' => '💬 Solicitar Proposta Comercial', 'url' => 'https://wa.me/'.$whats.'?text='.urlencode('Olá! Tenho interesse em '.$produto['nome'])]];
            }
        } elseif (! empty($produto['disponivel'])) {
            $teclado[] = [['text' => '🛒 Comprar pelo Telegram', 'callback_data' => 'comprar:iniciar:'.$produto['id']]];
        }

        $teclado[] = [
            ['text' => '🌐 Ver no Site', 'url' => route('site.loja.produto', (string) $produto['slug'])],
            ['text' => '⬅️ Voltar à Loja', 'callback_data' => 'loja:lista:0'],
        ];

        $imagem = (string) ($produto['imagem'] ?? '');
        $legenda = implode("\n", $linhas);

        if ($imagem !== '') {
            $this->api->enviarFoto($chatId, $imagem, $legenda, $teclado);

            return;
        }

        $this->api->enviarMensagem($chatId, $legenda, $teclado);
    }

    public function processarCallback(TelegramSessao $sessao, string $acao): void
    {
        $chatId = (string) $sessao->chat_id;

        if ($acao === 'loja:lista' || str_starts_with($acao, 'loja:lista:')) {
            $pagina = (int) (substr($acao, strlen('loja:lista:')) ?: 0);
            $this->listarCatalogo($sessao, null, $pagina);

            return;
        }

        if (str_starts_with($acao, 'loja:cat:')) {
            $partes = explode(':', substr($acao, strlen('loja:cat:')));
            $this->listarCatalogo($sessao, $partes[0] ?? null, (int) ($partes[1] ?? 0));

            return;
        }

        if (str_starts_with($acao, 'prod:ver:')) {
            $id = substr($acao, strlen('prod:ver:'));
            $this->mostrarProduto($chatId, $id);

            return;
        }

        if (str_starts_with($acao, 'comprar:iniciar:')) {
            $produtoId = (int) substr($acao, strlen('comprar:iniciar:'));
            $this->iniciarCheckout($sessao, $produtoId);

            return;
        }

        if ($sessao->fluxo !== self::FLUXO) {
            $this->listarCatalogo($sessao);

            return;
        }

        if (str_starts_with($acao, 'comprar:chip:')) {
            $op = substr($acao, strlen('comprar:chip:'));
            $dados = (array) ($sessao->dados_json ?? []);
            $dados['operadora'] = $op;
            $this->perguntarQuantidade($sessao, $dados);

            return;
        }

        if (str_starts_with($acao, 'comprar:qtd:')) {
            $qtd = max(1, (int) substr($acao, strlen('comprar:qtd:')));
            $this->definirQuantidade($sessao, $qtd);

            return;
        }

        if ($acao === 'comprar:usar_cadastro') {
            $this->preencherClienteVinculado($sessao);

            return;
        }

        if ($acao === 'comprar:novo_cadastro') {
            $dados = (array) ($sessao->dados_json ?? []);
            $sessao->avancarPasso('nome', $dados);
            $this->api->enviarMensagem($chatId, '👤 Digite o <b>nome completo</b> para o pedido:', TecladoTelegram::cancelar());

            return;
        }

        if (str_starts_with($acao, 'comprar:entrega:')) {
            $modo = substr($acao, strlen('comprar:entrega:'));
            $this->definirModalidadeEntrega($sessao, $modo);

            return;
        }

        if ($acao === 'comprar:usar_endereco') {
            $this->usarEnderecoDoCadastro($sessao);

            return;
        }

        if ($acao === 'comprar:novo_endereco') {
            $dados = (array) ($sessao->dados_json ?? []);
            $sessao->avancarPasso('cep', $dados);
            $this->api->enviarMensagem($chatId, '📮 Informe o <b>CEP</b> de entrega (8 dígitos):', TecladoTelegram::cancelar());

            return;
        }

        if ($acao === 'comprar:cupom_pular') {
            $this->perguntarPagamento($sessao, (array) ($sessao->dados_json ?? []));

            return;
        }

        if (str_starts_with($acao, 'comprar:pag:')) {
            $metodo = substr($acao, strlen('comprar:pag:'));
            $dados = (array) ($sessao->dados_json ?? []);
            $dados['pagamento'] = $metodo;
            $this->mostrarResumoConfirmacao($sessao, $dados);

            return;
        }

        if ($acao === 'comprar:confirmar') {
            $this->finalizarPedido($sessao);
        }
    }

    public function processarTexto(TelegramSessao $sessao, string $texto): void
    {
        $chatId = (string) $sessao->chat_id;
        if ($sessao->fluxoExpirado()) {
            $sessao->encerrarFluxo();
            $this->api->enviarMensagem($chatId, '⏱ Seu carrinho temporário no Telegram expirou. Escolha novamente na loja:', TecladoTelegram::menuPrincipal());

            return;
        }

        $dados = (array) ($sessao->dados_json ?? []);
        $limpo = trim($texto);

        switch ($sessao->passo) {
            case 'qtd':
                $qtd = (int) preg_replace('/\D/', '', $limpo);
                if ($qtd < 1 || $qtd > 999) {
                    $this->api->enviarMensagem($chatId, 'Digite uma quantidade entre 1 e 999:', TecladoTelegram::cancelar());

                    return;
                }
                $this->definirQuantidade($sessao, $qtd);

                return;

            case 'nome':
                if (mb_strlen($limpo) < 3) {
                    $this->api->enviarMensagem($chatId, 'Informe o nome completo (mínimo 3 letras):', TecladoTelegram::cancelar());

                    return;
                }
                $dados['nome'] = mb_substr($limpo, 0, 160);
                $sessao->avancarPasso('email', $dados);
                $this->api->enviarMensagem($chatId, '📧 Informe seu <b>e-mail</b>:', TecladoTelegram::cancelar());

                return;

            case 'email':
                $email = Str::lower($limpo);
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $this->api->enviarMensagem($chatId, '❌ E-mail inválido. Digite novamente:', TecladoTelegram::cancelar());

                    return;
                }
                $dados['email'] = $email;
                $sessao->avancarPasso('telefone', $dados);
                $this->api->enviarMensagem($chatId, '📱 Informe seu <b>WhatsApp / Telefone com DDD</b>:', TecladoTelegram::cancelar());

                return;

            case 'telefone':
                $tel = preg_replace('/\D/', '', $limpo) ?: '';
                if (strlen($tel) < 10) {
                    $this->api->enviarMensagem($chatId, '❌ Informe um telefone com DDD válido:', TecladoTelegram::cancelar());

                    return;
                }
                $dados['telefone'] = $tel;
                $sessao->avancarPasso('documento', $dados);
                $this->api->enviarMensagem($chatId, '🪪 Informe seu <b>CPF ou CNPJ</b>:', TecladoTelegram::cancelar());

                return;

            case 'documento':
                $doc = PortalDoCliente::documento($limpo);
                if (! in_array(strlen($doc), [11, 14], true)) {
                    $this->api->enviarMensagem($chatId, '❌ Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido:', TecladoTelegram::cancelar());

                    return;
                }
                $dados['documento'] = $doc;
                $dados['tipo_pessoa'] = strlen($doc) === 14 ? 'juridica' : 'fisica';
                $this->perguntarEntrega($sessao, $dados);

                return;

            case 'cep':
                $cep = preg_replace('/\D/', '', $limpo) ?: '';
                if (strlen($cep) !== 8) {
                    $this->api->enviarMensagem($chatId, '❌ Informe um CEP válido com 8 dígitos (ex: 37185016):', TecladoTelegram::cancelar());

                    return;
                }
                $dados['cep'] = $cep;
                $viaCep = $this->consultarViaCep($cep);
                if ($viaCep !== null && $viaCep['cidade'] !== '' && $viaCep['uf'] !== '') {
                    $dados['cidade'] = $viaCep['cidade'];
                    $dados['uf'] = strtoupper($viaCep['uf']);
                    $dados['bairro'] = $viaCep['bairro'] ?: 'Centro';
                    if ($viaCep['logradouro'] !== '') {
                        $dados['endereco_base'] = $viaCep['logradouro'];
                        $sessao->avancarPasso('numero_endereco', $dados);
                        $this->api->enviarMensagem(
                            $chatId,
                            "📍 CEP localizado: <b>{$this->esc($viaCep['resumo'])}</b>\n\nInforme o <b>número e complemento</b> (ex: <code>120, Casa</code>):",
                            TecladoTelegram::cancelar()
                        );

                        return;
                    }
                }
                $sessao->avancarPasso('endereco_completo', $dados);
                $this->api->enviarMensagem(
                    $chatId,
                    '📍 Informe o endereço completo no formato: <code>Rua e Número - Bairro, Cidade/UF</code>',
                    TecladoTelegram::cancelar()
                );

                return;

            case 'numero_endereco':
                $dados['endereco'] = trim(($dados['endereco_base'] ?? '').', '.$limpo, ', ');
                $this->calcularFreteEPerguntarCupom($sessao, $dados);

                return;

            case 'endereco_completo':
                $this->preencherEnderecoManual($sessao, $dados, $limpo);

                return;

            case 'cupom':
                $this->aplicarCupomTexto($sessao, $dados, $limpo);

                return;
        }
    }

    private function iniciarCheckout(TelegramSessao $sessao, int $produtoId): void
    {
        $chatId = (string) $sessao->chat_id;
        $produto = Product::find($produtoId);

        if ($produto === null || ! $produto->ativo || $produto->sob_consulta || ! $produto->disponivel()) {
            $this->api->enviarMensagem($chatId, '❌ Produto indisponível para compra direta no momento.', TecladoTelegram::menuPrincipal());

            return;
        }

        $dados = ['produto_id' => $produto->id];

        if ($produto->permiteEscolhaChip()) {
            $operadoras = $produto->operadorasConfiguradas();
            if (count($operadoras) > 1) {
                $sessao->iniciarFluxo(self::FLUXO, 'operadora', $dados, 25);
                $teclado = [];
                foreach ($operadoras as $codigo => $op) {
                    $mensal = ! empty($op['mensalidade_formatada']) ? ' ('.$op['mensalidade_formatada'].')' : '';
                    $teclado[] = [[
                        'text' => (string) $op['nome'].$mensal,
                        'callback_data' => 'comprar:chip:'.$codigo,
                    ]];
                }
                $teclado[] = [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']];

                $this->api->enviarMensagem(
                    $chatId,
                    "🛒 <b>Comprando: {$this->esc($produto->nome)}</b>\n\nEscolha a operadora do <b>Chip M2M</b>:",
                    $teclado
                );

                return;
            }
            $dados['operadora'] = $produto->operadoraPadrao();
        }

        $this->perguntarQuantidade($sessao, $dados);
    }

    /** @param array<string, mixed> $dados */
    private function perguntarQuantidade(TelegramSessao $sessao, array $dados): void
    {
        $produto = Product::find((int) ($dados['produto_id'] ?? 0));
        if ($produto === null) {
            $this->listarCatalogo($sessao);

            return;
        }

        $sessao->iniciarFluxo(self::FLUXO, 'qtd', $dados, 25);
        $teclado = [
            [
                ['text' => '1 unidade', 'callback_data' => 'comprar:qtd:1'],
                ['text' => '2 unidades', 'callback_data' => 'comprar:qtd:2'],
                ['text' => '3 unidades', 'callback_data' => 'comprar:qtd:3'],
            ],
            [
                ['text' => '5 unidades', 'callback_data' => 'comprar:qtd:5'],
                ['text' => '10 unidades', 'callback_data' => 'comprar:qtd:10'],
            ],
            [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']],
        ];

        $this->api->enviarMensagem(
            (string) $sessao->chat_id,
            "📦 Quantas unidades de <b>{$this->esc($produto->nome)}</b> você deseja? (Escolha abaixo ou digite o número)",
            $teclado
        );
    }

    private function definirQuantidade(TelegramSessao $sessao, int $qtd): void
    {
        $chatId = (string) $sessao->chat_id;
        $dados = (array) ($sessao->dados_json ?? []);
        $produto = Product::find((int) ($dados['produto_id'] ?? 0));

        if ($produto === null) {
            $this->listarCatalogo($sessao);

            return;
        }

        if ($produto->controle_estoque && $produto->estoque < $qtd) {
            $this->api->enviarMensagem(
                $chatId,
                "⚠️ Estoque disponível de <b>{$this->esc($produto->nome)}</b>: <b>{$produto->estoque}</b> unidade(s). Informe uma quantidade menor:",
                TecladoTelegram::cancelar()
            );

            return;
        }

        $dados['quantidade'] = $qtd;
        $cliente = $sessao->clienteVinculado();

        if ($cliente !== null && filled($cliente->nome) && filled($cliente->email) && filled($cliente->documento) && filled($cliente->telefone)) {
            $sessao->avancarPasso('usar_cadastro', $dados);
            $this->api->enviarMensagem(
                $chatId,
                "👤 Deseja usar os dados da sua conta vinculada (<b>{$this->esc($cliente->nome)}</b>)?",
                [
                    [['text' => '✅ Usar Meus Dados Cadastrados', 'callback_data' => 'comprar:usar_cadastro']],
                    [['text' => '✏️ Informar Outros Dados', 'callback_data' => 'comprar:novo_cadastro']],
                    [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']],
                ]
            );

            return;
        }

        $sessao->avancarPasso('nome', $dados);
        $this->api->enviarMensagem($chatId, '👤 Para concluir o pedido, digite seu <b>nome completo</b>:', TecladoTelegram::cancelar());
    }

    private function preencherClienteVinculado(TelegramSessao $sessao): void
    {
        $cliente = $sessao->clienteVinculado();
        $dados = (array) ($sessao->dados_json ?? []);

        if ($cliente === null) {
            $sessao->avancarPasso('nome', $dados);
            $this->api->enviarMensagem((string) $sessao->chat_id, '👤 Digite seu <b>nome completo</b>:', TecladoTelegram::cancelar());

            return;
        }

        $doc = PortalDoCliente::documento((string) $cliente->documento);
        $dados['nome'] = $cliente->nome;
        $dados['email'] = (string) $cliente->emailDeAcesso();
        $dados['telefone'] = preg_replace('/\D/', '', (string) $cliente->telefone) ?: '31999999999';
        $dados['documento'] = $doc;
        $dados['tipo_pessoa'] = strlen($doc) === 14 ? 'juridica' : 'fisica';

        $this->perguntarEntrega($sessao, $dados);
    }

    /** @param array<string, mixed> $dados */
    private function perguntarEntrega(TelegramSessao $sessao, array $dados): void
    {
        $chatId = (string) $sessao->chat_id;
        if (Setting::get('loja_retirada', '0') !== '1') {
            $this->definirModalidadeEntrega($sessao, 'entrega', $dados);

            return;
        }

        $sessao->avancarPasso('entrega', $dados);
        $this->api->enviarMensagem(
            $chatId,
            '🚚 Como prefere receber seu pedido?',
            [
                [['text' => '🚚 Entrega no meu endereço (Correios/Transportadora)', 'callback_data' => 'comprar:entrega:entrega']],
                [['text' => '🏪 Retirar na loja (Frete Grátis)', 'callback_data' => 'comprar:entrega:retira']],
                [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']],
            ]
        );
    }

    /** @param array<string, mixed>|null $dadosOverride */
    private function definirModalidadeEntrega(TelegramSessao $sessao, string $modo, ?array $dadosOverride = null): void
    {
        $chatId = (string) $sessao->chat_id;
        $dados = $dadosOverride ?? (array) ($sessao->dados_json ?? []);
        $dados['entrega'] = $modo === 'retira' ? 'retira' : 'entrega';

        if ($dados['entrega'] === 'retira') {
            $dados['frete_cents'] = 0;
            $dados['transportadora'] = 'retira';
            $dados['endereco'] = Setting::get('contato_endereco', 'Retirada na loja Golden');
            $dados['bairro'] = 'Centro';
            $dados['cidade'] = trim((string) Setting::get('empresa_cidade', 'Três Pontas'));
            $dados['uf'] = 'MG';
            $dados['cep'] = preg_replace('/\D/', '', (string) Setting::get('empresa_cep', '37185016')) ?: '37185016';
            $this->perguntarCupom($sessao, $dados);

            return;
        }

        $cliente = $sessao->clienteVinculado();
        if ($cliente !== null && filled($cliente->endereco) && filled($cliente->cidade) && filled($cliente->uf) && filled($cliente->cep)) {
            $sessao->avancarPasso('endereco_salvo', $dados);
            $resumoEnd = "{$cliente->endereco}, {$cliente->cidade}/{$cliente->uf} (CEP {$cliente->cep})";
            $this->api->enviarMensagem(
                $chatId,
                "📍 Entregar no endereço do seu cadastro?\n\n<i>{$this->esc($resumoEnd)}</i>",
                [
                    [['text' => '📍 Usar Endereço Cadastrado', 'callback_data' => 'comprar:usar_endereco']],
                    [['text' => '✏️ Digitar Outro Endereço / CEP', 'callback_data' => 'comprar:novo_endereco']],
                ]
            );

            return;
        }

        $sessao->avancarPasso('cep', $dados);
        $this->api->enviarMensagem($chatId, '📮 Informe o <b>CEP</b> para entrega e cálculo do frete (8 dígitos):', TecladoTelegram::cancelar());
    }

    private function usarEnderecoDoCadastro(TelegramSessao $sessao): void
    {
        $cliente = $sessao->clienteVinculado();
        $dados = (array) ($sessao->dados_json ?? []);

        if ($cliente === null) {
            $sessao->avancarPasso('cep', $dados);
            $this->api->enviarMensagem((string) $sessao->chat_id, '📮 Informe o <b>CEP</b>:', TecladoTelegram::cancelar());

            return;
        }

        $dados['cep'] = preg_replace('/\D/', '', (string) $cliente->cep) ?: '37185016';
        $dados['endereco'] = (string) $cliente->endereco;
        $dados['bairro'] = 'Centro';
        $dados['cidade'] = (string) $cliente->cidade;
        $dados['uf'] = strtoupper((string) $cliente->uf);

        $this->calcularFreteEPerguntarCupom($sessao, $dados);
    }

    /** @param array<string, mixed> $dados */
    private function preencherEnderecoManual(TelegramSessao $sessao, array $dados, string $limpo): void
    {
        if (mb_strlen($limpo) < 8) {
            $this->api->enviarMensagem((string) $sessao->chat_id, 'Informe rua, número, bairro, cidade e UF:', TecladoTelegram::cancelar());

            return;
        }

        $cidade = 'Três Pontas';
        $uf = 'MG';
        $bairro = 'Centro';
        $endereco = $limpo;

        if (preg_match('/([^,]+)[,\/]\s*([A-Za-z]{2})\s*$/', $limpo, $m)) {
            $cidade = trim($m[1]);
            $uf = strtoupper($m[2]);
            $antes = trim(substr($limpo, 0, -strlen($m[0])), ' ,-');
            if (str_contains($antes, '-')) {
                [$rua, $b] = array_map('trim', explode('-', $antes, 2));
                $endereco = $rua ?: $limpo;
                $bairro = $b ?: 'Centro';
            } else {
                $endereco = $antes ?: $limpo;
            }
        }

        $dados['endereco'] = mb_substr($endereco, 0, 160);
        $dados['bairro'] = mb_substr($bairro, 0, 96);
        $dados['cidade'] = mb_substr($cidade, 0, 96);
        $dados['uf'] = $uf;

        $this->calcularFreteEPerguntarCupom($sessao, $dados);
    }

    /** @param array<string, mixed> $dados */
    private function calcularFreteEPerguntarCupom(TelegramSessao $sessao, array $dados): void
    {
        $produto = Product::find((int) ($dados['produto_id'] ?? 0));
        $qtd = max(1, (int) ($dados['quantidade'] ?? 1));
        $subtotal = $produto ? $produto->preco() * $qtd : 0;

        $frete = Carrinho::fretePara($subtotal, 'entrega');
        $transportadora = 'correios';

        try {
            $linhas = $produto ? [['id' => $produto->id, 'preco' => $produto->preco(), 'quantidade' => $qtd]] : [];
            $opcoesMe = $this->melhorEnvio->calcularFrete((string) ($dados['cep'] ?? ''), $subtotal, $linhas);
            $opcoesCorreios = $this->correios->calcularFrete((string) ($dados['cep'] ?? ''), $subtotal);
            $todas = array_values(array_filter(array_merge($opcoesMe, $opcoesCorreios), fn ($o) => is_array($o) && isset($o['valor_cents'])));
            if ($todas !== []) {
                usort($todas, fn (array $a, array $b): int => (int) $a['valor_cents'] <=> (int) $b['valor_cents']);
                $frete = (int) $todas[0]['valor_cents'];
                $transportadora = (string) ($todas[0]['id'] ?? 'correios');
            }
        } catch (Throwable) {
            // Mantém cálculo padrão da loja se transportadora estiver offline
        }

        $dados['frete_cents'] = $frete;
        $dados['transportadora'] = $transportadora;

        $this->perguntarCupom($sessao, $dados);
    }

    /** @param array<string, mixed> $dados */
    private function perguntarCupom(TelegramSessao $sessao, array $dados): void
    {
        $sessao->avancarPasso('cupom', $dados);
        $this->api->enviarMensagem(
            (string) $sessao->chat_id,
            '🏷️ Possui algum <b>cupom de desconto</b>? Digite o código ou clique em continuar:',
            [
                [['text' => 'Continuar sem cupom ➡️', 'callback_data' => 'comprar:cupom_pular']],
                [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']],
            ]
        );
    }

    /** @param array<string, mixed> $dados */
    private function aplicarCupomTexto(TelegramSessao $sessao, array $dados, string $codigo): void
    {
        $chatId = (string) $sessao->chat_id;
        $cupom = Coupon::where('codigo', strtoupper(trim($codigo)))->first();

        if ($cupom === null) {
            $this->api->enviarMensagem($chatId, '❌ Cupom não encontrado. Digite outro código ou continue:', [
                [['text' => 'Continuar sem cupom ➡️', 'callback_data' => 'comprar:cupom_pular']],
            ]);

            return;
        }

        $produto = Product::find((int) ($dados['produto_id'] ?? 0));
        $qtd = max(1, (int) ($dados['quantidade'] ?? 1));
        $hoje = $produto ? $this->subtotalHoje($produto, $qtd, $dados['operadora'] ?? null) : 0;

        $validacao = $cupom->validarParaCompra($hoje, (string) ($dados['email'] ?? ''), (string) ($dados['documento'] ?? ''));
        if (! $validacao['ok']) {
            $this->api->enviarMensagem($chatId, '❌ '.$this->esc((string) $validacao['erro']).' Digite outro código ou continue:', [
                [['text' => 'Continuar sem cupom ➡️', 'callback_data' => 'comprar:cupom_pular']],
            ]);

            return;
        }

        $dados['cupom_codigo'] = $cupom->codigo;
        $this->perguntarPagamento($sessao, $dados, "🎟️ Cupom <b>{$this->esc($cupom->codigo)}</b> aplicado!\n\n");
    }

    /** @param array<string, mixed> $dados */
    private function perguntarPagamento(TelegramSessao $sessao, array $dados, string $abertura = ''): void
    {
        $sessao->avancarPasso('pagamento', $dados);
        $teclado = [
            [['text' => '💠 Pix (Aprovação imediata)', 'callback_data' => 'comprar:pag:pix']],
            [['text' => '💳 Cartão de Crédito', 'callback_data' => 'comprar:pag:cartao']],
            [['text' => '📄 Boleto Bancário', 'callback_data' => 'comprar:pag:boleto']],
        ];
        if (($dados['entrega'] ?? '') === 'retira') {
            $teclado[] = [['text' => '💵 Pagamento na retirada', 'callback_data' => 'comprar:pag:retirada']];
        }
        $teclado[] = [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']];

        $this->api->enviarMensagem($chatId = (string) $sessao->chat_id, $abertura.'💳 Escolha a <b>forma de pagamento</b>:', $teclado);
    }

    /** @param array<string, mixed> $dados */
    private function mostrarResumoConfirmacao(TelegramSessao $sessao, array $dados): void
    {
        $produto = Product::find((int) ($dados['produto_id'] ?? 0));
        if ($produto === null) {
            $this->listarCatalogo($sessao);

            return;
        }

        $calculo = $this->calcularTotais($produto, $dados);
        $sessao->avancarPasso('confirmar', $dados);

        $linhas = [
            '📋 <b>Resumo do Seu Pedido</b>',
            '',
            '• <b>Produto:</b> '.$this->esc($produto->nome).' (x'.$calculo['qtd'].')',
        ];
        if (! empty($calculo['operadora'])) {
            $linhas[] = '• <b>Chip M2M:</b> '.strtoupper((string) $calculo['operadora']);
        }
        $linhas[] = '• <b>Adesão / Equipamento:</b> '.brl($calculo['subtotal']);
        if ($calculo['mensalidade_hoje'] > 0) {
            $linhas[] = '• <b>1ª Mensalidade:</b> '.brl($calculo['mensalidade_hoje']);
        }
        if ($calculo['frete'] > 0) {
            $linhas[] = '• <b>Frete:</b> '.brl($calculo['frete']);
        } else {
            $linhas[] = '• <b>Frete:</b> Grátis';
        }
        if ($calculo['desconto'] > 0) {
            $linhas[] = '• <b>Desconto ('.$this->esc((string) ($dados['cupom_codigo'] ?? '')).'):</b> -'.brl($calculo['desconto']);
        }
        $linhas[] = "\n💰 <b>Total a pagar: ".brl($calculo['total']).'</b>';
        $linhas[] = '💳 <b>Pagamento:</b> '.(Order::PAGAMENTOS[(string) ($dados['pagamento'] ?? 'pix')] ?? 'Pix');
        $linhas[] = '📍 <b>Entrega:</b> '.$this->esc((string) ($dados['endereco'] ?? '').' — '.($dados['cidade'] ?? '').'/'.($dados['uf'] ?? ''));

        $this->api->enviarMensagem((string) $sessao->chat_id, implode("\n", $linhas), [
            [['text' => '✅ Confirmar e Finalizar Compra', 'callback_data' => 'comprar:confirmar']],
            [['text' => '❌ Cancelar', 'callback_data' => 'menu:inicio']],
        ]);
    }

    private function finalizarPedido(TelegramSessao $sessao): void
    {
        $chatId = (string) $sessao->chat_id;
        $dados = (array) ($sessao->dados_json ?? []);
        $produtoId = (int) ($dados['produto_id'] ?? 0);

        if ($produtoId <= 0) {
            $this->listarCatalogo($sessao);

            return;
        }

        try {
            $pedido = DB::transaction(function () use ($sessao, $dados, $produtoId, $chatId): Order {
                $produto = Product::whereKey($produtoId)->where('ativo', true)->lockForUpdate()->first();
                if ($produto === null || $produto->sob_consulta) {
                    throw new \RuntimeException('Este produto não está mais disponível para compra direta.');
                }

                $calculo = $this->calcularTotais($produto, $dados);
                if ($produto->controle_estoque && $produto->estoque < $calculo['qtd']) {
                    throw new \RuntimeException("Estoque insuficiente de {$produto->nome}. Restam {$produto->estoque} unidade(s).");
                }

                $cupom = null;
                $desconto = 0;
                $frete = $calculo['frete'];
                if (! empty($dados['cupom_codigo'])) {
                    $cupom = Coupon::where('codigo', $dados['cupom_codigo'])->lockForUpdate()->first();
                    if ($cupom !== null) {
                        $validacao = $cupom->validarParaCompra($calculo['subtotal_hoje'], (string) $dados['email'], (string) $dados['documento']);
                        if (! $validacao['ok']) {
                            throw new \RuntimeException((string) $validacao['erro']);
                        }
                        $calcCupom = $cupom->calcularDesconto($calculo['subtotal_hoje']);
                        $desconto = (int) $calcCupom['desconto_cents'];
                        if ($calcCupom['frete_gratis']) {
                            $frete = 0;
                        }
                    }
                }

                $cliente = $this->clienteDaCompra($sessao, $dados, $chatId);
                $total = max(0, $calculo['subtotal_hoje'] - $desconto) + $frete;

                $pedido = Order::create([
                    'nome' => (string) $dados['nome'],
                    'email' => (string) $dados['email'],
                    'telefone' => (string) $dados['telefone'],
                    'tipo_pessoa' => (string) ($dados['tipo_pessoa'] ?? 'fisica'),
                    'documento' => (string) $dados['documento'],
                    'entrega' => (string) ($dados['entrega'] ?? 'entrega'),
                    'transportadora' => (string) ($dados['transportadora'] ?? 'correios'),
                    'endereco' => (string) ($dados['endereco'] ?? 'A combinar'),
                    'bairro' => (string) ($dados['bairro'] ?? 'Centro'),
                    'cidade' => (string) ($dados['cidade'] ?? 'Três Pontas'),
                    'uf' => strtoupper((string) ($dados['uf'] ?? 'MG')),
                    'cep' => preg_replace('/\D/', '', (string) ($dados['cep'] ?? '')) ?: null,
                    'subtotal_cents' => $calculo['subtotal'],
                    'mensalidade_total_cents' => $calculo['mensalidade_total'],
                    'frete_cents' => $frete,
                    'desconto_cents' => $desconto,
                    'coupon_id' => $cupom?->id,
                    'cupom_codigo' => $cupom?->codigo,
                    'total_cents' => $total,
                    'pagamento' => (string) ($dados['pagamento'] ?? 'pix'),
                    'status' => 'pendente',
                    'consent_given' => true,
                    'customer_id' => $cliente->id,
                ]);

                if ($cupom !== null) {
                    $cupom->increment('usos');
                }

                OrderItem::create([
                    'order_id' => $pedido->id,
                    'product_id' => $produto->id,
                    'nome' => $produto->nome,
                    'sku' => $produto->sku,
                    'quantidade' => $calculo['qtd'],
                    'preco_unit_cents' => $produto->preco(),
                    'mensalidade_cents' => $calculo['mensalidade_unit'],
                    'subtotal_cents' => $calculo['subtotal'],
                    'chip_operadora' => $calculo['operadora'],
                    'cobrar_mensalidade_hoje' => $calculo['cobrar_hoje'],
                ]);

                if ($produto->controle_estoque) {
                    StockMovement::registrar($produto, 'saida', $calculo['qtd'], 'Venda pelo Telegram (pedido #'.$pedido->numero.')', null, $pedido->id);
                }

                $pedido->registrarStatus('pendente', 'Pedido criado diretamente pelo Bot do Telegram.');
                $sessao->forceFill(['customer_id' => $cliente->id])->saveQuietly();

                return $pedido;
            });
        } catch (Throwable $e) {
            $sessao->encerrarFluxo();
            $this->api->enviarMensagem($chatId, '⚠️ Não foi possível finalizar o pedido: '.$this->esc($e->getMessage()), TecladoTelegram::menuPrincipal());

            return;
        }

        $sessao->encerrarFluxo();
        Activity::log('pedido_telegram', "Pedido {$pedido->numero} recebido via Telegram ({$pedido->nome}).", $pedido);

        try {
            $this->financeiro->criarCobrancaPedido($pedido, $cliente);
            $pedido->refresh();
        } catch (Throwable $e) {
            report($e);
        }

        Notifica::disparar(
            'pedido_novo',
            'Pedido Telegram '.$pedido->numero.' · '.$pedido->nome,
            'Venda direta pelo Telegram no valor de '.brl((int) $pedido->total_cents).'. Pagamento por '.$pedido->pagamentoLabel().'.',
            (string) $pedido->id,
            [
                'pedido_id' => $pedido->id,
                'numero' => $pedido->numero,
                'nome' => $pedido->nome,
                'total' => brl((int) $pedido->total_cents),
                'pagamento' => $pedido->pagamento,
                'canal' => 'Telegram Bot',
            ],
            'pedido_novo:'.$pedido->id
        );

        try {
            Mail::to($pedido->email)->queue(new PedidoRecebido($pedido));
            if (($equipe = Setting::get('loja_email_equipe', '')) !== '') {
                Mail::to($equipe)->queue(new PedidoNovoEquipe($pedido));
            }
        } catch (Throwable $e) {
            report($e);
        }

        $pixChave = trim((string) Setting::get('loja_pix_chave', ''));
        $msg = "🎉 <b>Pedido #{$this->esc($pedido->numero)} confirmado!</b>\n\n"
            .'💰 <b>Total:</b> '.brl((int) $pedido->total_cents)."\n"
            .'💳 <b>Pagamento:</b> '.$this->esc($pedido->pagamentoLabel())."\n";

        if ((int) $pedido->whmcs_invoice_id > 0) {
            $msg .= '🧾 <b>Fatura WHMCS:</b> #'.(int) $pedido->whmcs_invoice_id;
            if (filled($pedido->whmcs_gateway)) {
                $msg .= ' ('.$this->esc((string) $pedido->whmcs_gateway).')';
            }
            $msg .= "\n";
        }

        if (filled($pedido->whmcs_pix_copia_cola)) {
            $msg .= "\n💠 <b>PIX Copia e Cola (Gateway WHMCS):</b>\n<code>{$this->esc((string) $pedido->whmcs_pix_copia_cola)}</code>\n";
        } elseif ($pedido->pagamento === 'pix' && $pixChave !== '') {
            $msg .= "\n🔑 <b>Chave Pix para pagamento:</b>\n<code>{$this->esc($pixChave)}</code>\n";
        }

        if (filled($pedido->whmcs_linha_digitavel)) {
            $msg .= "\n🏦 <b>Linha digitável (Boleto):</b>\n<code>{$this->esc((string) $pedido->whmcs_linha_digitavel)}</code>\n";
        }

        $msg .= "\nVocê receberá cada atualização da sua entrega diretamente aqui no Telegram!";

        $botoes = [];
        if (filled($pedido->whmcs_checkout_url)) {
            $botoes[] = [['text' => '💳 Pagar Fatura WHMCS', 'url' => (string) $pedido->whmcs_checkout_url]];
        }
        $botoes[] = [
            ['text' => '📦 Acompanhar Pedido', 'callback_data' => 'entrega:pedido:'.$pedido->numero],
            ['text' => '🌐 Ver Pedido no Site', 'url' => $pedido->registroUrl()],
        ];
        $botoes[] = [['text' => '🏠 Menu Principal', 'callback_data' => 'menu:inicio']];

        $this->api->enviarMensagem($chatId, $msg, $botoes);
    }

    /** @param array<string, mixed> $dados */
    private function clienteDaCompra(TelegramSessao $sessao, array $dados, string $chatId): Customer
    {
        $documento = (string) $dados['documento'];
        $email = (string) $dados['email'];

        $cliente = $sessao->clienteVinculado()
            ?? Customer::where('documento', $documento)->first()
            ?? Customer::porEmail($email);

        if ($cliente !== null) {
            $atualizar = array_filter([
                'telefone' => $cliente->telefone ?: ($dados['telefone'] ?? null),
                'endereco' => $cliente->endereco ?: ($dados['endereco'] ?? null),
                'cidade' => $cliente->cidade ?: ($dados['cidade'] ?? null),
                'uf' => $cliente->uf ?: (isset($dados['uf']) ? strtoupper((string) $dados['uf']) : null),
                'cep' => $cliente->cep ?: ($dados['cep'] ?? null),
            ]);

            if ($cliente->telegram_chat_id === null && Customer::porTelegramChatId($chatId) === null) {
                $atualizar['telegram_chat_id'] = $chatId;
                $atualizar['telegram_username'] = $sessao->telegram_username;
                $atualizar['telegram_vinculado_em'] = now();
            }

            if ($atualizar !== []) {
                $cliente->updateQuietly($atualizar);
            }

            try {
                $this->financeiro->espelharCliente($cliente);
            } catch (Throwable $e) {
                report($e);
            }

            return $cliente;
        }

        $novo = Customer::create([
            'nome' => (string) $dados['nome'],
            'documento' => $documento,
            'tipo' => (string) ($dados['tipo_pessoa'] ?? Customer::tipoPorDocumento($documento)),
            'telefone' => (string) $dados['telefone'],
            'email' => $email,
            'endereco' => (string) ($dados['endereco'] ?? ''),
            'cidade' => (string) ($dados['cidade'] ?? ''),
            'uf' => strtoupper((string) ($dados['uf'] ?? '')),
            'cep' => (string) ($dados['cep'] ?? ''),
            'status' => 'prospecto',
            'telegram_chat_id' => Customer::porTelegramChatId($chatId) === null ? $chatId : null,
            'telegram_username' => $sessao->telegram_username,
            'telegram_vinculado_em' => now(),
        ]);

        try {
            $this->financeiro->espelharCliente($novo);
        } catch (Throwable $e) {
            report($e);
        }

        return $novo;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{qtd:int, operadora:?string, mensalidade_unit:int, cobrar_hoje:bool, subtotal:int, mensalidade_total:int, mensalidade_hoje:int, subtotal_hoje:int, frete:int, desconto:int, total:int}
     */
    private function calcularTotais(Product $produto, array $dados): array
    {
        $qtd = max(1, (int) ($dados['quantidade'] ?? 1));
        $operadora = $produto->permiteEscolhaChip()
            ? (string) ($dados['operadora'] ?? $produto->operadoraPadrao())
            : null;
        $mensalidadeUnit = $produto->mensalidadeParaOperadora($operadora);
        $cobrarHoje = (bool) ($produto->cobrar_primeira_mensalidade ?? false);
        $subtotal = $produto->preco() * $qtd;
        $mensalidadeTotal = $mensalidadeUnit * $qtd;
        $mensalidadeHoje = $cobrarHoje ? $mensalidadeTotal : 0;
        $subtotalHoje = $subtotal + $mensalidadeHoje;
        $frete = (int) ($dados['frete_cents'] ?? 0);

        $desconto = 0;
        if (! empty($dados['cupom_codigo'])) {
            $cupom = Coupon::where('codigo', $dados['cupom_codigo'])->first();
            if ($cupom !== null) {
                $resCupom = $cupom->calcularDesconto($subtotalHoje);
                $desconto = (int) $resCupom['desconto_cents'];
                if ($resCupom['frete_gratis']) {
                    $frete = 0;
                }
            }
        }

        return [
            'qtd' => $qtd,
            'operadora' => $operadora,
            'mensalidade_unit' => $mensalidadeUnit,
            'cobrar_hoje' => $cobrarHoje,
            'subtotal' => $subtotal,
            'mensalidade_total' => $mensalidadeTotal,
            'mensalidade_hoje' => $mensalidadeHoje,
            'subtotal_hoje' => $subtotalHoje,
            'frete' => $frete,
            'desconto' => $desconto,
            'total' => max(0, $subtotalHoje - $desconto) + $frete,
        ];
    }

    private function subtotalHoje(Product $produto, int $qtd, ?string $operadora): int
    {
        $mensal = $produto->mensalidadeParaOperadora($operadora) * $qtd;
        $hoje = ($produto->cobrar_primeira_mensalidade ?? false) ? $mensal : 0;

        return ($produto->preco() * $qtd) + $hoje;
    }

    /** @return array{logradouro:string, bairro:string, cidade:string, uf:string, resumo:string}|null */
    private function consultarViaCep(string $cep): ?array
    {
        if (strlen($cep) !== 8) {
            return null;
        }

        return Cache::remember('viacep_'.$cep, 86400, function () use ($cep): ?array {
            try {
                $resp = Http::connectTimeout(2)->timeout(4)->get("https://viacep.com.br/ws/{$cep}/json/");
                if (! $resp->ok()) {
                    return null;
                }
                $json = $resp->json();
                if (! is_array($json) || ! empty($json['erro'])) {
                    return null;
                }

                $logradouro = trim((string) ($json['logradouro'] ?? ''));
                $bairro = trim((string) ($json['bairro'] ?? ''));
                $cidade = trim((string) ($json['localidade'] ?? ''));
                $uf = trim((string) ($json['uf'] ?? ''));

                return [
                    'logradouro' => $logradouro,
                    'bairro' => $bairro,
                    'cidade' => $cidade,
                    'uf' => $uf,
                    'resumo' => trim(implode(', ', array_filter([$logradouro, $bairro]))." — {$cidade}/{$uf}", ' —'),
                ];
            } catch (Throwable) {
                return null;
            }
        });
    }

    private function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
