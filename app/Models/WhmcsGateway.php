<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Espelho local dos gateways de pagamento ativos cadastrados no WHMCS (`tblpaymentgateways`).
 */
class WhmcsGateway extends Model
{
    protected $table = 'whmcs_gateways';

    protected $fillable = [
        'modulo',
        'nome',
        'tipo',
        'visivel',
        'ordem',
        'configuracoes_publicas',
        'sincronizado_em',
    ];

    protected $casts = [
        'visivel' => 'boolean',
        'ordem' => 'integer',
        'configuracoes_publicas' => 'array',
        'sincronizado_em' => 'datetime',
    ];

    public function scopeVisiveis(Builder $query): Builder
    {
        return $query->where('visivel', true)->orderBy('ordem')->orderBy('nome');
    }
}
