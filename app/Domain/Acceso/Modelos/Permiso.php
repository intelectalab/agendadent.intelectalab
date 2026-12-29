<?php

namespace App\Domain\Acceso\Modelos;

use Illuminate\Database\Eloquent\Model;

class Permiso extends Model
{
    protected $table = 'permiso';

    public $timestamps = false;

    protected $guarded = ['id'];
}
