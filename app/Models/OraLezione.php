<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OraLezione extends Model
{
    protected $table = 'ore_lezione';

    protected $guarded = ['id'];

    public $timestamps = false;
}
