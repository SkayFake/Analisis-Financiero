<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OperacionCartera extends Model
{
    protected $table = 'operaciones_cartera';
    protected $guarded = ['id'];
    public const UPDATED_AT = null;

    protected $casts = [
        'fecha_operacion' => 'date', 'nominal' => 'decimal:2', 'pactado' => 'decimal:2',
        'bruto' => 'decimal:2', 'reserva' => 'decimal:2', 'neto' => 'decimal:2',
        'resultado' => 'decimal:2', 'ajuste_fiscal' => 'decimal:2',
    ];

    public function detalles(): HasMany
    {
        return $this->hasMany(OperacionCarteraDetalle::class, 'operacion_id')->orderBy('id');
    }

    public function asientos(): HasMany
    {
        return $this->hasMany(OperacionCarteraAsiento::class, 'operacion_id')->orderBy('id');
    }

    public function cierre(): HasOne
    {
        return $this->hasOne(OperacionCarteraCierre::class, 'operacion_id');
    }
}
