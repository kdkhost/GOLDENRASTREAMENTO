@extends('admin.layouts.app')
@section('title', 'Telegram & Comunidade')
@section('page_title', 'Telegram & Comunidade Ativa')
@section('page_description', 'Bot oficial no Telegram: 2ª via WHMCS com verificação, vendas direto pelo Telegram com foto, criação de conta, entregas e comunidade ativa.')

@section('page_actions')
    <a href="{{ route('admin.settings.index') }}#aba-chaves-telegram" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-key me-1"></i> Chaves &amp; BotFather
    </a>
    <a href="{{ route('admin.notificacoes.preferencias') }}" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-bell me-1"></i> Preferências de Alertas
    </a>
    @if($urlBot)
        <a href="{{ $urlBot }}" target="_blank" rel="noopener" class="btn btn-sm btn-golden">
            <i class="fab fa-telegram me-1"></i> Abrir Bot no Telegram
        </a>
    @endif
@endsection

@section('content')
<div class="row g-3">
    <div class="col-6 col-xl-3">
        <x-admin.stat label="Estado do Bot" :value="$botConfigurado ? 'Conectado' : 'Aguardando Token'" icon="fa-paper-plane"
            :tone="$botConfigurado ? 'green' : 'amber'" :pequeno="true"
            :hint="$botUsername ? '@'.$botUsername : 'Defina o username nas chaves'" />
    </div>
    <div class="col-6 col-xl-3">
        <x-admin.stat label="Contas Vinculadas" :value="$totalVinculados" icon="fa-user-check" tone="gold"
            :pequeno="true" hint="Clientes aptos a receber entregas e emitir faturas" />
    </div>
    <div class="col-6 col-xl-3">
        <x-admin.stat label="Conversas no Bot" :value="$totalSessoes" icon="fa-comments" tone="neutral"
            :pequeno="true" hint="Chats atendidos pelo Webhook oficial" />
    </div>
    <div class="col-6 col-xl-3">
        <x-admin.stat label="Posts na Comunidade" :value="$totalPosts" icon="fa-bullhorn" tone="green"
            :pequeno="true" hint="Comunicados e vitrines enviados ao grupo/canal" />
    </div>
</div>

<div class="row g-3 mt-1">
    {{-- Coluna esquerda: Webhook + Publicação na Comunidade --}}
    <div class="col-lg-7">
        <x-admin.card title="Publicar na Comunidade Ativa" icon="fa-bullhorn" class="mb-3"
            descricao="Envie comunicados, dicas ou ofertas de produtos com foto e botão de compra diretamente no grupo/canal da comunidade.">
            @if($chatComunidade === '')
                <div class="border rounded-3 p-3 mb-3 bg-body-tertiary small">
                    <i class="fas fa-circle-info text-gold me-1"></i>
                    Informe o <strong>Chat ID do Grupo/Canal da Comunidade</strong> em
                    <a href="{{ route('admin.settings.index') }}#aba-chaves-telegram" class="text-decoration-underline">Configurações → Telegram</a>
                    para habilitar os envios.
                </div>
            @endif

            <form method="POST" action="{{ route('admin.telegram.comunidade.publicar') }}" class="row g-3" data-sem-ajax>
                @csrf
                <x-admin.field name="tipo" type="select" label="Tipo de publicação" :options="$tiposPost" :value="old('tipo', 'produto')" col="col-md-5" />

                <div class="col-md-7">
                    <label for="telegram-product-id" class="form-label">Anexar Produto com Foto e Botão de Compra (opcional)</label>
                    <select id="telegram-product-id" name="product_id" class="form-select">
                        <option value="">— Somente comunicado em texto —</option>
                        @foreach($produtos as $p)
                            <option value="{{ $p->id }}" @selected((string) old('product_id') === (string) $p->id)>
                                {{ $p->nome }} — {{ $p->sob_consulta ? 'Sob consulta' : brl($p->preco()) }}
                            </option>
                        @endforeach
                    </select>
                    <span class="form-hint">Ao escolher um produto, o Telegram envia a foto, valor, mensalidade e botão direto de compra.</span>
                </div>

                <x-admin.field name="titulo" type="text" label="Título em destaque" :value="old('titulo')" col="col-12" :required="true"
                    placeholder="Ex: Novo Rastreador 4G com Bloqueio e Chip Multioperadora" />

                <x-admin.field name="mensagem" type="textarea" label="Mensagem para a comunidade" :value="old('mensagem')" col="col-12" :rows="4" :required="true"
                    placeholder="Apresente os benefícios, condições promocionais ou novidades para os membros da comunidade..." />

                <div class="col-12">
                    <x-admin.switch name="incluir_botao_compra" label="Incluir botão de compra direta / atendimento no bot abaixo da postagem" :checked="true" />
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-golden" @if(!$botConfigurado || $chatComunidade === '') disabled @endif>
                        <i class="fab fa-telegram me-1"></i> Publicar na Comunidade Agora
                    </button>
                </div>
            </form>
        </x-admin.card>

        <x-admin.card title="Histórico da Comunidade" icon="fa-clock-rotate-left">
            @if($posts->isEmpty())
                <p class="small text-secondary mb-0">Nenhuma publicação enviada à comunidade até o momento.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Publicação</th>
                                <th>Produto</th>
                                <th>Status</th>
                                <th class="text-end">Enviado em</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($posts as $post)
                                <tr>
                                    <td>
                                        <span class="fw-semibold d-block">{{ $post->titulo }}</span>
                                        <span class="text-secondary">{{ \App\Models\TelegramComunidadePost::rotuloTipo($post->tipo) }}</span>
                                    </td>
                                    <td>{{ $post->product?->nome ?? 'Comunicado' }}</td>
                                    <td>
                                        <x-admin.status :rotulo="$post->status === 'enviado' ? 'Enviado' : 'Falhou'"
                                            :tom="$post->status === 'enviado' ? 'green' : 'red'" />
                                    </td>
                                    <td class="text-end text-secondary">
                                        {{ ($post->enviado_em ?? $post->created_at)?->format('d/m/Y H:i') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>
    </div>

    {{-- Coluna direita: Webhook, Recursos e Clientes Vinculados --}}
    <div class="col-lg-5">
        <x-admin.card title="Webhook &amp; Comandos Interativos" icon="fa-plug" class="mb-3"
            descricao="Conecta o Telegram diretamente a este servidor para responder comandos, vendas, 2ª via WHMCS e rastreamento.">
            <dl class="defs mb-3 small">
                <dt>Endpoint do Webhook</dt>
                <dd><code>{{ $urlWebhook }}</code></dd>
                <dt>Segredo Webhook</dt>
                <dd>
                    <x-admin.status :rotulo="$segredoDefinido ? 'Configurado' : 'Será gerado ao ativar'"
                        :tom="$segredoDefinido ? 'green' : 'amber'" />
                </dd>
                <dt>Chat da Comunidade</dt>
                <dd>{{ $chatComunidade !== '' ? $chatComunidade : 'Não definido' }}</dd>
                <dt>Link de Convite</dt>
                <dd>
                    @if($urlComunidade !== '')
                        <a href="{{ $urlComunidade }}" target="_blank" rel="noopener" class="text-decoration-underline">{{ $urlComunidade }}</a>
                    @else
                        Não definido
                    @endif
                </dd>
            </dl>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <form method="POST" action="{{ route('admin.telegram.webhook') }}" data-sem-ajax>
                    @csrf
                    <button type="submit" class="btn btn-golden btn-sm" @if(!$botConfigurado) disabled @endif>
                        <i class="fas fa-bolt me-1"></i> Ativar Webhook &amp; Comandos
                    </button>
                </form>

                <a href="{{ route('admin.telegram.index', ['verificar' => 1]) }}" class="btn btn-outline-secondary btn-sm @if(!$botConfigurado) disabled @endif">
                    <i class="fas fa-satellite-dish me-1"></i> Consultar Status Live
                </a>

                @if($botConfigurado)
                    <form method="POST" action="{{ route('admin.telegram.webhook.remover') }}" data-sem-ajax data-confirmar="Desconectar o webhook do Bot no Telegram?">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary btn-sm">Desativar Webhook</button>
                    </form>
                @endif
            </div>

            @if($infoBot || $infoWebhook)
                <div class="border rounded-3 p-2 px-3 bg-body-tertiary small mb-3">
                    @if($infoBot)
                        <div><strong>Bot ativo:</strong> {{ $infoBot['first_name'] ?? '' }} (@{{ $infoBot['username'] ?? '' }})</div>
                    @endif
                    @if($infoWebhook)
                        <div><strong>URL no Telegram:</strong> <code>{{ $infoWebhook['url'] ?: '(nenhuma)' }}</code></div>
                        @if(!empty($infoWebhook['last_error_message']))
                            <div class="text-danger mt-1">Último aviso: {{ $infoWebhook['last_error_message'] }}</div>
                        @endif
                    @endif
                </div>
            @endif

            <div class="border-top pt-3 small text-secondary">
                <strong class="text-body d-block mb-1">Recursos ativos no Bot (`/start`):</strong>
                <ul class="ps-3 mb-0">
                    <li><code>/fatura</code> — Emissão de 2ª via WHMCS em PDF + Pix com a mesma verificação de segurança do sistema novo.</li>
                    <li><code>/loja</code> — Catálogo, foto, preço, chip M2M, cupom e compra direta com geração de pedido.</li>
                    <li><code>/entregas</code> — Rastreamento passo a passo e push automático ao mudar o status do pedido.</li>
                    <li><code>/conta</code> — Criação de conta unificada no Portal + espelho automático no WHMCS.</li>
                    <li><code>/comunidade</code> — Convite oficial, novidades e saudação automática a novos membros.</li>
                </ul>
            </div>
        </x-admin.card>

        <x-admin.card title="Clientes Vinculados no Telegram" icon="fa-users">
            @if($clientesVinculados->isEmpty())
                <p class="small text-secondary mb-0">Nenhum cliente vinculou o Telegram ainda.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>Chat ID</th>
                                <th class="text-end">Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($clientesVinculados as $cli)
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.clientes.show', $cli) }}" class="fw-semibold text-decoration-none">
                                            {{ $cli->nome }}
                                        </a>
                                        @if($cli->telegram_username)
                                            <span class="d-block text-secondary">@{{ $cli->telegram_username }}</span>
                                        @endif
                                    </td>
                                    <td><code>{{ $cli->telegram_chat_id }}</code></td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('admin.telegram.clientes.desvincular', $cli) }}" data-sem-ajax
                                            data-confirmar="Remover o vínculo Telegram de {{ $cli->nome }}?">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Desvincular</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>
    </div>
</div>
@endsection
