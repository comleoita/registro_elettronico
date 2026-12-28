<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\ConAnagrafica;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Docente extends Model
{
    use ConAnagrafica, Tracciabile;

    protected $table = 'docenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data_nascita' => Giorno::class, 'tempo_determinato' => 'boolean', 'attivo' => 'boolean', 'vincoli_orario' => 'array'];
    }

    public function getNominativoAttribute(): string
    {
        return $this->cognome.' '.$this->nome;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function classeConcorso(): BelongsTo
    {
        return $this->belongsTo(ClasseConcorso::class);
    }

    public function contratti(): HasMany
    {
        return $this->hasMany(Contratto::class);
    }

    public function cattedre(): HasMany
    {
        return $this->hasMany(Cattedra::class);
    }

    public function disposizioni(): HasMany
    {
        return $this->hasMany(Disposizione::class);
    }

    public function assenze(): HasMany
    {
        return $this->hasMany(AssenzaDocente::class);
    }

    public function scopeCerca(Builder $q, ?string $testo): void
    {
        foreach (array_filter(explode(' ', trim((string) $testo))) as $parola) {
            $q->where(fn ($w) => $w->where('cognome', 'like', "%$parola%")->orWhere('nome', 'like', "%$parola%")->orWhere('codice_fiscale', 'like', "%$parola%"));
        }
    }

    /** Il personale a tempo determinato è in servizio solo durante un contratto valido. */
    public function inServizio(mixed $data = null): bool
    {
        return $this->attivo && (! $this->tempo_determinato || $this->contratti()->valideIl($data)->exists());
    }
}
