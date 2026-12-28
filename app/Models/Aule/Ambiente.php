<?php

namespace App\Models\Aule;

use App\Models\Aula;
use App\Models\Concerns\Tracciabile;
use App\Models\Materia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aula dedicata a una materia: ci vanno le classi indicate, invece di restare nella loro aula. */
class Ambiente extends Model
{
    use Tracciabile;

    protected $table = 'aule_ambienti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['chi' => 'array'];
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }
}
