<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Scelta della scuola: in una classe articolata la materia si svolge con tutti i gruppi insieme o separati. */
class MateriaArticolata extends Model
{
    use Tracciabile;

    protected $table = 'materie_articolate';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['insieme' => 'boolean'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }
}
