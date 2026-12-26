<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GruppoAttivita extends Model
{
    protected $table = 'attivita_gruppi';

    protected $guarded = ['id'];

    public $timestamps = false;
}
