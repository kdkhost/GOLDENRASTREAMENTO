<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Espelho local das faturas emitidas no WHMCS (`tblinvoices`), com metadados de gateway,
 * PIX Copia e Cola, linha digitável e URL de checkout.
 */
class WhmcsFatura extends Model
{
    protected $table = 'whmcs_faturas';

    protected $fillable = [
        'whmcs_invoice_id',
        'whmcs_client_id',
        'customer_id',
        'numero',
        'status',
        'emitida_em',
        'vencimento_em',
        'paga_em',
        'subtotal_cents',
        'imposto_cents',
        'credito_cents',
        'total_cents',
        'saldo_cents',
        'gateway_modulo',
        'gateway_nome',
        'gateway_tipo',
        'pix_copia_cola',
        'linha_digitavel',
        'codigo_barras',
        'nosso_numero',
        'checkout_url',
        'itens',
        'transacoes',
        'notas',
        'sincronizado_em',
    ];

    protected $casts = [
        'whmcs_invoice_id' => 'integer',
        'whmcs_client_id' => 'integer',
        'customer_id' => 'integer',
        'emitida_em' => 'date',
        'vencimento_em' => 'date',
        'paga_em' => 'datetime',
        'subtotal_cents' => 'integer',
        'imposto_cents' => 'integer',
        'credito_cents' => 'integer',
        'total_cents' => 'integer',
        'saldo_cents' => 'integer',
        'itens' => 'array',
        'transacoes' => 'array',
        'sincronizado_em' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
