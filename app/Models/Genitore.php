<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Genitore extends Model
{
    use Tracciabile;

    protected $table = 'genitori';

    protected $guarded = ['id'];

    public function getNominativoAttribute(): string
    {
        return $this->cognome.' '.$this->nome;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function alunni(): BelongsToMany
    {
        return $this->belongsToMany(Alunno::class, 'alunno_genitore')->withPivot('parentela');
    }

    public function scopeCerca(Builder $q, ?string $testo): void
    {
        foreach (array_filter(explode(' ', trim((string) $testo))) as $parola) {
            $q->where(fn ($w) => $w->where('cognome', 'like', "%$parola%")->orWhere('nome', 'like', "%$parola%")->orWhere('codice_fiscale', 'like', "%$parola%"));
        }
    }
}
