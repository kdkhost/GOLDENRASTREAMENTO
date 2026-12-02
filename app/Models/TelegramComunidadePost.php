<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de publicações enviadas pelo painel à comunidade oficial no Telegram.
 */
class TelegramComunidadePost extends Model
{
    public const TIPOS = [
        'novidade' => 'Novidade & Aviso',
        'produto' => 'Vitrine de Produto',
        'promocao' => 'Promoção & Cupom',
        'dica' => 'Dica de Segurança',
        'comunicado' => 'Comunicado Oficial',
    ];

    protected $table = 'telegram_comunidade_posts';

    protected $fillable = [
        'tipo',
        'titulo',
        'mensagem',
        'product_id',
        'incluir_botao_compra',
        'imagem_url',
        'telegram_message_id',
        'chat_destino',
        'status',
        'erro',
        'user_id',
        'enviado_em',
    ];

    protected $casts = [
        'incluir_botao_compra' => 'boolean',
        'enviado_em' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function rotuloTipo(?string $tipo): string
    {
        return self::TIPOS[$tipo ?? ''] ?? 'Comunicado';
    }
}
