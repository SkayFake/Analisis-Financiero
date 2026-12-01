<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperacionCarteraAsiento extends Model
{
    protected $table = 'operacion_cartera_asientos';
    protected $guarded = ['id'];
    public $timestamps = false;

    protected $casts = ['debe' => 'decimal:2', 'haber' => 'decimal:2'];

    public const CUENTAS = [
        'bancos' => 'Bancos / efectivo recibido',
        'contraprestacion' => 'Cuenta por cobrar al comprador',
        'reserva' => 'Reserva de saneamiento aplicada',
        'cuentas_por_cobrar' => 'Cuentas por cobrar cedidas',
        'perdida' => 'Pérdida por cesión de cartera',
        'ganancia' => 'Ganancia por cesión de cartera',
    ];
}
