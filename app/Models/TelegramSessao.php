<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Estado da conversa interativa de um usuário no Bot do Telegram.
 *
 * Mantém o fluxo ativo (`segunda_via`, `cadastro`, `vincular`, `compra`, `entrega`),
 * o passo atual e os dados temporários com prazo de expiração e contagem de tentativas.
 */
class TelegramSessao extends Model
{
    protected $table = 'telegram_sessoes';

    protected $fillable = [
        'chat_id',
        'telegram_user_id',
        'telegram_username',
        'telegram_nome',
        'customer_id',
        'fluxo',
        'passo',
        'dados_json',
        'tentativas',
        'expira_em',
        'ultimo_contato_em',
    ];

    protected $casts = [
        'dados_json' => 'array',
        'tentativas' => 'integer',
        'expira_em' => 'datetime',
        'ultimo_contato_em' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function iniciarFluxo(string $fluxo, string $passo, array $dados = [], int $minutos = 20): void
    {
        $this->forceFill([
            'fluxo' => $fluxo,
            'passo' => $passo,
            'dados_json' => $dados,
            'tentativas' => 0,
            'expira_em' => now()->addMinutes(max(1, $minutos)),
            'ultimo_contato_em' => now(),
        ])->save();
    }

    public function avancarPasso(string $passo, array $dados = [], ?int $tentativas = null, int $minutos = 20): void
    {
        $atributos = [
            'passo' => $passo,
            'dados_json' => $dados,
            'expira_em' => now()->addMinutes(max(1, $minutos)),
            'ultimo_contato_em' => now(),
        ];

        if ($tentativas !== null) {
            $atributos['tentativas'] = $tentativas;
        }

        $this->forceFill($atributos)->save();
    }

    public function encerrarFluxo(): void
    {
        $this->forceFill([
            'fluxo' => null,
            'passo' => null,
            'dados_json' => null,
            'tentativas' => 0,
            'expira_em' => null,
            'ultimo_contato_em' => now(),
        ])->save();
    }

    public function fluxoExpirado(): bool
    {
        return $this->fluxo !== null && $this->expira_em !== null && $this->expira_em->isPast();
    }

    public function clienteVinculado(): ?Customer
    {
        $ficha = $this->customer;
        if ($ficha !== null) {
            return $ficha;
        }

        $ficha = Customer::porTelegramChatId((string) $this->chat_id);
        if ($ficha !== null) {
            $this->forceFill(['customer_id' => $ficha->id])->saveQuietly();
        }

        return $ficha;
    }
}
