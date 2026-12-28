<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Services\AssenzeDocenti;
use App\Support\Campi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Modulo inviato. Le risposte possono contenere dati delicati: si conservano cifrate e non finiscono nel registro delle attività. */
class Richiesta extends Model
{
    use Protocollabile, Tracciabile;

    public const STATI = ['inviata' => 'Inviata', 'accolta' => 'Accolta', 'respinta' => 'Respinta', 'annullata' => 'Annullata', 'archiviata' => 'Archiviata'];

    protected $table = 'richieste';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'inviata'];

    protected function casts(): array
    {
        return ['campi' => 'array', 'regole' => 'array', 'risposte' => 'encrypted:array', 'giorni' => 'array', 'dal' => Giorno::class, 'al' => Giorno::class, 'decisa_il' => 'datetime', 'ora' => 'integer', 'ora_fine' => 'integer', 'rende_il' => Giorno::class, 'rende_ora' => 'integer'];
    }

    public function approvazioni(): HasMany
    {
        return $this->hasMany(ApprovazioneRichiesta::class);
    }

    public function modulo(): BelongsTo
    {
        return $this->belongsTo(Modulo::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decisore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decisa_da');
    }

    /** Docente con cui si scambia l'ora. */
    public function collega(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function passaggi(): HasMany
    {
        return $this->hasMany(PassaggioRichiesta::class)->orderBy('id');
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    /** Uscita, entrata o deroga: riguarda l'orario dello studente. */
    public function orario(): bool
    {
        return in_array($this->codice, Modulo::ORARIO, true);
    }

    /** Ferie, permesso, gita o scambio di un docente. */
    public function personale(): bool
    {
        return in_array($this->codice, Modulo::PERSONALE, true);
    }

    public function gestibileDa(User $u): bool
    {
        $chi = $this->modulo->gestisce;

        return $u->dirigente() || (in_array('dirigenza', $chi, true) && $u->dirigenza()) || (in_array('segreteria', $chi, true) && $u->segreteria())
            || ($this->classe && ((in_array('coordinatore', $chi, true) && $u->coordina($this->classe)) || (in_array('docenti', $chi, true) && $u->insegnaIn($this->classe))));
    }

    /** Nessuno decide su una propria richiesta, tranne il dirigente. */
    public function decidibileDa(User $u): bool
    {
        if ($this->approvazioni->isNotEmpty()) {
            return $u->dirigenza() || ($this->stato === 'inviata' && $this->approvazioni->contains(fn ($a) => $a->spettaA($u)));
        }

        return $this->modulo->pratica && $this->gestibileDa($u) && ($u->dirigente() || $this->autore_id !== $u->id);
    }

    /** Risposte, allegati, storico e stampa: solo chi l'ha scritta e chi la gestisce. */
    public function riservataA(User $u): bool
    {
        return $this->autore_id === $u->id || $this->gestibileDa($u) || $this->approvazioni->contains(fn ($a) => $a->user_id ? $a->user_id === $u->id : $u->dirigenza());
    }

    /** Senza le risposte: i permessi d'orario li vedono anche l'altro genitore e lo studente, lo scambio il collega. */
    public function visibileA(User $u): bool
    {
        return $this->riservataA($u) || ($u->famiglia() && $this->orario() && $u->alunniSeguiti()->contains('id', $this->alunno_id))
            || ($this->collega_id && $u->docente?->id === $this->collega_id);
    }

    public function scopeGestibiliDa(Builder $q, User $u): void
    {
        if ($u->dirigente()) {
            return;
        }
        $moduli = Modulo::get(['id', 'gestisce']);
        $di = fn (string $chi) => $moduli->filter(fn ($m) => in_array($chi, $m->gestisce, true))->pluck('id');
        $q->where(function ($w) use ($u, $di) {
            $w->whereHas('approvazioni', fn ($x) => $x->where('user_id', $u->id)->when($u->dirigenza(), fn ($y) => $y->orWhereNull('user_id')));
            if ($u->dirigenza()) {
                $w->orWhereIn('modulo_id', $di('dirigenza'));
            }
            if ($u->segreteria()) {
                $w->orWhereIn('modulo_id', $di('segreteria'));
            }
            if ($u->insegnante()) {
                $w->orWhere(fn ($x) => $x->whereIn('modulo_id', $di('coordinatore'))->whereIn('classe_id', $u->classiCoordinate()->pluck('id')))
                    ->orWhere(fn ($x) => $x->whereIn('modulo_id', $di('docenti'))->whereIn('classe_id', $u->cattedreAttive()->pluck('classe_id')->unique()));
            }
        });
    }

    /** In attesa di una decisione di questo utente. */
    public function scopeDaDecidere(Builder $q, User $u): void
    {
        $q->where('stato', 'inviata')->whereIn('modulo_id', Modulo::where('pratica', true)->select('id'))->gestibiliDa($u)
            ->when(! $u->dirigente(), fn ($w) => $w->where('autore_id', '!=', $u->id))
            ->where(fn ($w) => $w->whereDoesntHave('approvazioni')->orWhereHas('approvazioni', fn ($x) => $x->whereNull('esito')->where(fn ($y) => $y->where('user_id', $u->id)->when($u->dirigenza(), fn ($z) => $z->orWhereNull('user_id')))));
    }

    /** Permessi accolti e validi nel giorno indicato. */
    public function scopeValideIl(Builder $q, Carbon $data): void
    {
        $g = $data->format('Y-m-d');
        $q->whereIn('codice', Modulo::ORARIO)->where('esito', 'accolta')->whereIn('stato', ['accolta', 'archiviata'])->where('dal', '<=', $g)->where('al', '>=', $g);
    }

    /** Le deroghe valgono solo in alcuni giorni della settimana. */
    public function valeNelGiorno(Carbon $data): bool
    {
        return ! $this->giorni || in_array($data->dayOfWeekIso, array_map('intval', $this->giorni), true);
    }

    /** Tipo di evento corrispondente nel registro di classe. */
    public function tipoEvento(): string
    {
        return $this->verso === 'uscita' ? 'uscita' : 'ritardo';
    }

    private static function ore(): Collection
    {
        return once(fn () => OraLezione::get()->keyBy('numero'));
    }

    /** Descrizione breve del permesso, per esempio "Esce dopo la 4ª ora (12:00)". */
    public function getPermessoAttribute(): string
    {
        if ($this->codice === 'scambio') {
            return "Cede la {$this->ora}ª ora a {$this->collega?->nominativo}".($this->rende_il ? " e prende la sua {$this->rende_ora}ª ora del {$this->rende_il->format('d/m/Y')}" : '');
        }
        if ($this->personale() && $this->ora) {
            return $this->ora_fine > $this->ora ? "Dalla {$this->ora}ª alla {$this->ora_fine}ª ora" : "{$this->ora}ª ora";
        }
        if (! $this->orario()) {
            return '';
        }
        $o = ($this->classe?->ore()->keyBy('numero') ?? self::ore())->get($this->ora);

        return $this->verso === 'uscita' ? "Esce dopo la {$this->ora}ª ora".($o ? " ({$o->fine})" : '') : "Entra alla {$this->ora}ª ora".($o ? " ({$o->inizio})" : '');
    }

    public function getPeriodoAttribute(): string
    {
        if (! $this->dal) {
            return '';
        }
        $giorni = $this->giorni ? ', '.implode(', ', array_map(fn ($g) => mb_strtolower(config('registro.giorni')[$g] ?? ''), $this->giorni)) : '';

        return $this->al && $this->al->ne($this->dal) ? 'dal '.$this->dal->format('d/m/Y').' al '.$this->al->format('d/m/Y').$giorni : $this->dal->format('d/m/Y');
    }

    public function getStatoTestoAttribute(): string
    {
        return self::STATI[$this->stato].($this->stato === 'archiviata' && $this->esito ? ' ('.mb_strtolower(self::STATI[$this->esito]).')' : '');
    }

    /** @return list<array{0: string, 1: string}> domande e risposte leggibili */
    public function lette(bool $soloRegistro = false): array
    {
        return collect(Campi::normalizza($this->campi))->filter(fn ($c) => ! $soloRegistro || $c['registro'])
            ->map(fn ($c) => [$c['etichetta'], Campi::leggibile($c, $this->risposte[$c['id']] ?? null)])->values()->all();
    }

    /** Il permesso è già servito: nel registro di classe o, per un docente, perché l'assenza è iniziata. */
    public function registrata(): bool
    {
        if ($this->personale()) {
            return $this->esito === 'accolta' && $this->dal <= today();
        }

        return $this->alunno_id && $this->orario() && $this->dal && $this->codice !== 'deroga'
            && EventoPresenza::where(['alunno_id' => $this->alunno_id, 'data' => $this->dal->format('Y-m-d'), 'tipo' => $this->tipoEvento()])->whereNotNull('giustificata_il')->exists();
    }

    /** Chi l'ha inviata la può ritirare finché non è decisa; se accolta, fino al giorno prima. */
    public function annullabile(): bool
    {
        return $this->stato === 'inviata' || ($this->stato === 'accolta' && $this->dal && $this->dal > today());
    }

    public function segna(string $stato, ?string $nota = null, ?User $chi = null): void
    {
        $dati = ['stato' => $stato];
        if (in_array($stato, ['accolta', 'respinta'], true)) {
            $dati += ['esito' => $stato, 'decisa_da' => $chi?->id, 'decisa_il' => now()];
        } elseif ($stato === 'annullata') {
            $dati['esito'] = null;
        }
        $this->update($dati);
        if ($this->personale() && $stato !== 'archiviata') {
            $stato === 'accolta' ? app(AssenzeDocenti::class)->registra($this) : app(AssenzeDocenti::class)->ritira($this);
        }
        $this->passaggi()->create(['stato' => $stato, 'user_id' => $chi?->id, 'nota' => $nota]);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['campi', 'regole', 'risposte', 'created_at', 'updated_at']));
    }
}
