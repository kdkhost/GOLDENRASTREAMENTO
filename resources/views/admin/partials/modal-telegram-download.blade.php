{{-- Modal para Download do Telegram e Acesso Rápido ao Bot & Comunidade --}}
@php
    $telegramApiModal = app(\App\Services\Telegram\TelegramBotApi::class);
    $botUrlModal = $telegramApiModal->urlBot();
    $comunidadeUrlModal = $telegramApiModal->urlComunidade();
@endphp
<div class="modal fade" id="modalTelegramDownload" tabindex="-1" aria-labelledby="modalTelegramDownloadLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header border-bottom py-3">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge rounded-circle p-2 tone-gold fs-5">
                        <i class="fab fa-telegram" aria-hidden="true"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="modalTelegramDownloadLabel">Baixar Aplicativo Telegram</h5>
                        <small class="text-secondary">Alertas em tempo real, Bot WHMCS, Loja no Telegram, Entregas e Comunidade Ativa</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-4 align-items-stretch">
                    {{-- Computadores (Windows e Mac) --}}
                    <div class="col-md-6">
                        <div class="card h-100 border bg-body-tertiary">
                            <div class="card-body d-flex flex-column">
                                <div class="d-flex align-items-center gap-2 mb-3">
                                    <i class="fas fa-desktop text-gold fs-4"></i>
                                    <div>
                                        <h6 class="fw-bold mb-0">Computador / Desktop</h6>
                                        <small class="text-secondary">Instale o Telegram Desktop</small>
                                    </div>
                                </div>
                                <p class="small text-secondary mb-3">
                                    Acompanhe alertas de vendas, publique na comunidade, confira disparos do bot e responda clientes direto do computador.
                                </p>
                                <div class="d-grid gap-2 mt-auto">
                                    <a href="https://telegram.org/dl/desktop/win64" target="_blank" rel="noopener" class="btn btn-golden d-flex align-items-center justify-content-center gap-2">
                                        <i class="fab fa-windows fs-5"></i>
                                        <span>Baixar para <strong>Windows (64-bit)</strong></span>
                                    </a>
                                    <a href="https://telegram.org/dl/desktop/mac" target="_blank" rel="noopener" class="btn btn-outline-secondary d-flex align-items-center justify-content-center gap-2">
                                        <i class="fab fa-apple fs-5"></i>
                                        <span>Baixar para <strong>macOS (Apple)</strong></span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Celular & Dispositivos Móveis --}}
                    <div class="col-md-6">
                        <div class="card h-100 border bg-body-tertiary">
                            <div class="card-body d-flex flex-column">
                                <div class="d-flex align-items-center gap-2 mb-3">
                                    <i class="fas fa-mobile-screen text-gold fs-4"></i>
                                    <div>
                                        <h6 class="fw-bold mb-0">Smartphone &amp; Tablet</h6>
                                        <small class="text-secondary">Alertas sonoros gratuitos</small>
                                    </div>
                                </div>
                                <p class="small text-secondary mb-3">
                                    Notificações instantâneas no celular, sem limite de mensagens, além de gerenciamento direto da comunidade e do bot.
                                </p>
                                <div class="d-grid gap-2 mt-auto">
                                    <a href="https://telegram.org/dl/android" target="_blank" rel="noopener" class="btn btn-outline-secondary d-flex align-items-center justify-content-center gap-2">
                                        <i class="fab fa-google-play fs-5 text-tone-green"></i>
                                        <span>Instalar no <strong>Android (Google Play)</strong></span>
                                    </a>
                                    <a href="https://telegram.org/dl/ios" target="_blank" rel="noopener" class="btn btn-outline-secondary d-flex align-items-center justify-content-center gap-2">
                                        <i class="fab fa-app-store-ios fs-5 text-gold"></i>
                                        <span>Instalar no <strong>iPhone / iOS (App Store)</strong></span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Web App & Acesso Direto --}}
                    <div class="col-12">
                        <div class="p-3 border rounded bg-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div>
                                <span class="fw-semibold d-block"><i class="fas fa-globe text-gold me-1"></i> Usar o Telegram Web no Navegador</span>
                                <small class="text-secondary">Acesse sua conta, bot e comunidade direto do navegador sem precisar instalar.</small>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                @if($botUrlModal)
                                    <a href="{{ $botUrlModal }}" target="_blank" rel="noopener" class="btn btn-sm btn-golden">
                                        <i class="fab fa-telegram me-1"></i> Abrir Bot
                                    </a>
                                @endif
                                @if($comunidadeUrlModal)
                                    <a href="{{ $comunidadeUrlModal }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                                        <i class="fas fa-users me-1"></i> Abrir Comunidade
                                    </a>
                                @endif
                                <a href="https://web.telegram.org/" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                                    <i class="fas fa-arrow-up-right-from-square me-1"></i> Abrir Telegram Web
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-body-tertiary py-2 px-4 justify-content-between">
                <small class="text-secondary">
                    <i class="fas fa-shield-alt text-gold me-1"></i> Integração oficial Golden Rastreamento via Telegram Bot API.
                </small>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.telegram.index') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="fab fa-telegram me-1"></i> Central Telegram
                    </a>
                    <a href="{{ route('admin.notificacoes.preferencias') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-sliders me-1"></i> Preferências
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>
</div>
