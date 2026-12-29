<?php

namespace App\Models\Mensa;

use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pasto disdetto per un giorno. */
class Disdetta extends Model
{
    use Tracciabile;

    protected $table = 'mensa_disdette';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }
}
