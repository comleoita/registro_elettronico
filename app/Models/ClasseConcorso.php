<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ClasseConcorso extends Model
{
    protected $table = 'classi_concorso';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['attiva' => 'boolean'];
    }

    public function materie(): BelongsToMany
    {
        return $this->belongsToMany(Materia::class, 'classe_concorso_materia');
    }

    public function getEtichettaAttribute(): string
    {
        return $this->codice.' - '.$this->denominazione;
    }
}
