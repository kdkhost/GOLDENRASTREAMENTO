<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AssistenteController;
use App\Http\Controllers\Admin\AttributionController;
use App\Http\Controllers\Admin\CampaignController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ConhecimentoController;
use App\Http\Controllers\Admin\ContractController;
use App\Http\Controllers\Admin\ConversaController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CronController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\ErrorPageController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\FunnelController as AdminFunnelController;
use App\Http\Controllers\Admin\GoogleAdsAuthController;
use App\Http\Controllers\Admin\GoogleAdsCampanhaController;
use App\Http\Controllers\Admin\GoogleAdsController;
use App\Http\Controllers\Admin\GoogleAdsCopilotoController;
use App\Http\Controllers\Admin\GoogleAdsRelatorioController;
use App\Http\Controllers\Admin\GuiaController;
use App\Http\Controllers\Admin\InvoiceTemplateController;
use App\Http\Controllers\Admin\LeadController as AdminLeadController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\MilitarySecurityController;
use App\Http\Controllers\Admin\NotificacaoController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\SegurancaController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SiteContentController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\TelegramController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\UploadController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VideoController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\DoisFatoresController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Portal\PortalAuthController;
use App\Http\Controllers\Portal\PortalChamadoController;
use App\Http\Controllers\Portal\PortalContaController;
use App\Http\Controllers\Portal\PortalContratoController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Portal\PortalDepoimentoController;
use App\Http\Controllers\Portal\PortalFinanceiroController;
use App\Http\Controllers\Portal\PortalPedidoController;
use App\Http\Controllers\Portal\PortalSupervisaoController;
use App\Http\Controllers\Site\AssistenteController as SiteAssistenteController;
use App\Http\Controllers\Site\FunnelController;
use App\Http\Controllers\Site\LeadController as SiteLeadController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\RastreamentoController;
use App\Http\Controllers\Site\RastreioController as SiteRastreioController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Site\StoreController;
use App\Http\Controllers\Site\TelegramWebhookController;
use App\Http\Controllers\Site\WhmcsWebhookController;
use App\Http\Middleware\CheckCustomMaintenance;
use App\Http\Middleware\IdentificadorVisita;
use App\Http\Middleware\RegistrarRastreio;
use App\Http\Middleware\ResponderEscritaAjax;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Site público Golden Rastreamento (multipágina)
|--------------------------------------------------------------------------
*/
Route::get('/', [PageController::class, 'home'])->name('site.home');
Route::get('/solucoes', [PageController::class, 'solucoes'])->name('site.solucoes');
Route::get('/para-quem', [PageController::class, 'segmentos'])->name('site.segmentos');
Route::get('/para-quem/{slug}', [PageController::class, 'segmento'])->name('site.segmento');
Route::get('/planos', [PageController::class, 'planos'])->name('site.planos');
Route::get('/como-funciona', [PageController::class, 'comoFunciona'])->name('site.como-funciona');
Route::get('/faq', [PageController::class, 'faq'])->name('site.faq');
Route::get('/videos', [PageController::class, 'videos'])->name('site.videos');
Route::get('/contato', [PageController::class, 'contato'])->name('site.contato');
Route::get('/privacidade', [PageController::class, 'privacidade'])->name('site.privacidade');

// Rastreamento público de encomendas (Correios / Mercado Livre / Golden)
Route::get('/rastreamento', [RastreamentoController::class, 'index'])->name('site.rastreio.index');
Route::get('/rastreamento/{codigo}', [RastreamentoController::class, 'index'])->name('site.rastreio.show');
Route::get('/rastrear', fn () => redirect()->route('site.rastreio.index'));
Route::get('/rastrear/{codigo}', fn (string $codigo) => redirect()->route('site.rastreio.show', ['codigo' => $codigo]));
Route::get('/rastreio-encomenda', fn () => redirect()->route('site.rastreio.index'));

// Funil de vendas pago: não entra no menu, no rodapé nem na busca — só chega quem tem o link.
Route::get('/c/{slug}', [FunnelController::class, 'show'])->name('site.funil');

// Sitemap XML e robots.txt dinâmicos para indexação pelos buscadores.
Route::get('/sitemap.xml', [SitemapController::class, 'index'])
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
        IdentificadorVisita::class,
        RegistrarRastreio::class,
    ])
    ->name('site.sitemap');

Route::get('/robots.txt', [SitemapController::class, 'robots'])
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
        IdentificadorVisita::class,
        RegistrarRastreio::class,
    ])
    ->name('site.robots');

// Captura de leads (validação + rate limit + honeypot)
Route::post('/leads', [SiteLeadController::class, 'store'])
    ->middleware('throttle:8,1,lead')
    ->name('site.leads.store');

// Farol do site: cada clique, kit, ligação e formulário iniciado do visitante.
// Sem StartSession para nunca sobrescrever a sessão do carrinho em cliques simultâneos.
Route::post('/rastreio/evento', [SiteRastreioController::class, 'evento'])
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
    ])
    ->middleware('throttle:120,1,farol')
    ->name('site.rastreio.evento');

// Bolha de atendimento: quatro endereços JSON para o robô responder no site e no funil. O throttle
// aperta na fala porque cada uma pode virar uma chamada de IA que cobra por token — e cada endereço
// tem prefixo próprio, porque sem prefixo o contador é assinado só pelo IP e pelo navegador: a
// varredura de `falas`, que roda a cada 5 s com o balão aberto, consumiria o mesmo teto da fala e
// deixaria o visitante sem conseguir escrever no meio da própria conversa.
Route::prefix('assistente')->name('site.assistente.')->group(function () {
    Route::post('/abrir', [SiteAssistenteController::class, 'abrir'])
        ->middleware('throttle:30,1,assistente-abrir')->name('abrir');
    Route::post('/fala', [SiteAssistenteController::class, 'fala'])
        ->middleware('throttle:20,1,assistente-fala')->name('fala');
    Route::get('/falas', [SiteAssistenteController::class, 'falas'])
        ->middleware('throttle:120,1,assistente-falas')->name('falas');
    Route::post('/avaliar', [SiteAssistenteController::class, 'avaliar'])
        ->middleware('throttle:10,1,assistente-avaliar')->name('avaliar');
    Route::post('/arquivo', [SiteAssistenteController::class, 'arquivo'])
        ->middleware('throttle:12,1,assistente-arquivo')->name('arquivo');
    Route::post('/encerrar', [SiteAssistenteController::class, 'encerrar'])
        ->middleware('throttle:10,1,assistente-encerrar')->name('encerrar');
    Route::post('/nova', [SiteAssistenteController::class, 'nova'])
        ->middleware('throttle:10,1,assistente-nova')->name('nova');
});

/*
|--------------------------------------------------------------------------
| Loja virtual (produtos/ERP) — pode ser desativada pelo painel
|--------------------------------------------------------------------------
*/
Route::middleware('loja')->group(function () {
    Route::get('/loja', [StoreController::class, 'index'])->name('site.loja.index');

    // Sacola: adicionar, ajustar quantidade e remover mantêm o carrinho na sessão com lock de concorrência.
    Route::get('/loja/carrinho', [StoreController::class, 'carrinho'])
        ->block(lockSeconds: 10, waitSeconds: 10)->name('site.loja.carrinho');
    Route::post('/loja/carrinho', [StoreController::class, 'adicionar'])
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->middleware('throttle:40,1')->name('site.loja.carrinho.adicionar');
    Route::post('/loja/carrinho/quantidade', [StoreController::class, 'atualizar'])
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->middleware('throttle:40,1')->name('site.loja.carrinho.atualizar');
    Route::post('/loja/carrinho/remover', [StoreController::class, 'remover'])
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->middleware('throttle:40,1')->name('site.loja.carrinho.remover');
    Route::post('/loja/carrinho/operadora', [StoreController::class, 'alterarOperadora'])
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->middleware('throttle:40,1')->name('site.loja.carrinho.operadora');
    Route::post('/loja/carrinho/pacotes-alertas', [StoreController::class, 'alterarPacotesAlertas'])
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->middleware('throttle:40,1')->name('site.loja.carrinho.pacotes_alertas');
    Route::post('/loja/cupom', [StoreController::class, 'aplicarCupom'])
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->middleware('throttle:20,1')->name('site.loja.cupom.aplicar');
    Route::post('/loja/cupom/remover', [StoreController::class, 'removerCupom'])
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->middleware('throttle:20,1')->name('site.loja.cupom.remover');

    // Pedido: formulário, gravação e acompanhamento por número + token.
    Route::get('/loja/checkout', [StoreController::class, 'checkout'])
        ->block(lockSeconds: 10, waitSeconds: 10)->name('site.loja.checkout');
    Route::get('/loja/cep/{cep}', [StoreController::class, 'consultarCep'])
        ->withoutMiddleware([
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            PreventRequestForgery::class,
        ])
        ->where('cep', '[0-9\-]{8,10}')
        ->middleware('throttle:60,1')->name('site.loja.cep.consultar');
    Route::post('/loja/frete/calcular', [StoreController::class, 'calcularFrete'])
        ->middleware('throttle:30,1')->name('site.loja.frete.calcular');
    Route::post('/loja/pedido', [StoreController::class, 'registrar'])
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->middleware('throttle:8,1')->name('site.loja.pedido.registrar');
    Route::get('/loja/pedido/{numero}/{token}', [StoreController::class, 'pedido'])
        ->where(['numero' => 'GR\d{2}-\d{4,6}', 'token' => '[A-Za-z0-9]{20,40}'])
        ->name('site.loja.pedido');

    // Produto precisa ficar por último: {slug} aceita qualquer caminho de um segmento.
    Route::get('/loja/{slug}', [StoreController::class, 'show'])->name('site.loja.produto');
});

/*
|--------------------------------------------------------------------------
| Portal do cliente (guard próprio: nada aqui atravessa para o painel)
|--------------------------------------------------------------------------
*/
Route::prefix('portal')->name('portal.')->group(function () {
    Route::get('entrar', [PortalAuthController::class, 'entrar'])->name('login');
    Route::post('entrar', [PortalAuthController::class, 'autenticar'])
        ->middleware('throttle:10,1')->name('login.post');

    Route::get('cadastro', [PortalAuthController::class, 'cadastro'])->name('cadastro');
    Route::post('cadastro', [PortalAuthController::class, 'registrar'])
        ->middleware('throttle:8,1')->name('cadastro.post');

    // Recuperação sem broker: o link é assinado e expira, então não há tabela de tokens.
    Route::get('esqueci-senha', [PortalAuthController::class, 'esquecer'])->name('senha.esquecer');
    Route::post('esqueci-senha', [PortalAuthController::class, 'esquecerSenha'])
        ->middleware('throttle:6,1')->name('senha.esquecer.post');
    Route::get('redefinir-senha', [PortalAuthController::class, 'redefinir'])->name('senha.redefinir');
    Route::post('redefinir-senha', [PortalAuthController::class, 'salvarSenhaNova'])
        ->middleware('throttle:6,1')->name('senha.redefinir.post');

    // `cliente` primeiro, `supervisao` depois: o cadeado só pergunta depois de saber que há uma
    // sessão de portal autenticada e com a ficha ativa — invertida a ordem, a barreira julgaria
    // uma sessão que ainda nem existe.
    Route::middleware(['cliente', 'supervisao'])->group(function () {
        Route::get('/', [PortalController::class, 'inicio'])->name('inicio');
        Route::post('sair', [PortalAuthController::class, 'sair'])->name('sair');

        // A única saída da janela de supervisão, do lado de dentro dela. São as duas rotas que
        // `AcessoSupervisionado` deixa gravar; o resto do portal é vitrine.
        Route::post('sair-da-conta', [PortalSupervisaoController::class, 'sair'])->name('supervisao.sair');

        Route::get('pedidos', [PortalPedidoController::class, 'index'])->name('pedidos');
        Route::get('pedidos/{pedido}', [PortalPedidoController::class, 'show'])
            ->whereNumber('pedido')->name('pedidos.show');

        Route::get('chamados', [PortalChamadoController::class, 'index'])->name('chamados');
        Route::get('chamados/abrir', [PortalChamadoController::class, 'criar'])->name('chamados.criar');
        Route::post('chamados', [PortalChamadoController::class, 'registrar'])
            ->middleware('throttle:12,1')->name('chamados.registrar');
        Route::get('chamados/{chamado}', [PortalChamadoController::class, 'show'])
            ->whereNumber('chamado')->name('chamados.show');
        Route::post('chamados/{chamado}/resposta', [PortalChamadoController::class, 'responder'])
            ->whereNumber('chamado')->middleware('throttle:20,1')->name('chamados.responder');

        Route::get('contratos', [PortalContratoController::class, 'index'])->name('contratos');
        Route::get('contratos/{contrato}/arquivo', [PortalContratoController::class, 'arquivo'])
            ->whereNumber('contrato')->name('contratos.arquivo');

        // Serviços e faturas vêm do WHMCS na hora; o limite segura quem ficar recarregando
        // uma tela que gasta chamada de API do financeiro.
        Route::get('servicos', [PortalFinanceiroController::class, 'servicos'])
            ->middleware('throttle:30,1')->name('servicos');
        Route::get('servicos/{servico}', [PortalFinanceiroController::class, 'detalhe'])
            ->whereNumber('servico')->middleware('throttle:30,1')->name('servicos.show');
        Route::get('faturas', [PortalFinanceiroController::class, 'faturas'])
            ->middleware('throttle:30,1')->name('faturas');
        Route::get('faturas/{fatura}/pdf', [PortalFinanceiroController::class, 'pdf'])
            ->whereNumber('fatura')->middleware('throttle:30,1')->name('faturas.pdf');
        Route::get('faturas/{fatura}/imprimir', [PortalFinanceiroController::class, 'imprimir'])
            ->whereNumber('fatura')->middleware('throttle:30,1')->name('faturas.imprimir');
        Route::get('faturas/{fatura}/pagar', [PortalFinanceiroController::class, 'pagar'])
            ->whereNumber('fatura')->middleware('throttle:20,1')->name('faturas.pagar');

        Route::get('dados', [PortalContaController::class, 'dados'])->name('dados');
        Route::post('dados', [PortalContaController::class, 'salvarDados'])->name('dados.salvar');
        Route::post('senha', [PortalContaController::class, 'salvarSenha'])->name('senha.salvar');

        // O cliente conta a experiência dele; a equipe aprova antes de ir ao carrossel do site.
        Route::get('depoimento', [PortalDepoimentoController::class, 'mostrar'])->name('depoimento');
        Route::post('depoimento', [PortalDepoimentoController::class, 'store'])
            ->middleware('throttle:6,1')->name('depoimento.enviar');
    });
});

/*
|--------------------------------------------------------------------------
| Páginas dinâmicas do CMS (conteúdo criado no painel) — sempre por último
|--------------------------------------------------------------------------
*/
Route::get('/p/{slug}', [PageController::class, 'pagina'])->name('site.pagina');

/*
|--------------------------------------------------------------------------
| Autenticação do painel
|--------------------------------------------------------------------------
*/
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Recuperação de senha do painel corporativo
Route::get('/esqueci-senha', [PasswordResetController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('/esqueci-senha', [PasswordResetController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1')->name('password.email');
Route::post('/esqueci-senha/celular', [PasswordResetController::class, 'recoverByPhone'])->middleware('throttle:5,1')->name('password.phone');
Route::get('/redefinir-senha/{user}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
Route::post('/redefinir-senha/{user}', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');

/*
|--------------------------------------------------------------------------
| A segunda chave: o código que nasce no celular de quem está entrando
|--------------------------------------------------------------------------
|
| Três telas, três papéis. `/login/dois-fatores` é a meia-porta: a senha abriu, o código ainda não,
| e a pessoa sai da autenticação de propósito até digitar os seis dígitos. `/dois-fatores/configurar`
| acende a chave em uma conta que ainda não tem; `/dois-fatores/codigos` mostra os oito códigos de
| recuperação **uma única vez**, direto da sessão, porque um segredo que pode ser relido depois é um
| segredo que alguém vai encontrar.
|
| O `throttle` aqui não é enfeite: um código de seis dígitos tem um milhão de combinações, e sem
| contagem alguma ele seria o elo mais fraco da corrente que a senha acabou de reforçar.
*/
Route::get('/login/dois-fatores', [AuthController::class, 'showDesafio'])->name('login.dois-fatores');
Route::post('/login/dois-fatores', [AuthController::class, 'desafio'])->middleware('throttle:10,1')->name('login.dois-fatores.post');
Route::post('/login/dois-fatores/cancelar', [AuthController::class, 'abandonarDesafio'])->name('login.dois-fatores.cancelar');

// `auth:web`, e não `auth`: a segunda chave é da conta do painel. O `auth` solto seguiria o guarda
// padrão do pedido, e uma sessão de portal (que é outra tabela, sem segredo nenhum) bateria nessas
// telas pedindo para acender uma chave que ela não tem.
Route::prefix('dois-fatores')->name('dois-fatores.')->middleware('auth:web')->group(function () {
    Route::get('/configurar', [DoisFatoresController::class, 'configurar'])->name('configurar');
    Route::post('/confirmar', [DoisFatoresController::class, 'confirmar'])->middleware('throttle:10,1')->name('confirmar');
    Route::get('/codigos', [DoisFatoresController::class, 'codigos'])->name('codigos');
    Route::post('/codigos/guardei', [DoisFatoresController::class, 'guardarCodigos'])->name('codigos.guardar');
    Route::post('/codigos/renovar', [DoisFatoresController::class, 'renovarCodigos'])->name('codigos.renovar');
    Route::post('/desligar', [DoisFatoresController::class, 'desligar'])->middleware('throttle:10,1')->name('desligar');
});

/*
|--------------------------------------------------------------------------
| Conectar a conta Google Ads de quem está no painel
|--------------------------------------------------------------------------
|
| Fica fora do prefixo /admin porque o Google devolve no caminho exato que foi
| cadastrado na tela de OAuth (`${APP_URL}/auth/google-ads/callback`) — mudar o
| endereço é refazer o cadastro no Google. Quem faz o trabalho é o controller.
*/
Route::prefix('auth/google-ads')->name('google-ads.')->middleware(['auth'])->group(function () {
    Route::get('/redirect', [GoogleAdsAuthController::class, 'redirect'])->name('redirect');
    Route::get('/callback', [GoogleAdsAuthController::class, 'callback'])->name('callback');
});

/*
|--------------------------------------------------------------------------
| Painel Administrativo
|--------------------------------------------------------------------------
|
| O `dois_fatores` no grupo inteiro é o que transforma a política da tela de Configurações em
| porta: enquanto a casa exigir a segunda chave e a conta não tiver uma acesa, nada do painel abre —
| a pessoa vai direto para a tela de acendimento e volta com o mesmo login. Uma rota fora do prefixo
| (`/dois-fatores`) quebra o laço por construção.
*/
Route::prefix('admin')->name('admin.')->middleware(['auth', 'dois_fatores'])->group(function () {
    Route::get('/', fn () => redirect()->route('admin.dashboard'));
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // O guia de uso, aberto para qualquer papel: quem atende lead também precisa consultar
    // como o sistema funciona, e não há nada aqui que um vendedor não possa ler.
    Route::get('/guia', [GuiaController::class, 'index'])->name('guia.index');

    // Central de notificações: o sino do topo e a página dedicada. Cada pessoa só enxerga as
    // suas — a regra é do controller (e da linha por destinatário), não do middleware.
    Route::prefix('notificacoes')->name('notificacoes.')->group(function () {
        Route::get('/', [NotificacaoController::class, 'index'])->name('index');
        Route::get('/preferencias', [NotificacaoController::class, 'preferencias'])->name('preferencias');
        Route::post('/preferencias', [NotificacaoController::class, 'salvarPreferencias'])->name('preferencias.salvar');
        Route::post('/testar-celular', [NotificacaoController::class, 'testarCelular'])->name('testar.celular');
        Route::post('/testar-telegram', [NotificacaoController::class, 'testarTelegram'])->name('testar.telegram');
        Route::post('/testar-email', [NotificacaoController::class, 'testarEmail'])->name('testar.email');
        // Antes do {notificacao}: "sino" é um segmento só e cairia no parâmetro do id.
        Route::get('/sino', [NotificacaoController::class, 'sino'])->middleware('throttle:60,1')->name('sino');
        Route::post('/lidas', [NotificacaoController::class, 'lidas'])->name('lidas');
        Route::get('/{notificacao}', [NotificacaoController::class, 'show'])->whereNumber('notificacao')->name('show');
        Route::delete('/{notificacao}', [NotificacaoController::class, 'destroy'])->whereNumber('notificacao')->name('destroy');
    });

    // Envios dos campos de arrastar-e-soltar (imagem, vídeo, documento) do painel.
    Route::post('/uploads', [UploadController::class, 'store'])->middleware('throttle:40,1')->name('uploads.store');
    Route::delete('/uploads', [UploadController::class, 'destroy'])->middleware('throttle:40,1')->name('uploads.destroy');

    // Comercial: Leads (admin + vendedor)
    Route::prefix('leads')->name('leads.')->middleware('role:admin,vendedor')->group(function () {
        Route::get('/', [AdminLeadController::class, 'index'])->name('index');
        Route::get('/exportar', [AdminLeadController::class, 'export'])->name('export');
        Route::get('/{lead}', [AdminLeadController::class, 'show'])->name('show');
        Route::post('/{lead}/status', [AdminLeadController::class, 'atualizarStatus'])->name('status');
        Route::post('/{lead}/nota', [AdminLeadController::class, 'nota'])->name('nota');
        Route::post('/{lead}/converter', [AdminLeadController::class, 'converter'])->name('converter');
        Route::post('/{lead}', [AdminLeadController::class, 'atualizar'])->name('update');
        Route::delete('/{lead}', [AdminLeadController::class, 'destroy'])->name('destroy')->middleware('role:admin');
    });

    // De onde veio cada visita, clique e cadastro do site.
    Route::prefix('atribuicao')->name('atribuicao.')->middleware('role:admin,vendedor')->group(function () {
        Route::get('/', [AttributionController::class, 'index'])->name('index');
        Route::get('/exportar', [AttributionController::class, 'export'])->name('export');
        Route::get('/{visita}', [AttributionController::class, 'show'])->name('show');
    });

    Route::prefix('campanhas')->name('campanhas.')->middleware('role:admin,vendedor')->group(function () {
        Route::get('/', [CampaignController::class, 'index'])->name('index');
        Route::get('/nova', [CampaignController::class, 'create'])->name('create');
        Route::post('/', [CampaignController::class, 'store'])->name('store');
        Route::get('/{campaign}/editar', [CampaignController::class, 'edit'])->name('edit');
        Route::post('/{campaign}', [CampaignController::class, 'update'])->name('update');
        Route::post('/{campaign}/toggle', [CampaignController::class, 'toggle'])->name('toggle');
        Route::delete('/{campaign}', [CampaignController::class, 'destroy'])->name('destroy')->middleware('role:admin');
    });

    // Google Ads: a conta que cada um conecta, a métrica dela e o criativo do anúncio.
    // A leitura é sempre da cache preenchida pela fila; aqui só a escrita passa direto ao
    // Google, e mesmo assim depois de uma operação simulada (`validate_only`).
    Route::prefix('google-ads')->name('google-ads.')->middleware('role:admin,vendedor')->group(function () {
        Route::get('/', [GoogleAdsController::class, 'index'])->name('index');
        Route::get('/criativo', [GoogleAdsController::class, 'criativo'])->name('criativo');
        Route::post('/campanhas/{campanha}/status', [GoogleAdsCampanhaController::class, 'mudarStatus'])
            ->whereNumber('campanha')->name('campanhas.status');

        // A campanha que já existe no Google: a ficha viva (lida da API a cada abertura), a
        // edição, os grupos e os recursos. Ler e ativar/pausar é de quem atende; mudar a
        // estrutura — nome, orçamento, grupos, imagens — é do administrador.
        Route::prefix('campanhas/{campanha}')->whereNumber('campanha')->name('campanhas.')->group(function () {
            Route::get('/', [GoogleAdsCampanhaController::class, 'show'])->name('show');

            Route::middleware('role:admin')->group(function () {
                Route::delete('/', [GoogleAdsCampanhaController::class, 'remover'])->name('remover');
                Route::get('/editar', [GoogleAdsCampanhaController::class, 'editar'])->name('editar');
                Route::post('/editar', [GoogleAdsCampanhaController::class, 'atualizar'])->name('atualizar');
                Route::get('/grupos/novo', [GoogleAdsCampanhaController::class, 'novoGrupo'])->name('grupos.novo');
                Route::post('/grupos', [GoogleAdsCampanhaController::class, 'criarGrupo'])->name('grupos.criar');
                Route::get('/grupos/{grupo}/editar', [GoogleAdsCampanhaController::class, 'editarGrupo'])
                    ->whereNumber('grupo')->name('grupos.editar');
                Route::post('/grupos/{grupo}/editar', [GoogleAdsCampanhaController::class, 'atualizarGrupo'])
                    ->whereNumber('grupo')->name('grupos.atualizar');
                Route::post('/grupos/{grupo}/status', [GoogleAdsCampanhaController::class, 'statusDoGrupo'])
                    ->whereNumber('grupo')->name('grupos.status');
                Route::delete('/grupos/{grupo}', [GoogleAdsCampanhaController::class, 'removerGrupo'])
                    ->whereNumber('grupo')->name('grupos.remover');
                Route::get('/recursos', [GoogleAdsCampanhaController::class, 'recursos'])->name('recursos');
                Route::post('/recursos/imagem', [GoogleAdsCampanhaController::class, 'vincularImagem'])->name('recursos.imagem');
                Route::post('/recursos/imagem/substituir', [GoogleAdsCampanhaController::class, 'substituirImagem'])->name('recursos.imagem.substituir');
                Route::post('/recursos/existente', [GoogleAdsCampanhaController::class, 'vincularAssetExistente'])->name('recursos.existente');
                Route::post('/recursos/nome-empresa', [GoogleAdsCampanhaController::class, 'vincularNomeEmpresa'])->name('recursos.nome-empresa');
                Route::post('/recursos/sitelink', [GoogleAdsCampanhaController::class, 'vincularSitelink'])->name('recursos.sitelink');
                Route::post('/recursos/frase', [GoogleAdsCampanhaController::class, 'vincularFrase'])->name('recursos.frase');
                Route::delete('/recursos', [GoogleAdsCampanhaController::class, 'desvincularRecurso'])->name('recursos.remover');
                Route::post('/otimizar/negativas', [GoogleAdsCampanhaController::class, 'aplicarNegativasOtimizadas'])->name('otimizar.negativas');
            });
        });

        // Proxy de visualização de imagens de assets do Google Ads sem falhas ou bloqueios
        Route::get('/asset-imagem/{conta}/{asset}', [GoogleAdsCampanhaController::class, 'imagemAsset'])
            ->name('asset.imagem');

        // O copiloto: ficha da assistente, briefing em português e os planos que ela montou.
        // Quem pede o plano é quem atende; aprovar e publicar no Google é do administrador —
        // é a única porta por onde um plano vira campanha que pode gastar.
        Route::get('/copiloto', [GoogleAdsCopilotoController::class, 'index'])->name('copiloto.index');
        Route::post('/copiloto/ficha', [GoogleAdsCopilotoController::class, 'salvarFicha'])
            ->name('copiloto.ficha')->middleware('role:admin');
        Route::post('/copiloto', [GoogleAdsCopilotoController::class, 'gerar'])->name('copiloto.gerar');
        Route::get('/copiloto/{plano}', [GoogleAdsCopilotoController::class, 'show'])
            ->whereNumber('plano')->name('copiloto.show');
        // Editar o plano é o caminho de volta para o rascunho: quem digitou o briefing corrige o
        // que a IA escreveu, e a aprovação precisa ser dada de novo antes de tocar no Google.
        Route::get('/copiloto/{plano}/editar', [GoogleAdsCopilotoController::class, 'editar'])
            ->whereNumber('plano')->name('copiloto.editar');
        Route::post('/copiloto/{plano}/editar', [GoogleAdsCopilotoController::class, 'atualizar'])
            ->whereNumber('plano')->name('copiloto.atualizar');
        // O plano aplicado é a foto do que foi publicado: quem quiser mudar algo faz uma cópia e
        // edita a cópia, senão o registro do que existe no Google se perderia junto com o plano.
        Route::post('/copiloto/{plano}/duplicar', [GoogleAdsCopilotoController::class, 'duplicar'])
            ->whereNumber('plano')->name('copiloto.duplicar');
        Route::post('/copiloto/{plano}/aprovar', [GoogleAdsCopilotoController::class, 'aprovar'])
            ->whereNumber('plano')->name('copiloto.aprovar')->middleware('role:admin');
        Route::post('/copiloto/{plano}/aplicar', [GoogleAdsCopilotoController::class, 'aplicar'])
            ->whereNumber('plano')->name('copiloto.aplicar')->middleware('role:admin');
        Route::post('/copiloto/{plano}/descartar', [GoogleAdsCopilotoController::class, 'descartar'])
            ->whereNumber('plano')->name('copiloto.descartar');
        Route::delete('/copiloto/{plano}', [GoogleAdsCopilotoController::class, 'destroy'])
            ->whereNumber('plano')->name('copiloto.destroy')->middleware('role:admin');

        // O relatório: a métrica da cache com a leitura do copiloto por cima.
        Route::get('/relatorio', [GoogleAdsRelatorioController::class, 'index'])->name('relatorio.index');
        Route::get('/relatorio/exportar', [GoogleAdsRelatorioController::class, 'exportar'])
            ->name('relatorio.exportar');
    });

    // Páginas de funil: a campanha de divulgação que só quem tem o link vê. Montagem por
    // blocos, pixels por página e o contador dela — nada disso existe no site fixo.
    Route::prefix('funil')->name('funil.')->middleware('role:admin')->group(function () {
        Route::get('/', [AdminFunnelController::class, 'index'])->name('index');
        Route::get('/nova', [AdminFunnelController::class, 'create'])->name('create');
        Route::post('/', [AdminFunnelController::class, 'store'])->name('store');
        // 'nova' é um segmento só: vir depois dele, {pagina} engoliria a tela de criação.
        Route::get('/{pagina}', [AdminFunnelController::class, 'show'])->name('show');
        Route::get('/{pagina}/editar', [AdminFunnelController::class, 'edit'])->name('edit');
        Route::post('/{pagina}', [AdminFunnelController::class, 'update'])->name('update');
        Route::post('/{pagina}/toggle', [AdminFunnelController::class, 'toggle'])->name('toggle');
        Route::delete('/{pagina}', [AdminFunnelController::class, 'destroy'])->name('destroy');

        Route::get('/{pagina}/blocos/novo', [AdminFunnelController::class, 'blocoCreate'])->name('blocos.create');
        Route::post('/{pagina}/blocos', [AdminFunnelController::class, 'blocoStore'])->name('blocos.store');
        Route::get('/{pagina}/blocos/{bloco}/editar', [AdminFunnelController::class, 'blocoEdit'])->name('blocos.edit');
        Route::post('/{pagina}/blocos/{bloco}', [AdminFunnelController::class, 'blocoUpdate'])->name('blocos.update');
        Route::delete('/{pagina}/blocos/{bloco}', [AdminFunnelController::class, 'blocoDestroy'])->name('blocos.destroy');
    });

    // CRM: Clientes
    Route::prefix('clientes')->name('clientes.')->middleware('role:admin,vendedor')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::get('/novo', [CustomerController::class, 'create'])->name('create');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::get('/{cliente}', [CustomerController::class, 'show'])->name('show');
        // A janela de supervisão, aberta do lado do painel: só o administrador, e o que ele passa
        // a ver são as telas do portal do cliente — não uma cópia feita aqui, que seria uma
        // segunda verdade sobre o que a pessoa vê. POST porque troca de sessão, não consulta.
        Route::post('/{cliente}/portal', [PortalSupervisaoController::class, 'entrar'])
            ->whereNumber('cliente')->name('portal.entrar')->middleware('role:admin');
        // Refaz o ponteiro desta ficha para a conta do financeiro, pelo e-mail de acesso. POST
        // porque grava. Quem pode é o próprio grupo acima (admin e vendedor): o resultado é o
        // e-mail que já está na ficha que eles editam, e negar isso a quem atende deixaria a
        // correção dependente de um administrador disponível.
        Route::post('/{cliente}/revincular', [CustomerController::class, 'revincular'])
            ->whereNumber('cliente')->name('revincular');
        // Completa a ficha com o cadastro do financeiro: só os campos em branco, e só da conta já
        // vinculada. POST porque grava; o mesmo grupo acima (admin e vendedor) atende a ficha.
        Route::post('/{cliente}/puxar', [CustomerController::class, 'puxar'])
            ->whereNumber('cliente')->name('puxar');
        Route::get('/{cliente}/editar', [CustomerController::class, 'edit'])->name('edit');
        Route::post('/{cliente}', [CustomerController::class, 'update'])->name('update');
        Route::post('/{cliente}/interacao', [CustomerController::class, 'interaction'])->name('interacao');
        Route::delete('/{cliente}', [CustomerController::class, 'destroy'])->name('destroy')->middleware('role:admin');
    });

    // ERP: Catálogo / Produtos / Estoque / Fornecedores
    Route::prefix('catalogo')->name('catalogo.')->middleware('role:admin')->group(function () {
        Route::prefix('categorias')->name('categorias.')->group(function () {
            Route::get('/', [CategoryController::class, 'index'])->name('index');
            Route::get('/nova', [CategoryController::class, 'create'])->name('create');
            Route::post('/', [CategoryController::class, 'store'])->name('store');
            Route::get('/{category}/editar', [CategoryController::class, 'edit'])->name('edit');
            Route::post('/{category}', [CategoryController::class, 'update'])->name('update');
            Route::delete('/{category}', [CategoryController::class, 'destroy'])->name('destroy');
        });
        Route::prefix('produtos')->name('produtos.')->group(function () {
            Route::get('/', [ProductController::class, 'index'])->name('index');
            Route::get('/novo', [ProductController::class, 'create'])->name('create');
            Route::post('/', [ProductController::class, 'store'])->name('store');
            Route::get('/{produto}/editar', [ProductController::class, 'edit'])->name('edit');
            Route::post('/{produto}', [ProductController::class, 'update'])->name('update');
            Route::get('/{produto}/estoque', [ProductController::class, 'estoqueForm'])->name('estoque.show');
            Route::post('/{produto}/estoque', [ProductController::class, 'estoque'])->name('estoque');
            Route::delete('/{produto}', [ProductController::class, 'destroy'])->name('destroy');
        });
        Route::prefix('fornecedores')->name('fornecedores.')->group(function () {
            Route::get('/', [SupplierController::class, 'index'])->name('index');
            Route::get('/novo', [SupplierController::class, 'create'])->name('create');
            Route::post('/', [SupplierController::class, 'store'])->name('store');
            Route::get('/{fornecedor}/editar', [SupplierController::class, 'edit'])->name('edit');
            Route::post('/{fornecedor}', [SupplierController::class, 'update'])->name('update');
            Route::delete('/{fornecedor}', [SupplierController::class, 'destroy'])->name('destroy');
        });
        Route::prefix('cupons')->name('cupons.')->group(function () {
            Route::get('/', [CouponController::class, 'index'])->name('index');
            Route::get('/novo', [CouponController::class, 'create'])->name('create');
            Route::post('/', [CouponController::class, 'store'])->name('store');
            Route::get('/{cupom}/editar', [CouponController::class, 'edit'])->name('edit');
            Route::post('/{cupom}', [CouponController::class, 'update'])->name('update');
            Route::post('/{cupom}/alternar', [CouponController::class, 'toggle'])->name('toggle');
            Route::delete('/{cupom}', [CouponController::class, 'destroy'])->name('destroy');
        });
    });

    // Vendas / Pedidos
    Route::prefix('pedidos')->name('pedidos.')->middleware('role:admin,vendedor')->group(function () {
        Route::get('/', [OrderController::class, 'index'])->name('index');
        Route::get('/{pedido}', [OrderController::class, 'show'])->name('show');
        Route::post('/{pedido}/status', [OrderController::class, 'atualizarStatus'])->name('status');
        Route::post('/{pedido}/rastreio', [OrderController::class, 'salvarRastreio'])->name('rastreio');
        Route::post('/{pedido}/rastreio/movimentacao', [OrderController::class, 'adicionarMovimentacaoRastreio'])->name('rastreio.movimentacao');
        Route::delete('/{pedido}/rastreio/movimentacao/{indice}', [OrderController::class, 'removerMovimentacaoRastreio'])->name('rastreio.movimentacao.remover');
        Route::post('/{pedido}/rastreio/notificar', [OrderController::class, 'notificarRastreio'])->name('rastreio.notificar');
        Route::post('/{pedido}/rastreio/coleta', [OrderController::class, 'solicitarColeta'])->name('rastreio.coleta');
        Route::get('/{pedido}/rastreio/consultar', [OrderController::class, 'consultarRastreio'])->name('rastreio.consultar');
        Route::post('/{pedido}/documentos', [OrderController::class, 'documentos'])->name('documentos');
        Route::delete('/{pedido}', [OrderController::class, 'destroy'])->name('destroy')->middleware('role:admin');
    });

    // Atendimento: chamados abertos no portal e contratos publicados para o cliente ler.
    Route::prefix('chamados')->name('chamados.')->middleware('role:admin,vendedor')->group(function () {
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::get('/{chamado}', [TicketController::class, 'show'])->name('show');
        Route::post('/{chamado}/resposta', [TicketController::class, 'responder'])->name('responder');
        Route::post('/{chamado}/status', [TicketController::class, 'atualizarStatus'])->name('status');
        Route::delete('/{chamado}', [TicketController::class, 'destroy'])->name('destroy')->middleware('role:admin');
    });

    Route::prefix('contratos')->name('contratos.')->middleware('role:admin')->group(function () {
        Route::get('/', [ContractController::class, 'index'])->name('index');
        Route::get('/novo', [ContractController::class, 'create'])->name('create');
        Route::post('/', [ContractController::class, 'store'])->name('store');
        Route::get('/{contrato}/editar', [ContractController::class, 'edit'])->name('edit');
        Route::post('/{contrato}', [ContractController::class, 'update'])->name('update');
        Route::delete('/{contrato}', [ContractController::class, 'destroy'])->name('destroy');
    });

    // Assistente de IA: a ficha e a base são do administrador; a fila de conversas é da equipe
    // inteira, pelo mesmo critério dos chamados.
    Route::prefix('assistente')->name('assistente.')->group(function () {
        Route::get('/', [AssistenteController::class, 'editar'])->name('persona')->middleware('role:admin');
        Route::post('/', [AssistenteController::class, 'atualizar'])->name('persona.update')->middleware('role:admin');
        Route::post('/treinar', [AssistenteController::class, 'treinar'])->name('treinar')->middleware('role:admin');

        Route::prefix('conhecimento')->name('conhecimento.')->middleware('role:admin')->group(function () {
            Route::get('/', [ConhecimentoController::class, 'index'])->name('index');
            Route::get('/novo', [ConhecimentoController::class, 'create'])->name('create');
            Route::post('/ensinar', [ConhecimentoController::class, 'semear'])->name('semear');
            Route::post('/', [ConhecimentoController::class, 'store'])->name('store');
            Route::get('/{item}/editar', [ConhecimentoController::class, 'edit'])->name('edit');
            Route::post('/{item}', [ConhecimentoController::class, 'update'])->name('update');
            Route::delete('/{item}', [ConhecimentoController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('conversas')->name('conversas.')->middleware('role:admin,vendedor')->group(function () {
            Route::get('/', [ConversaController::class, 'index'])->name('index');
            Route::get('/{conversa}', [ConversaController::class, 'show'])->name('show');
            Route::post('/{conversa}/resposta', [ConversaController::class, 'responder'])->name('responder');
            Route::post('/{conversa}/status', [ConversaController::class, 'status'])->name('status');
        });
    });

    // Bot oficial no Telegram: 2ª via WHMCS, vendas com foto, contas, entregas e comunidade
    Route::prefix('telegram')->name('telegram.')->middleware('role:admin')->group(function () {
        Route::get('/', [TelegramController::class, 'index'])->name('index');
        Route::post('/webhook', [TelegramController::class, 'ativarWebhook'])->name('webhook');
        Route::post('/webhook/remover', [TelegramController::class, 'removerWebhook'])->name('webhook.remover');
        Route::post('/comunidade/publicar', [TelegramController::class, 'publicarComunidade'])->name('comunidade.publicar');
        Route::post('/clientes/{cliente}/desvincular', [TelegramController::class, 'desvincularCliente'])->whereNumber('cliente')->name('clientes.desvincular');
    });

    // CMS: Páginas / Imagens e textos do site / Depoimentos / FAQs
    Route::prefix('conteudo')->name('conteudo.')->middleware('role:admin')->group(function () {
        Route::prefix('paginas')->name('paginas.')->group(function () {
            Route::get('/', [AdminPageController::class, 'index'])->name('index');
            Route::get('/novo', [AdminPageController::class, 'create'])->name('create');
            Route::post('/', [AdminPageController::class, 'store'])->name('store');
            Route::get('/{pagina}/editar', [AdminPageController::class, 'edit'])->name('edit');
            Route::post('/{pagina}', [AdminPageController::class, 'update'])->name('update');
            Route::delete('/{pagina}', [AdminPageController::class, 'destroy'])->name('destroy');
        });

        // Cada fotografia exposta no site, organizada pela página onde aparece.
        Route::prefix('imagens')->name('imagens.')->group(function () {
            Route::get('/', [SiteContentController::class, 'imagens'])->name('index');
            Route::post('/', [SiteContentController::class, 'salvarImagens'])->name('update');
        });

        // Abertura (rótulo, eyebrow, título, subtítulo) das páginas fixas do site.
        Route::prefix('textos')->name('textos.')->group(function () {
            Route::get('/', [SiteContentController::class, 'textos'])->name('index');
            Route::post('/', [SiteContentController::class, 'salvarTextos'])->name('update');
        });

        Route::prefix('depoimentos')->name('depoimentos.')->group(function () {
            Route::get('/', [TestimonialController::class, 'index'])->name('index');
            Route::get('/novo', [TestimonialController::class, 'create'])->name('create');
            Route::post('/', [TestimonialController::class, 'store'])->name('store');
            // Antes das rotas por id: "importar-google" é um segmento só e cairia no {depoimento}.
            Route::post('/importar-google', [TestimonialController::class, 'importar'])->name('importar');
            Route::get('/{depoimento}/editar', [TestimonialController::class, 'edit'])->name('edit');
            Route::post('/{depoimento}', [TestimonialController::class, 'update'])->name('update');
            Route::delete('/{depoimento}', [TestimonialController::class, 'destroy'])->name('destroy');
        });
        Route::prefix('faqs')->name('faqs.')->group(function () {
            Route::get('/', [FaqController::class, 'index'])->name('index');
            Route::get('/novo', [FaqController::class, 'create'])->name('create');
            Route::post('/', [FaqController::class, 'store'])->name('store');
            Route::get('/{faq}/editar', [FaqController::class, 'edit'])->name('edit');
            Route::post('/{faq}', [FaqController::class, 'update'])->name('update');
            Route::delete('/{faq}', [FaqController::class, 'destroy'])->name('destroy');
        });
        Route::prefix('videos')->name('videos.')->group(function () {
            Route::get('/', [VideoController::class, 'index'])->name('index');
            Route::get('/novo', [VideoController::class, 'create'])->name('create');
            Route::post('/', [VideoController::class, 'store'])->name('store');
            Route::get('/{video}/editar', [VideoController::class, 'edit'])->name('edit');
            Route::post('/{video}', [VideoController::class, 'update'])->name('update');
            Route::delete('/{video}', [VideoController::class, 'destroy'])->name('destroy');
        });
    });

    // Agenda do painel (somente admin). A hospedagem tem UMA linha de crontab; o resto da
    // agenda mora aqui, com histórico e botão de rodar agora.
    Route::prefix('crons')->name('crons.')->middleware('role:admin')->group(function () {
        Route::get('/', [CronController::class, 'index'])->name('index');
        Route::get('/nova', [CronController::class, 'create'])->name('create');
        Route::post('/', [CronController::class, 'store'])->name('store');
        Route::get('/{tarefa}', [CronController::class, 'show'])->whereNumber('tarefa')->name('show');
        Route::get('/{tarefa}/editar', [CronController::class, 'edit'])->whereNumber('tarefa')->name('edit');
        Route::post('/{tarefa}', [CronController::class, 'update'])->whereNumber('tarefa')->name('update');
        Route::post('/{tarefa}/alternar', [CronController::class, 'toggle'])->whereNumber('tarefa')->name('toggle');
        Route::post('/{tarefa}/executar', [CronController::class, 'executar'])->whereNumber('tarefa')->name('executar');
        Route::delete('/{tarefa}', [CronController::class, 'destroy'])->whereNumber('tarefa')->name('destroy');
    });

    // Auditoria, usuários e configurações (somente admin)
    Route::get('/auditoria', [ActivityController::class, 'index'])->name('activities.index')->middleware('role:admin');

    /*
    | Segurança do acesso. Aberta a todo perfil do painel, porque as janelas abertas e a segunda
    | chave são da pessoa que está logada. O que é da *casa* — ver a lista da equipe, o histórico de
    | tentativas dos outros, destravar uma conta e apagar a chave de um colega — leva `role:admin` na
    | rota e é conferido de novo no controller: esconder o botão na view não é autorização.
    */
    Route::prefix('seguranca')->name('seguranca.')->group(function () {
        Route::get('/', [SegurancaController::class, 'index'])->name('index');
        Route::post('/janela/{janela}/encerrar', [SegurancaController::class, 'encerrarJanela'])
            ->whereNumber('janela')->name('janela.encerrar');
        Route::post('/janelas/as-outras', [SegurancaController::class, 'encerrarAsOutras'])->name('janelas.outras');
        Route::post('/destravar', [SegurancaController::class, 'destravar'])->middleware('role:admin')->name('destravar');
        Route::post('/dois-fatores/{usuario}/desligar', [SegurancaController::class, 'desligarDoisFatores'])
            ->whereNumber('usuario')->middleware('role:admin')->name('dois-fatores.desligar');
    });

    Route::prefix('usuarios')->name('usuarios.')->middleware('role:admin')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/novo', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}/editar', [UserController::class, 'edit'])->name('edit');
        Route::post('/{user}', [UserController::class, 'update'])->name('update');
        Route::post('/{user}/promover-superadmin', [UserController::class, 'promoverSuperadmin'])->name('promover-superadmin');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('permissoes')->name('permissoes.')->middleware('role:admin')->group(function () {
        Route::get('/', [PermissionController::class, 'index'])->name('index');
        Route::put('/', [PermissionController::class, 'update'])->name('update');
        Route::post('/restaurar', [PermissionController::class, 'restaurar'])->name('restaurar');
    });

    Route::prefix('configuracoes')->name('settings.')->middleware('role:admin')->group(function () {
        Route::get('/', [SettingController::class, 'index'])->name('index');
        Route::post('/', [SettingController::class, 'update'])->name('update');
        Route::post('/loja', [SettingController::class, 'loja'])->name('loja');
        Route::post('/loja-regras', [SettingController::class, 'regras'])->name('loja-regras');
        Route::post('/melhor-envio/testar', [SettingController::class, 'testarMelhorEnvio'])->name('melhor-envio.testar');
        Route::post('/limpar-cache', [SettingController::class, 'limparCache'])->name('limpar-cache');
        Route::post('/whatsapp', [SettingController::class, 'whatsapp'])->name('whatsapp');
        Route::post('/chaves', [SettingController::class, 'chaves'])->name('chaves');
        Route::post('/whmcs-sondar', [SettingController::class, 'sondarWhmcs'])->name('whmcs.sondar');
        Route::post('/whmcs-sincronizar', [SettingController::class, 'sincronizarClientesWhmcs'])->name('whmcs.sincronizar');
        Route::post('/email-sondar', [SettingController::class, 'sondarEmail'])->name('email.sondar');
        Route::post('/telegram-sondar', [SettingController::class, 'sondarTelegram'])->name('telegram.sondar');
    });

    /*
    |--------------------------------------------------------------------------
    | Páginas de Erro Personalizadas
    |--------------------------------------------------------------------------
    | Permite ao administrador personalizar títulos, mensagens, botões e ações
    | de cada código HTTP de erro (400, 401, 403, 404, 419, 429, 500, 503).
    */
    Route::prefix('erros')->name('erros.')->middleware('role:admin')->group(function () {
        Route::get('/', [ErrorPageController::class, 'index'])->name('index');
        Route::get('/{code}', [ErrorPageController::class, 'edit'])->whereNumber('code')->name('edit');
        Route::put('/{code}', [ErrorPageController::class, 'update'])->whereNumber('code')->name('update');
        Route::get('/{code}/preview', [ErrorPageController::class, 'preview'])->whereNumber('code')->name('preview');
        Route::post('/{code}/restaurar', [ErrorPageController::class, 'restaurar'])->whereNumber('code')->name('restaurar');
    });

    /*
    |--------------------------------------------------------------------------
    | Modo de Manutenção Completo
    |--------------------------------------------------------------------------
    | Ativação rápida pelo painel, contagem regressiva, canais de plantão,
    | chave secreta de bypass para técnicos e liberação por IP.
    */
    Route::prefix('manutencao')->name('manutencao.')->middleware('role:admin')->group(function () {
        Route::get('/', [MaintenanceController::class, 'index'])->name('index');
        Route::put('/', [MaintenanceController::class, 'update'])->name('update');
        Route::post('/toggle', [MaintenanceController::class, 'toggle'])->name('toggle');
        Route::post('/gerar-token', [MaintenanceController::class, 'novoToken'])->name('gerar-token');
    });

    /*
    |--------------------------------------------------------------------------
    | Escudo de Defesa e Segurança Militar (WAF)
    |--------------------------------------------------------------------------
    | War Room de segurança cibernética, bloqueio em tempo real de SQLi, XSS,
    | RCE, Scanners hostis, probes de .env e lista branca/negra de IPs.
    */
    Route::prefix('seguranca-militar')->name('seguranca-militar.')->middleware('role:admin')->group(function () {
        Route::get('/', [MilitarySecurityController::class, 'index'])->name('index');
        Route::put('/configuracoes', [MilitarySecurityController::class, 'configuracoes'])->name('configuracoes');
        Route::post('/ips', [MilitarySecurityController::class, 'adicionarRegraIp'])->name('ips.adicionar');
        Route::delete('/ips/{id}', [MilitarySecurityController::class, 'removerRegraIp'])->whereNumber('id')->name('ips.remover');
        Route::post('/whitelist-meu-ip', [MilitarySecurityController::class, 'whitelistMeuIp'])->name('whitelist.meu-ip');
        Route::delete('/logs/limpar', [MilitarySecurityController::class, 'limparLogs'])->name('logs.limpar');
    });

    /*
    |--------------------------------------------------------------------------
    | Templates de E-mail, Layout Separado & Fila Anti-Spam
    |--------------------------------------------------------------------------
    */
    Route::prefix('templates-email')->name('templates-email.')->middleware('role:admin')->group(function () {
        Route::get('/', [EmailTemplateController::class, 'index'])->name('index');
        Route::get('/novo', [EmailTemplateController::class, 'create'])->name('create');
        Route::post('/', [EmailTemplateController::class, 'store'])->name('store');
        Route::match(['post', 'put'], '/preview-livre', [EmailTemplateController::class, 'previewLivre'])->name('preview-livre');

        Route::get('/layout', [EmailTemplateController::class, 'layout'])->name('layout');
        Route::put('/layout', [EmailTemplateController::class, 'salvarLayout'])->name('layout.update');
        Route::match(['post', 'put'], '/layout/preview', [EmailTemplateController::class, 'previewLayout'])->name('layout.preview');
        Route::post('/layout/restaurar', [EmailTemplateController::class, 'restaurarLayout'])->name('layout.restaurar');

        Route::get('/fila', [EmailTemplateController::class, 'fila'])->name('fila');
        Route::put('/fila/configuracoes', [EmailTemplateController::class, 'salvarConfiguracoesFila'])->name('fila.config');
        Route::post('/fila/processar', [EmailTemplateController::class, 'processarFila'])->name('fila.processar');
        Route::post('/fila/{emailFila}/enviar', [EmailTemplateController::class, 'enviarItemFila'])->whereNumber('emailFila')->name('fila.enviar');
        Route::post('/fila/{emailFila}/cancelar', [EmailTemplateController::class, 'cancelarItemFila'])->whereNumber('emailFila')->name('fila.cancelar');

        Route::get('/{chave}', [EmailTemplateController::class, 'edit'])->where('chave', '[a-z0-9_-]+')->name('edit');
        Route::put('/{chave}', [EmailTemplateController::class, 'update'])->where('chave', '[a-z0-9_-]+')->name('update');
        Route::match(['post', 'put'], '/{chave}/preview', [EmailTemplateController::class, 'preview'])->where('chave', '[a-z0-9_-]+')->name('preview');
        Route::post('/{chave}/testar', [EmailTemplateController::class, 'enviarTeste'])->where('chave', '[a-z0-9_-]+')->name('testar');
        Route::post('/{chave}/restaurar', [EmailTemplateController::class, 'restaurar'])->where('chave', '[a-z0-9_-]+')->name('restaurar');
    });

    /*
    |--------------------------------------------------------------------------
    | Personalização Cirúrgica de Faturas PDF (A4) & Gateway WHMCS
    |--------------------------------------------------------------------------
    */
    Route::prefix('faturas-modelo')->name('faturas-modelo.')->middleware('role:admin')->group(function () {
        Route::get('/', [InvoiceTemplateController::class, 'index'])->name('index');
        Route::put('/', [InvoiceTemplateController::class, 'update'])->name('update');
        Route::post('/preview', [InvoiceTemplateController::class, 'preview'])->name('preview');
        Route::get('/imprimir', [InvoiceTemplateController::class, 'imprimir'])->name('imprimir');
        Route::get('/pdf', [InvoiceTemplateController::class, 'pdf'])->name('pdf');
        Route::get('/whmcs-plugin.zip', [InvoiceTemplateController::class, 'baixarPluginWhmcs'])->name('whmcs-plugin');
        Route::post('/enviar-teste', [InvoiceTemplateController::class, 'enviarTeste'])->name('enviar-teste');
        Route::post('/restaurar', [InvoiceTemplateController::class, 'restaurar'])->name('restaurar');
    });
});

/*
|--------------------------------------------------------------------------
| Webhook do Plugin Golden no WHMCS
|--------------------------------------------------------------------------
*/
Route::post('/api/webhooks/whmcs', [WhmcsWebhookController::class, 'receber'])
    ->withoutMiddleware([
        CheckCustomMaintenance::class,
        IdentificadorVisita::class,
        RegistrarRastreio::class,
        ResponderEscritaAjax::class,
    ])
    ->middleware('throttle:60,1')
    ->name('webhooks.whmcs');

/*
|--------------------------------------------------------------------------
| Webhook oficial do Bot do Telegram
|--------------------------------------------------------------------------
*/
Route::post('/api/webhooks/telegram', [TelegramWebhookController::class, 'receber'])
    ->withoutMiddleware([
        CheckCustomMaintenance::class,
        IdentificadorVisita::class,
        RegistrarRastreio::class,
        ResponderEscritaAjax::class,
    ])
    ->middleware('throttle:120,1')
    ->name('webhooks.telegram');
