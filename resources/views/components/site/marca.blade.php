@props([
    'subtitulo' => null,
    'textoPadrao' => 'GOLDEN',
    'prefixoPadrao' => null,
    'negritoPadrao' => true,
    'altPadrao' => null,
    'larguraPadrao' => false,
    'alturaPadrao' => false,
    'lazy' => false,
    'classePersonalizada' => 'marca-personalizada-img',
])
@php
    // Quando há logotipo enviada pelo CMS (`marca_logo`), ela substitui integralmente
    // o conjunto padrão (emblema + GOLDEN + subtítulo) no cabeçalho, rodapé, CTA e telas de acesso.
    $logoPersonalizada = site_img_enviada('marca_logo');
    $nomeMarca = config('golden.marca.nome', 'Golden Rastreamento');
    $altPersonalizada = trim(site_img_alt('marca_logo')) ?: $nomeMarca;
    $altEfetivaPadrao = $altPadrao;
@endphp
@if($logoPersonalizada)
    <x-site.img imagem="marca_logo" :alt="$altPersonalizada" :largura="false" :altura="false" :lazy="$lazy" :class="$classePersonalizada" />
@else
    <x-site.img imagem="marca_logo" :alt="$altEfetivaPadrao" :largura="$larguraPadrao" :altura="$alturaPadrao" :lazy="$lazy" />
    @if($prefixoPadrao !== null)
        <span>{{ $prefixoPadrao }} <b>{{ $textoPadrao }}</b></span>
    @elseif($subtitulo !== null)
        <span><b>{{ $textoPadrao }}</b><small>{{ $subtitulo }}</small></span>
    @elseif($textoPadrao !== '')
        @if($negritoPadrao)
            <b>{{ $textoPadrao }}</b>
        @else
            {{ $textoPadrao }}
        @endif
    @endif
@endif
