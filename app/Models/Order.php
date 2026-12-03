<?php

namespace App\Models;

use App\Support\Notifica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
{
    public const STATUS = [
        'pendente' => 'Pendente',
        'aguardando_pagamento' => 'Aguardando pagamento',
        'pago' => 'Pago',
        'separando' => 'Em separação',
        'enviado' => 'Enviado',
        'entregue' => 'Entregue',
        'cancelado' => 'Cancelado',
    ];

    /** Ordem dos status na linha do tempo do cliente (cancelado fica à parte). */
    public const JORNADA = ['pendente', 'aguardando_pagamento', 'pago', 'separando', 'enviado', 'entregue'];

    /** Pedidos que ainda exigem ação da equipe (KPIs do dashboard e da sidebar). */
    public const ABERTOS = ['pendente', 'aguardando_pagamento', 'pago', 'separando'];

    public const PAGAMENTOS = [
        'pix' => 'Pix',
        'cartao' => 'Cartão',
        'boleto' => 'Boleto bancário',
        'retirada' => 'Pagamento na retirada',
        'nao' => 'Não informado',
    ];

    public const ENTREGAS = [
        'entrega' => 'Entrega nos Correios/transportadora',
        'retira' => 'Retirada na loja',
    ];

    public const TRANSPORTADORAS = [
        'correios_sedex' => 'Correios (SEDEX)',
        'correios_pac' => 'Correios (PAC)',
        'correios' => 'Correios',
        'melhor_envio' => 'Melhor Envio (Transportadoras)',
        'mercado_livre' => 'Mercado Envios (Mercado Livre)',
        'propria' => 'Transportadora Própria / Logística Golden',
        'retira' => 'Retirada na Empresa',
    ];

    protected $fillable = [
        'numero', 'customer_id', 'whmcs_order_id', 'whmcs_invoice_id', 'whmcs_gateway',
        'whmcs_pix_copia_cola', 'whmcs_linha_digitavel', 'whmcs_checkout_url',
        'lead_id', 'user_id', 'nome', 'email', 'telefone',
        'tipo_pessoa', 'documento', 'entrega', 'endereco', 'bairro', 'complemento',
        'cidade', 'uf', 'cep', 'subtotal_cents', 'mensalidade_total_cents', 'frete_cents', 'desconto_cents',
        'coupon_id', 'cupom_codigo', 'total_cents', 'pagamento', 'status', 'notas', 'consent_given', 'documentos', 'ip_hash',
        'visitor_id', 'pago_em', 'enviado_em',
        'codigo_rastreio', 'transportadora', 'rastreio_notificado_em', 'rastreio_historico',
    ];

    protected $casts = [
        'whmcs_order_id' => 'integer',
        'whmcs_invoice_id' => 'integer',
        'subtotal_cents' => 'integer',
        'mensalidade_total_cents' => 'integer',
        'frete_cents' => 'integer',
        'desconto_cents' => 'integer',
        'total_cents' => 'integer',
        'consent_given' => 'boolean',
        'documentos' => 'array',
        'pago_em' => 'datetime',
        'enviado_em' => 'datetime',
        'rastreio_notificado_em' => 'datetime',
        'rastreio_historico' => 'array',
    ];

    /** O token nunca sai do modelo: só a rota pública montada pelo controlador. */
    protected $hidden = ['token', 'ip_hash'];

    protected static function booted(): void
    {
        // O número comercial vem do id (GR26-00007), então não há corrida de MAX()+1
        // quando dois pedidos chegam no mesmo instante. O provisório só existe para
        // satisfazer o NOT NULL do insert e é substituído logo em seguida.
        static::creating(function (self $pedido) {
            $pedido->numero ??= 'GR-'.now()->format('ymdHis').'-'.Str::random(6);
            $pedido->token ??= Str::random(32);
        });

        static::created(function (self $pedido) {
            $pedido->forceFill(['numero' => sprintf('GR%s-%05d', now()->format('y'), $pedido->id)])->saveQuietly();
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderHistory::class)->oldest();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Registro público do pedido: número + token aleatório, sem expor o id. */
    public function registroUrl(): string
    {
        return route('site.loja.pedido', ['numero' => $this->numero, 'token' => $this->token]);
    }

    public function recalcular(): void
    {
        $subtotal = (int) $this->items()->sum('subtotal_cents');
        $this->subtotal_cents = $subtotal;
        $this->total_cents = max(0, $subtotal + (int) $this->frete_cents - (int) $this->desconto_cents);
        $this->save();
    }

    /**
     * Move o pedido na jornada e escreve o marco da linha do tempo. As datas de
     * pagamento/envio são consequência do status, não campo de formulário.
     */
    public function registrarStatus(string $status, ?string $observacao = null, ?int $userId = null): void
    {
        $anterior = $this->status;
        $this->status = $status;

        if ($status === 'pago' && $anterior !== 'pago') {
            $this->pago_em = now();
        }
        if (in_array($status, ['enviado', 'entregue'], true) && ! $this->enviado_em) {
            $this->enviado_em = now();
        }

        $this->save();

        if ($anterior !== $status || $observacao != null) {
            $this->histories()->create([
                'status' => $status,
                'observacao' => $observacao,
                'user_id' => $userId,
            ]);
        }

        if ($anterior !== $status && in_array($status, ['pago', 'separando', 'enviado', 'entregue'], true)) {
            $origemEmpresa = trim((string) Setting::get('empresa_cidade', 'Central Golden Rastreamento'));
            $destinoPedido = $this->cidade ? trim("{$this->cidade}/{$this->uf}") : 'Endereço do destinatário';
            $transp = $this->transportadoraLabel();

            [$tituloParada, $localParada, $unidadeParada, $detalheParada] = match ($status) {
                'pago' => [
                    'Pagamento confirmado — pedido liberado',
                    $origemEmpresa,
                    'Central Golden Rastreamento',
                    $observacao ?: 'Pagamento aprovado. Pedido encaminhado para conferência e separação do equipamento.',
                ],
                'separando' => [
                    'Em separação e testes na bancada',
                    $origemEmpresa,
                    'Expedição Golden Rastreamento',
                    $observacao ?: "Equipamento em preparação, embalagem e emissão de etiqueta ({$transp}).",
                ],
                'enviado' => [
                    "Objeto despachado via {$transp}",
                    $origemEmpresa,
                    $transp,
                    $observacao ?: ($this->codigo_rastreio
                        ? "Objeto postado/coletado com código {$this->codigo_rastreio} em rota para {$destinoPedido}."
                        : "Encomenda despachada para {$destinoPedido}."),
                ],
                'entregue' => [
                    $this->entrega === 'retira' ? 'Pedido retirado pelo cliente' : 'Objeto entregue ao destinatário',
                    $this->entrega === 'retira' ? $origemEmpresa : $destinoPedido,
                    $transp,
                    $observacao ?: 'Entrega finalizada com sucesso.',
                ],
            };

            $this->registrarMovimentacaoRastreio($tituloParada, $localParada, $detalheParada, $unidadeParada);
            Notifica::notificarEntregaTelegramCliente($this, $tituloParada, $detalheParada, $localParada);
        }
    }

    /**
     * Registra uma nova parada/movimentação detalhada no histórico de rastreio do pedido.
     */
    public function registrarMovimentacaoRastreio(
        string $status,
        string $local,
        ?string $detalhe = null,
        ?string $unidade = null,
        ?string $data = null,
        ?string $hora = null
    ): void {
        $historico = is_array($this->rastreio_historico) ? $this->rastreio_historico : [];

        $novoEvento = [
            'data' => trim((string) $data) !== '' ? trim((string) $data) : now()->format('d/m/Y'),
            'hora' => trim((string) $hora) !== '' ? trim((string) $hora) : now()->format('H:i'),
            'local' => trim($local) !== '' ? trim($local) : 'Central Golden Rastreamento',
            'unidade' => trim((string) $unidade) !== '' ? trim((string) $unidade) : $this->transportadoraLabel(),
            'status' => trim($status),
            'detalhe' => trim((string) $detalhe),
            'transportadora' => $this->transportadoraLabel(),
        ];

        $ultimo = $historico[0] ?? null;
        if (
            is_array($ultimo)
            && ($ultimo['status'] ?? '') === $novoEvento['status']
            && ($ultimo['local'] ?? '') === $novoEvento['local']
            && ($ultimo['data'] ?? '') === $novoEvento['data']
            && ($ultimo['hora'] ?? '') === $novoEvento['hora']
        ) {
            return;
        }

        array_unshift($historico, $novoEvento);
        $this->rastreio_historico = array_values($historico);
        $this->save();
    }

    /**
     * Linha do tempo vista pelo cliente: os marcos já percorridos da jornada, com a data
     * do primeiro registro de cada um.
     */
    public function jornada(): array
    {
        $marcos = $this->histories
            ->groupBy(fn (OrderHistory $h) => $h->status)
            ->map(fn ($grupo) => $grupo->first()->created_at);

        $etapas = [];
        $parou = $this->status === 'cancelado';

        foreach (self::JORNADA as $status) {
            $feito = $marcos->has($status);
            $etapas[] = [
                'status' => $status,
                'titulo' => self::STATUS[$status],
                'quando' => $feito ? $marcos[$status] : null,
                'atual' => ! $parou && $this->status === $status,
            ];

            if ($this->status === $status) {
                break;
            }
        }

        if ($parou) {
            $etapas[] = [
                'status' => 'cancelado',
                'titulo' => self::STATUS['cancelado'],
                'quando' => $marcos['cancelado'] ?? null,
                'atual' => true,
            ];
        }

        return $etapas;
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? ucfirst($this->status);
    }

    public function pagamentoLabel(): string
    {
        return self::PAGAMENTOS[$this->pagamento] ?? $this->pagamento;
    }

    public function entregaLabel(): string
    {
        return self::ENTREGAS[$this->entrega] ?? $this->entrega;
    }

    public function documentoFormatado(): string
    {
        $d = preg_replace('/\D/', '', (string) $this->documento);

        return match (strlen($d)) {
            11 => preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $d),
            14 => preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $d),
            default => $d,
        };
    }

    /** Endereço em uma linha, na ordem usada pelos Correios. */
    public function enderecoFormatado(): string
    {
        $partes = array_filter([
            $this->endereco,
            $this->complemento,
            $this->bairro,
            trim($this->cidade.', '.$this->uf, ', '),
            $this->cep ? 'CEP '.preg_replace('/(\d{5})(\d{3})/', '$1-$2', $this->cep) : null,
        ]);

        return implode(' — ', $partes);
    }

    public function transportadoraLabel(): string
    {
        return self::TRANSPORTADORAS[$this->transportadora] ?? self::TRANSPORTADORAS['correios'];
    }

    public function possuiRastreio(): bool
    {
        return filled($this->codigo_rastreio);
    }

    public function possuiCobrancaWhmcs(): bool
    {
        return (int) $this->whmcs_invoice_id > 0;
    }

    public function rastreioUrl(): string
    {
        if (! $this->possuiRastreio()) {
            return $this->registroUrl();
        }

        return route('site.rastreio.show', ['codigo' => $this->codigo_rastreio]);
    }
}
