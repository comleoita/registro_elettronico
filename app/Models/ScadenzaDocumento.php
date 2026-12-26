<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

class ScadenzaDocumento extends Model
{
    use Tracciabile;

    protected $table = 'documenti_scadenze';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['data' => Giorno::class];
    }
}
