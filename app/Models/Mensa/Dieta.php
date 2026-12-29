<?php

namespace App\Models\Mensa;

use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dieta speciale. L'indicazione è la frase pratica ("senza glutine") che leggono docenti e cucina;
 * motivo e certificato li leggono solo chi gestisce la mensa e la famiglia. Tutto è cifrato.
 */
class Dieta extends Model
{
    use Tracciabile;

    public const TIPI = [
        'sanitaria' => 'Per motivi di salute (serve il certificato medico)',
        'etico_religiosa' => 'Per motivi etici o religiosi',
        'vegetariana' => 'Vegetariana o vegana',
        'altro' => 'Altro',
    ];

    public const STATI = ['richiesta' => 'da approvare', 'approvata' => 'approvata', 'respinta' => 'non accolta', 'chiusa' => 'conclusa'];

    protected $table = 'mensa_diete';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['indicazione' => 'encrypted', 'motivo' => 'encrypted', 'risposta' => 'encrypted', 'nome_file' => 'encrypted', 'scadenza' => Giorno::class, 'deciso_il' => 'datetime'];
    }

    /** Nel registro delle attività resta solo il cambio di stato. */
    public function datiPerLog(array $dati): array
    {
        return array_intersect_key($dati, ['stato' => 1]);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function richiedente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'richiesta_da');
    }

    public function scopeApprovate(Builder $q): void
    {
        $q->where('stato', 'approvata');
    }

    /** Il certificato scaduto non toglie la dieta (sarebbe rischioso): chi gestisce la vede segnalata. */
    public function scaduta(): bool
    {
        return $this->stato === 'approvata' && $this->scadenza !== null && $this->scadenza < today();
    }
}
