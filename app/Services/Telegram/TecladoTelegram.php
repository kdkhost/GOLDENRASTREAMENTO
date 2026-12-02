<?php

namespace App\Services\Telegram;

/**
 * Montadores de teclados inline padrão do Bot do Telegram.
 */
final class TecladoTelegram
{
    /** @return array<int, array<int, array<string, mixed>>> */
    public static function menuPrincipal(?string $urlComunidade = null): array
    {
        $linhas = [
            [
                ['text' => '📄 2ª Via WHMCS', 'callback_data' => 'menu:fatura'],
                ['text' => '🛒 Loja & Produtos', 'callback_data' => 'menu:loja'],
            ],
            [
                ['text' => '📦 Entregas', 'callback_data' => 'menu:entregas'],
                ['text' => '👤 Minha Conta', 'callback_data' => 'menu:conta'],
            ],
            [
                ['text' => '👥 Comunidade Ativa', 'callback_data' => 'menu:comunidade'],
                ['text' => '❓ Ajuda', 'callback_data' => 'menu:ajuda'],
            ],
        ];

        if ($urlComunidade !== null && trim($urlComunidade) !== '') {
            $linhas[] = [['text' => '🚀 Entrar no Grupo da Comunidade', 'url' => trim($urlComunidade)]];
        }

        return $linhas;
    }

    /** @return array<int, array<int, array<string, mixed>>> */
    public static function cancelar(): array
    {
        return [[['text' => '❌ Cancelar e voltar ao menu', 'callback_data' => 'menu:inicio']]];
    }
}
