{{--
    Favicon do produto, pelo CMS: as mesmas tags e a mesma imagem no site público,
    no painel e na tela de acesso. O arquivo enviado em Admin → Conteúdo → Imagens
    do site (slot 'favicon') entra por cima do que vem no pacote; enquanto não há
    envio, o .ico da raiz também é anunciado, para quem o pede direto no navegador.
--}}
@php $icone = site_img('favicon'); @endphp
@php
    $icone = site_img('favicon');
    $extFav = $icone ? strtolower(pathinfo((string) parse_url($icone, PHP_URL_PATH), PATHINFO_EXTENSION)) : '';
    $tipoFav = match ($extFav) {
        'ico' => 'image/x-icon',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
        'jpg', 'jpeg' => 'image/jpeg',
        default => 'image/png',
    };
@endphp
@if($icone)
    <link rel="icon" href="{{ $icone }}">
    <link rel="icon" type="{{ $tipoFav }}" href="{{ $icone }}">
    <link rel="shortcut icon" type="{{ $tipoFav }}" href="{{ $icone }}">
    <link rel="apple-touch-icon" href="{{ $icone }}">
@endif
@if(! site_img_enviada('favicon'))
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
@endif
