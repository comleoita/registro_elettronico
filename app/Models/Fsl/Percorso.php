<?php

namespace App\Models\Fsl;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\Docente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Percorso di uno studente presso una struttura: patto formativo, presenze e valutazioni. */
class Percorso extends Model
{
    use Protocollabile, Tracciabile;

    public const LIVELLI = ['avanzato' => 'Avanzato', 'intermedio' => 'Intermedio', 'base' => 'Base', 'non_raggiunto' => 'Non raggiunto'];

    public const PARERI = [5 => 'Molto utile', 4 => 'Utile', 3 => 'Abbastanza utile', 2 => 'Poco utile', 1 => 'Per niente utile'];

    /** Parte delle ore previste necessaria perché il percorso sia valido (art. 4, comma 11, D.I. 195/2017). */
    public const VALIDITA = 75;

    protected $table = 'fsl_percorsi';

    protected $guarded = ['id'];

    protected $attributes = ['riconosciuto' => true];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'patto' => Formattato::class, 'chiuso_il' => 'datetime', 'riconosciuto' => 'boolean', 'ore_previste' => 'integer'];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function convenzione(): BelongsTo
    {
        return $this->belongsTo(Convenzione::class);
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function giornate(): HasMany
    {
        return $this->hasMany(Giornata::class)->orderBy('data')->orderBy('dalle');
    }

    public function documenti(): MorphMany
    {
        return $this->morphMany(Documento::class, 'soggetto')->latest('id');
    }

    public function getFirmataAttribute(): ?Documento
    {
        return $this->documenti->first(fn ($d) => $d->tipo === 'firmato' && ! $d->sostituito_il);
    }

    public function getStatoAttribute(): string
    {
        return match (true) {
            $this->chiuso_il !== null => 'Concluso',
            $this->firmata === null => 'Patto da firmare',
            $this->dal > today() => 'Da iniziare',
            $this->al < today() => 'Da concludere',
            default => 'In corso',
        };
    }

    public function minutiConvalidati(): int
    {
        return (int) $this->giornate->whereNotNull('convalidata_il')->sum('minuti');
    }

    /** Percentuale delle ore previste già convalidate. */
    public function frequenza(): int
    {
        return (int) floor($this->minutiConvalidati() / max(1, $this->ore_previste * 60) * 100);
    }

    public function eTutor(User $u): bool
    {
        return $u->insegnante() && $this->tutor_id === $u->docente->id;
    }

    /** Presenze, documenti e valutazioni: tutor interno, coordinatore, referenti e dirigenza. */
    public function gestisce(User $u): bool
    {
        return $this->eTutor($u) || $u->gestisceFslAlunno($this->alunno);
    }

    public function vede(User $u): bool
    {
        return $this->gestisce($u) || $u->vedeFsl($this->alunno);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['patto', 'relazione', 'parere_studente', 'created_at', 'updated_at']));
    }
}
