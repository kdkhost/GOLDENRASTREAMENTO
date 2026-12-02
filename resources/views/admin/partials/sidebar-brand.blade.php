{{-- Cabeçalho de marca da sidebar (compartilhado entre o painel administrativo e o portal).
     Sem envio personalizado em Admin -> Conteúdo -> Imagens, preserva emblema + GOLDEN + etiqueta.
     Quando `marca_logo` é substituída no CMS, ela ocupa todo o espaço do bloco destacado; ao
     recolher a sidebar no desktop (sidebar-collapse), a visualização alterna para a favicon. --}}
@php
    $logoPersonalizada = site_img_enviada('marca_logo');
    $nomeMarca = config('golden.marca.nome', 'Golden Rastreamento');
@endphp
<div class="sidebar-brand {{ $logoPersonalizada ? 'sidebar-brand-personalizada' : 'sidebar-brand-padrao px-3 py-3' }} d-flex align-items-center justify-content-between border-bottom border-secondary">
    <a href="{{ $rota }}"
       class="brand-link text-decoration-none d-flex align-items-center {{ $logoPersonalizada ? 'brand-link-personalizada' : 'gap-2' }}"
       aria-label="{{ $aria }}">
        <span class="brand-visao-expandida {{ $logoPersonalizada ? 'brand-visao-personalizada' : 'd-flex align-items-center gap-2' }}">
            @if($logoPersonalizada)
                <x-site.img imagem="marca_logo" :alt="$nomeMarca" :largura="false" :altura="false" class="brand-logo-completa" :lazy="false" />
            @else
                <x-site.img imagem="marca_logo" alt="Golden" :largura="false" :altura="34" class="brand-image" :lazy="false" />
                <span class="fw-bold text-white">GOLDEN</span>
                <span class="badge badge-menu tone-gold ms-1 small">{{ $etiqueta }}</span>
            @endif
        </span>
        <span class="brand-visao-recolhida">
            <x-site.img imagem="favicon" :alt="$nomeMarca" :largura="false" :altura="false" class="brand-favicon" :lazy="false" />
        </span>
    </a>
    <button type="button" class="btn btn-sm btn-link text-white-50 d-lg-none p-1 sidebar-brand-fechar" data-lte-toggle="sidebar" aria-label="Fechar menu"><i class="fas fa-times fs-5"></i></button>
</div>
