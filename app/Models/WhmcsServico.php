<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Espelho local dos serviços/veículos/chips contratados no WHMCS (`tblhosting`).
 */
class WhmcsServico extends Model
{
    protected $table = 'whmcs_servicos';

    protected $fillable = [
        'whmcs_service_id',
        'whmcs_client_id',
        'whmcs_order_id',
        'customer_id',
        'produto_id',
        'produto_nome',
        'grupo_nome',
        'dominio_placa',
        'ip_dedicado',
        'ciclo',
        'status',
        'valor_recorrente_cents',
        'valor_adesao_cents',
        'proximo_vencimento_em',
        'data_registro_em',
        'gateway_modulo',
        'campos_personalizados',
        'notas',
        'sincronizado_em',
    ];

    protected $casts = [
        'whmcs_service_id' => 'integer',
        'whmcs_client_id' => 'integer',
        'whmcs_order_id' => 'integer',
        'customer_id' => 'integer',
        'produto_id' => 'integer',
        'valor_recorrente_cents' => 'integer',
        'valor_adesao_cents' => 'integer',
        'proximo_vencimento_em' => 'date',
        'data_registro_em' => 'date',
        'campos_personalizados' => 'array',
        'sincronizado_em' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
