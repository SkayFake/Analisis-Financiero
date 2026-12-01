<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperacionCarteraCierre extends Model
{
    protected $table = 'operacion_cartera_cierres';
    protected $guarded = ['id'];
    public const UPDATED_AT = null;
}
