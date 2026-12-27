<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** PDF di un registro o di una pagella, conservato cifrato com'era quando è stato creato. */
class RegistroArchiviato extends Model
{
    use Tracciabile;

    public const TIPI = ['classe' => 'Registro di classe', 'docente' => 'Registro del docente', 'tabellone' => 'Tabellone', 'verbale' => 'Verbale di scrutinio', 'pagella' => 'Pagella', 'sostegno' => 'Registro di sostegno', 'fsl' => 'Formazione scuola-lavoro'];

    protected $table = 'archivio_registri';

    protected $guarded = ['id'];

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    /** Ognuno trova solo ciò che poteva vedere: la segreteria non vede voti giornalieri e sostegno, il docente solo i suoi registri. */
    public function scopeVisibiliA(Builder $q, User $u): void
    {
        match (true) {
            $u->dirigenza() => null,
            $u->segreteria() => $q->whereNotIn('tipo', ['docente', 'sostegno']),
            $u->docente !== null => $q->where('tipo', 'docente')->where('docente_id', $u->docente->id),
            $u->famiglia() => $q->where('tipo', 'pagella')->whereIn('alunno_id', $u->alunniSeguiti()->pluck('id'))
                ->whereHas('classe.scrutini', fn ($s) => $s->whereNotNull('pubblicato_il')->whereRelation('periodo', 'finale', true)),
            default => $q->whereRaw('1 = 0'),
        };
    }

    public function datiPerLog(array $dati): array
    {
        return array_intersect_key($dati, array_flip(['titolo', 'tipo', 'impronta']));
    }
}
