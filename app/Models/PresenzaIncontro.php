<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

class PresenzaIncontro extends Model
{
    use Tracciabile;

    protected $table = 'attivita_presenze';

    protected $guarded = ['id'];

    public $timestamps = false;
}
