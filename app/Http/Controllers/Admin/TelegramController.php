<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Product;
use App\Models\TelegramComunidadePost;
use App\Models\TelegramSessao;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cockpit de gestão do Bot do Telegram e da Comunidade Ativa no painel administrativo.
 */
class TelegramController extends Controller
{
    public function index(Request $request, TelegramBotApi $api): View
    {
        $verificar = $request->boolean('verificar') && $api->configurado();
        $infoBot = $verificar ? $api->getMe() : null;
        $infoWebhook = $verificar ? $api->getWebhookInfo() : null;

        $produtos = Product::ativos()
            ->select(['id', 'nome', 'slug', 'preco_cents', 'preco_promocional_cents', 'mensalidade_cents', 'imagem', 'sob_consulta', 'category_id'])
            ->with('category:id,slug')
            ->get();

        $posts = Schema::hasTable('telegram_comunidade_posts')
            ? TelegramComunidadePost::with(['product:id,nome,slug', 'author:id,name'])->latest('id')->limit(20)->get()
            : collect();

        $clientesVinculados = Schema::hasColumn('customers', 'telegram_chat_id')
            ? Customer::whereNotNull('telegram_chat_id')->latest('telegram_vinculado_em')->limit(20)->get()
            : collect();

        return view('admin.telegram.index', [
            'botConfigurado' => $api->configurado(),
            'botUsername' => $api->botUsername(),
            'chatEquipe' => $api->chatEquipe(),
            'chatComunidade' => $api->chatComunidade(),
            'urlComunidade' => $api->urlComunidade(),
            'urlWebhook' => route('webhooks.telegram'),
            'segredoDefinido' => $api->webhookSegredo() !== '',
            'urlBot' => $api->urlBot(),
            'infoBot' => $infoBot,
            'infoWebhook' => $infoWebhook,
            'tiposPost' => TelegramComunidadePost::TIPOS,
            'produtos' => $produtos,
            'posts' => $posts,
            'clientesVinculados' => $clientesVinculados,
            'totalVinculados' => Schema::hasColumn('customers', 'telegram_chat_id')
                ? Customer::whereNotNull('telegram_chat_id')->count()
                : 0,
            'totalSessoes' => Schema::hasTable('telegram_sessoes')
                ? TelegramSessao::count()
                : 0,
            'totalPosts' => Schema::hasTable('telegram_comunidade_posts')
                ? TelegramComunidadePost::where('status', 'enviado')->count()
                : 0,
        ]);
    }

    public function ativarWebhook(TelegramBotApi $api): RedirectResponse
    {
        $resultado = $api->registrarWebhookEComandos(route('webhooks.telegram'));

        Activity::log(
            'telegram_webhook_ativado',
            'Registro de webhook e comandos do Telegram: '.($resultado['ok'] ? 'sucesso' : 'falha').'.'
        );

        return back()->with($resultado['ok'] ? 'success' : 'error', $resultado['mensagem']);
    }

    public function removerWebhook(TelegramBotApi $api): RedirectResponse
    {
        $resultado = $api->removerWebhook();

        Activity::log('telegram_webhook_removido', $resultado['mensagem']);

        return back()->with($resultado['ok'] ? 'success' : 'error', $resultado['mensagem']);
    }

    public function publicarComunidade(Request $request, TelegramBotApi $api): RedirectResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(TelegramComunidadePost::TIPOS))],
            'titulo' => ['required', 'string', 'max:160'],
            'mensagem' => ['required', 'string', 'max:2000'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'incluir_botao_compra' => ['nullable', 'boolean'],
        ]);

        if (! $api->configurado()) {
            return back()->withInput()->with('error', 'Configure e salve o Token do Bot do Telegram antes de publicar na comunidade.');
        }

        $chatComunidade = $api->chatComunidade();
        if ($chatComunidade === '') {
            return back()->withInput()->with('error', 'Informe o Chat ID do Grupo/Canal da Comunidade em Configurações → Chaves de integração → Telegram.');
        }

        $produto = ! empty($dados['product_id']) ? Product::with('category')->find((int) $dados['product_id']) : null;
        $incluirBotaoCompra = $request->boolean('incluir_botao_compra', true);

        $icone = match ($dados['tipo']) {
            'produto' => '📡',
            'promocao' => '🔥',
            'dica' => '🛡️',
            'comunicado' => '📢',
            default => '✨',
        };

        $linhas = [
            "{$icone} <b>".htmlspecialchars((string) $dados['titulo'], ENT_QUOTES | ENT_HTML5, 'UTF-8').'</b>',
            '',
            htmlspecialchars((string) $dados['mensagem'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        ];

        $teclado = [];
        $imagemOrigem = '';

        if ($produto !== null) {
            $linhas[] = '';
            $linhas[] = '📡 <b>'.htmlspecialchars($produto->nome, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</b>';
            if ($produto->sob_consulta) {
                $linhas[] = '💬 <b>Condição:</b> Sob consulta personalizada';
            } else {
                $linhas[] = '💰 <b>Valor:</b> '.brl($produto->preco())
                    .($produto->mensalidade_cents > 0 ? ' + '.brl($produto->mensalidade_cents).'/mês' : '');
            }

            $imagemOrigem = $produto->imagem ?: (string) Product::imagemPadraoPorSlug($produto->slug, $produto->category?->slug);

            if ($incluirBotaoCompra && ! $produto->sob_consulta) {
                $linhaBotoes = [];
                $urlCompraBot = $api->urlBot('prod_'.$produto->slug);
                if ($urlCompraBot !== null) {
                    $linhaBotoes[] = ['text' => '🛒 Comprar pelo Telegram', 'url' => $urlCompraBot];
                }
                $linhaBotoes[] = ['text' => '🌐 Ver Detalhes no Site', 'url' => route('site.loja.produto', $produto->slug)];
                $teclado[] = $linhaBotoes;
            }
        } elseif ($incluirBotaoCompra) {
            $urlBot = $api->urlBot();
            if ($urlBot !== null) {
                $teclado[] = [['text' => '🤖 Acessar Loja e Serviços no Bot', 'url' => $urlBot]];
            } else {
                $teclado[] = [['text' => '🛒 Acessar Loja Golden', 'url' => route('site.loja.index')]];
            }
        }

        $corpoHtml = implode("\n", $linhas);
        $resultado = $imagemOrigem !== ''
            ? $api->enviarFoto($chatComunidade, $imagemOrigem, $corpoHtml, $teclado)
            : $api->enviarMensagem($chatComunidade, $corpoHtml, $teclado);

        $sucesso = $resultado !== null;

        TelegramComunidadePost::create([
            'tipo' => (string) $dados['tipo'],
            'titulo' => (string) $dados['titulo'],
            'mensagem' => (string) $dados['mensagem'],
            'product_id' => $produto?->id,
            'incluir_botao_compra' => $incluirBotaoCompra,
            'imagem_url' => $imagemOrigem !== '' ? $imagemOrigem : null,
            'telegram_message_id' => isset($resultado['message_id']) ? (string) $resultado['message_id'] : null,
            'chat_destino' => $chatComunidade,
            'status' => $sucesso ? 'enviado' : 'falhou',
            'erro' => $sucesso ? null : 'Falha na chamada à API do Telegram.',
            'user_id' => $request->user()?->id,
            'enviado_em' => $sucesso ? now() : null,
        ]);

        Activity::log(
            'telegram_comunidade_publicado',
            'Postagem na comunidade Telegram: "'.$dados['titulo'].'" ('.($sucesso ? 'enviada' : 'falhou').').'
        );

        if ($sucesso) {
            return back()->with('success', 'Publicação enviada com sucesso para a comunidade no Telegram!');
        }

        return back()->withInput()->with('error', 'Não foi possível enviar a publicação para a comunidade. Confira o Chat ID e se o bot é administrador do canal/grupo.');
    }

    public function desvincularCliente(Customer $cliente): RedirectResponse
    {
        $cliente->forceFill([
            'telegram_chat_id' => null,
            'telegram_username' => null,
            'telegram_vinculado_em' => null,
        ])->saveQuietly();

        Activity::log('telegram_desvinculado_admin', "Vínculo Telegram removido do cliente {$cliente->nome}.", $cliente);

        return back()->with('success', "Telegram desvinculado de {$cliente->nome}.");
    }
}
