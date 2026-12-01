<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperacionCarteraDetalle extends Model
{
    protected $table = 'operacion_cartera_detalles';
    protected $guarded = ['id'];
    public $timestamps = false;

    protected $casts = [
        'snapshot' => 'array', 'venta' => 'boolean', 'nominal' => 'decimal:2',
        'pactado' => 'decimal:2', 'bruto' => 'decimal:2', 'reserva' => 'decimal:2',
        'neto' => 'decimal:2', 'resultado' => 'decimal:2', 'ajuste_fiscal' => 'decimal:2',
    ];

    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionCartera::class, 'operacion_id');
    }
}
