<?php

namespace App\Models;

use App\Models\Concerns\PerGruppo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Materiale extends Model
{
    use PerGruppo;

    protected $table = 'materiali';

    protected $guarded = ['id'];

    /** Materiali visibili alla famiglia; quelli del docente di sostegno solo a chi è seguito da lui. */
    public function scopePerFamiglia(Builder $q, Alunno $a, Classe $classe): void
    {
        $docenti = $a->cattedreSostegno()->where('classe_id', $classe->id)->with('sostituzioni')->get()
            ->flatMap(fn ($c) => $c->sostituzioni->pluck('supplente_id')->push($c->docente_id));
        $q->where(fn ($w) => $w->where(fn ($x) => $x->perAlunno($a, $classe))
            ->orWhere(fn ($x) => $x->where('classe_id', $classe->id)->whereIn('docente_id', $docenti)->whereRelation('materia', 'tipo', 'sostegno')));
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function lezione(): BelongsTo
    {
        return $this->belongsTo(Lezione::class);
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }
}
