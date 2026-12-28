<?php

namespace App\Models;

use App\Models\Aule\Spazio;
use App\Models\Concerns\Tracciabile;
use App\Models\Sito\Contenuto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Aula, laboratorio o palestra, con posti e numero di classi che può ospitare insieme. */
class Aula extends Model
{
    use Tracciabile;

    protected $table = 'aule';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attiva' => 'boolean', 'posti' => 'integer', 'classi_insieme' => 'integer', 'pubblica' => 'boolean', 'accessibile' => 'boolean', 'capienza_confermata_il' => 'date'];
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

    /** Posto dell'aula nel disegno della scuola. */
    public function spazio(): HasOne
    {
        return $this->hasOne(Spazio::class);
    }

    /** Luogo del sito della scuola che corrisponde all'aula: serve a trovarne gli eventi. */
    public function luogo(): BelongsTo
    {
        return $this->belongsTo(Contenuto::class, 'luogo_id');
    }

    /** Si raggiunge senza scale? Lo indica la scuola, altrimenti si guarda il disegno; vuoto se non si sa. */
    public function raggiungibile(): ?bool
    {
        if ($this->accessibile !== null || ! $this->spazio) {
            return $this->accessibile;
        }
        $piano = $this->spazio->piano;

        return $piano->livello === 0 || $piano->ascensore() ? true : ($piano->livello > 0 ? false : null);
    }
}
