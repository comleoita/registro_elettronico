<?php

namespace App\Models\Corsi;

use App\Casts\Formattato;
use App\Models\Allegato;
use App\Models\Alunno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use App\Models\Voto;
use App\Support\Valutazione;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Lavoro di uno studente per un compito o un quiz, con la valutazione del docente. */
class Consegna extends Model
{
    use Tracciabile;

    /** Stati salvati, più "manca" e "da_fare" per chi non ha ancora consegnato. */
    public const STATI = ['da_fare' => 'Da fare', 'bozza' => 'Bozza', 'consegnata' => 'Consegnato', 'ritardo' => 'Consegnato in ritardo', 'rifare' => 'Da rifare', 'restituita' => 'Restituito', 'manca' => 'Manca'];

    protected $table = 'corso_consegne';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'bozza', 'invii' => 0, 'in_ritardo' => false, 'rifare' => false, 'tentativi_extra' => 0];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'consegnata_il' => 'datetime', 'restituita_il' => 'datetime', 'livelli' => 'array', 'invii' => 'integer', 'in_ritardo' => 'boolean', 'rifare' => 'boolean', 'tentativi_extra' => 'integer'];
    }

    public function elemento(): BelongsTo
    {
        return $this->belongsTo(Elemento::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    /** Voto riportato nel registro. */
    public function votoRegistro(): BelongsTo
    {
        return $this->belongsTo(Voto::class, 'voto_id');
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    public function messaggi(): MorphMany
    {
        return $this->morphMany(Commento::class, 'commentabile')->orderBy('id');
    }

    /** Stato da mostrare, anche per chi non ha ancora una consegna. */
    public static function situazione(Elemento $e, ?self $c): string
    {
        return match (true) {
            $c?->stato === 'restituita' => $c->rifare ? 'rifare' : 'restituita',
            // Se il docente sposta in avanti la scadenza il ritardo si annulla.
            $c?->stato === 'consegnata' => $c->in_ritardo && $e->scadenza && $c->consegnata_il > $e->scadenza ? 'ritardo' : 'consegnata',
            $e->scaduto() => 'manca',
            $c !== null => 'bozza',
            default => 'da_fare',
        };
    }

    public function valutata(): bool
    {
        return $this->voto !== null || filled($this->giudizio);
    }

    /** Il docente legge il lavoro solo dopo la consegna, non mentre lo studente ci sta lavorando. */
    public function leggibile(): bool
    {
        return $this->stato !== 'bozza' && $this->consegnata_il !== null;
    }

    /** Lavoro, file e valutazione: lo studente e i suoi genitori; docenti e dirigenza solo a consegna fatta. */
    public function vede(User $u): bool
    {
        if ($u->famiglia()) {
            return $u->alunniSeguiti()->contains('id', $this->alunno_id) && $this->elemento->assegnatoA($this->alunno);
        }

        return $this->leggibile() && ! $u->segreteria() && $this->elemento->corso->insegna($u);
    }

    /** I messaggi privati sono fra lo studente e chi conduce il corso: docenti, dirigente e vicedirigenti. */
    public function vedeMessaggi(User $u): bool
    {
        return $u->alunno?->id === $this->alunno_id || $this->elemento->corso->insegna($u);
    }

    /** Lo studente può scrivere e consegnare: prima della consegna o se il docente ha chiesto di rifare. */
    public function modificabile(): bool
    {
        return $this->stato === 'restituita' ? $this->rifare && $this->elemento->pubblicato() && $this->elemento->corso->scrivibile() : $this->stato === 'bozza' && $this->elemento->aperto();
    }

    /** Il voto nel registro non è più quello della valutazione. */
    public function votoDiverso(): bool
    {
        $v = $this->votoRegistro;

        return $v !== null && $this->voto !== null && (isset(config('registro.codici_voto')[$this->voto]) ? $v->codice !== $this->voto : $v->valore === null || abs($v->valore - Valutazione::interpreta($this->voto)) > .001);
    }

    public function getVotoTestoAttribute(): string
    {
        return $this->voto === null ? '' : self::testoVoto($this->voto, $this->elemento->corso);
    }

    public static function testoVoto(string $voto, Corso $corso): string
    {
        return config("registro.codici_voto.$voto") ?? ($corso->aGiudizio() ? $corso->scala()[(int) $voto] ?? $voto : $voto);
    }

    public function getColoreAttribute(): string
    {
        $v = $this->voto === null || isset(config('registro.codici_voto')[$this->voto]) ? null : Valutazione::interpreta($this->voto);

        return $v === null ? 'secondary' : ($v < 6 ? 'danger' : 'success');
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'giudizio', 'created_at', 'updated_at']));
    }
}
