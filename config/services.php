<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'community_chat_id' => env('TELEGRAM_COMMUNITY_CHAT_ID'),
        'community_url' => env('TELEGRAM_COMMUNITY_URL'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    /*
    | Google Ads: o app OAuth do painel. O par nasce no Google Cloud console (tela de
    | consentimento OAuth) e é o projeto dele que carrega o nível de acesso à API desde
    | 09/09/2026, quando o token de desenvolvedor foi aposentado. O endereço de volta é sempre
    | o do próprio app — a variável existe para quem roda atrás de um proxy com domínio
    | diferente de APP_URL. O escopo pedido (`adwords`) não fica aqui: é da API, mora em
    | config('google_ads.escopos').
    */
    'google_ads' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI')
            ?: rtrim((string) env('APP_URL', 'http://localhost'), '/').'/auth/google-ads/callback',
    ],

];
