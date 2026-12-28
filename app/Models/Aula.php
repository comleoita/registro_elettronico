<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Aula, laboratorio o palestra, con posti e numero di classi che può ospitare insieme. */
class Aula extends Model
{
    use Tracciabile;

    protected $table = 'aule';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attiva' => 'boolean', 'posti' => 'integer', 'classi_insieme' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $a) => Plesso::conosci($a->sede));
    }

    /** Materie che richiedono questo locale. */
    public function materie(): BelongsToMany
    {
        return $this->belongsToMany(Materia::class, 'aula_materia');
    }

    public function classi(): HasMany
    {
        return $this->hasMany(Classe::class);
    }
}
