<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Osservazione su un alunno o su tutta la classe, condivisa con dirigenza e docenti della classe. */
class Osservazione extends Model
{
    use Tracciabile;

    protected $table = 'osservazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'testo' => 'encrypted', 'visibile_famiglia' => 'boolean'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function accede(User $u, Classe $c): bool
    {
        return $u->dirigenza() || $u->insegnaIn($c) || $u->coordina($c);
    }

    /** Osservazioni fatte in una classe, più quelle dei suoi alunni quando erano in un'altra classe dello stesso anno. */
    public function scopeDellaClasse(Builder $q, Classe $c): void
    {
        $q->where(fn ($w) => $w->where('classe_id', $c->id)
            ->orWhereIn('alunno_id', Iscrizione::where('classe_id', $c->id)->whereNull('al')->select('alunno_id')))
            ->whereHas('classe', fn ($w) => $w->where('anno_scolastico_id', $c->anno_scolastico_id));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at'])) + (isset($dati['testo']) ? ['testo' => 'aggiornato'] : []);
    }
}
