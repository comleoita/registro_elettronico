<?php

namespace App\Models\Sidi;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

class Codice extends Model
{
    use Tracciabile;

    protected $table = 'sidi_codici';

    protected $guarded = ['id'];
}
