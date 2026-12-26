<?php

namespace App\Models;

use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class DocumentoAlunno extends Model
{
    use Protocollabile, Tracciabile;

    protected $table = 'documenti_alunno';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['visibile_famiglia' => 'boolean', 'riservato' => 'boolean'];
    }

    /** PEI e PDP sono sempre riservati; per gli altri documenti sceglie chi li carica. */
    public const SEMPRE_RISERVATI = ['PEI', 'PDP'];

    public function vede(User $u): bool
    {
        return match (true) {
            $u->famiglia() => $this->visibile_famiglia && $u->alunniSeguiti()->contains('id', $this->alunno_id),
            $u->dirigenza(), $u->responsabileBes() => true,
            $u->segreteria() => ! $this->riservato,
            default => $u->insegnaAllAlunno($this->alunno),
        };
    }

    /** Titolo e tipo possono rivelare lo stato di salute: nel registro delle attività non compaiono. */
    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['titolo', 'tipo', 'created_at', 'updated_at']));
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }
}
