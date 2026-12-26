<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Indisponibilita extends Model
{
    protected $table = 'orario_indisponibilita';

    protected $guarded = ['id'];

    public $timestamps = false;
}
