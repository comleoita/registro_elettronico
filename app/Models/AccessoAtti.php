<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Support\TerminiAccesso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Richiesta di accesso: documentale (L. 241/1990, artt. 22-25; D.P.R. 184/2006),
 * civico semplice e civico generalizzato (D.Lgs. 33/2013, art. 5, commi 1 e 2).
 */
class AccessoAtti extends Model
{
    use Protocollabile, Tracciabile;

    public const TIPI = ['documentale' => 'Accesso ai documenti (L. 241/1990)', 'semplice' => 'Accesso civico semplice', 'generalizzato' => 'Accesso civico generalizzato'];

    public const TIPI_BREVI = ['documentale' => 'Documentale', 'semplice' => 'Civico semplice', 'generalizzato' => 'Civico generalizzato'];

    public const ESITI = ['accolta' => 'Accolta', 'parziale' => 'Accolta in parte', 'differita' => 'Differita', 'respinta' => 'Respinta'];

    public const MEZZI = ['pec' => 'PEC', 'email' => 'Email', 'consegna' => 'Consegna a mano', 'posta' => 'Posta', 'raccomandata' => 'Raccomandata', 'web' => 'Modulo sul sito', 'altro' => 'Altro'];

    public const CONSEGNE = ['visione' => 'Visione in sede', 'copia' => 'Copie consegnate a mano', 'invio' => 'Invio per PEC, email o posta', 'collegamento' => 'Indicato il collegamento alla pubblicazione'];

    public const RIESAMI = [
        'commissione' => 'Commissione per l\'accesso ai documenti amministrativi', 'difensore' => 'Difensore civico',
        'rpct' => 'Responsabile della prevenzione della corruzione e della trasparenza',
    ];

    public const RIESAME_ESITI = ['accolto' => 'Accolto', 'parziale' => 'Accolto in parte', 'respinto' => 'Respinto', 'inammissibile' => 'Inammissibile'];

    public const STATI = [
        'aperta' => 'In corso', 'attesa' => 'In attesa di integrazione', 'silenzio' => 'Respinta per silenzio', 'scaduta' => 'Termine passato', 'decisa' => 'Decisa',
        'chiusa' => 'Consegnata', 'riesame' => 'In riesame', 'annullata' => 'Annullata',
    ];

    /** Giorni prima della scadenza in cui la richiesta è segnalata. */
    public const PREAVVISO = 7;

    protected $table = 'accessi_atti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'recapito' => 'encrypted', 'email' => 'encrypted', 'motivazione' => 'encrypted', 'esito_motivazione' => 'encrypted', 'integrazione_nota' => 'encrypted',
            'arrivata_il' => Giorno::class, 'integrazione_chiesta_il' => Giorno::class, 'integrazione_ricevuta_il' => Giorno::class, 'proroga_al' => Giorno::class, 'esito_il' => Giorno::class,
            'differita_al' => Giorno::class, 'consegnata_il' => Giorno::class, 'riesame_il' => Giorno::class, 'garante_chiesto_il' => Giorno::class, 'garante_risposto_il' => Giorno::class, 'riesame_deciso_il' => Giorno::class, 'annullata_il' => Giorno::class,
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Una richiesta di accesso non si elimina: si annulla.'));
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function decisore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deciso_da');
    }

    public function controinteressati(): HasMany
    {
        return $this->hasMany(AccessoAttiControinteressato::class, 'accesso_id')->orderBy('id');
    }

    public function eventi(): HasMany
    {
        return $this->hasMany(AccessoAttiEvento::class, 'accesso_id')->orderBy('id');
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile')->orderBy('id');
    }

    public function scopeAperte(Builder $q): void
    {
        $q->whereNull('annullata_il')->where(fn ($w) => $w->whereNull('esito')->orWhere(fn ($r) => $r->whereNotNull('riesame_il')->whereNull('riesame_deciso_il')));
    }

    public function getCodiceAttribute(): string
    {
        return $this->numero.'/'.$this->anno;
    }

    /** La motivazione è richiesta solo per l'accesso documentale: quello civico non la vuole (art. 5, c. 3, D.Lgs. 33/2013). */
    public function chiedeMotivo(): bool
    {
        return $this->tipo === 'documentale';
    }

    /** L'accesso civico semplice riguarda atti da pubblicare per legge: non ci sono controinteressati da avvisare. */
    public function prevedeControinteressati(): bool
    {
        return $this->tipo !== 'semplice';
    }

    /** La richiesta di completare una domanda irregolare fa ripartire il termine solo per l'accesso documentale, se fatta entro dieci giorni. */
    public function integrazioneInterrompe(): bool
    {
        return $this->tipo === 'documentale' && $this->integrazione_chiesta_il && $this->integrazione_chiesta_il->lte(TerminiAccesso::dopo($this->arrivata_il, 10));
    }

    /** Scadenza di legge, senza eventuali proroghe; null finché si aspetta la domanda completata. */
    public function scadenzaDiLegge(): ?Carbon
    {
        $da = $this->arrivata_il;
        if ($this->integrazioneInterrompe()) {
            if (! $this->integrazione_ricevuta_il) {
                return null;
            }
            $da = $this->integrazione_ricevuta_il;
        }

        // Solo nel generalizzato l'avviso ai controinteressati sospende il termine (art. 5, c. 5, D.Lgs. 33/2013).
        $sospensioni = $this->tipo !== 'generalizzato' ? [] : $this->controinteressati->filter->avvisato_il
            ->map(fn ($c) => [$c->avvisato_il, $c->opposizione_il && $c->opposizione_il->lt($c->termine) ? $c->opposizione_il : $c->termine]);

        return TerminiAccesso::conSospensioni($da, 30, $sospensioni);
    }

    public function scadenza(): ?Carbon
    {
        $legge = $this->scadenzaDiLegge();

        return $legge && $this->proroga_al?->gt($legge) ? $this->proroga_al : $legge;
    }

    /** Entro quando decide chi riesamina; nel civico il parere del Garante sospende per non più di dieci giorni. */
    public function scadenzaRiesame(): ?Carbon
    {
        if (! $this->riesame_il) {
            return null;
        }
        if ($this->tipo === 'documentale') {
            return TerminiAccesso::dopo($this->riesame_il, $this->garante_chiesto_il ? 50 : 30);
        }
        $sospensioni = [];
        if ($inizio = $this->garante_chiesto_il) {
            $massimo = $inizio->copy()->addDays(10);
            $sospensioni[] = [$inizio, $this->garante_risposto_il?->lt($massimo) ? $this->garante_risposto_il : $massimo];
        }

        return TerminiAccesso::conSospensioni($this->riesame_il, 20, $sospensioni);
    }

    /** La scadenza che conta adesso, se ce n'è una. */
    public function prossimaScadenza(): ?Carbon
    {
        return match (true) {
            (bool) $this->annullata_il => null,
            $this->riesame_il && ! $this->riesame_deciso_il => $this->scadenzaRiesame(),
            ! $this->esito => $this->scadenza(),
            default => null,
        };
    }

    /** "passata", "vicina" oppure null. */
    public function allarme(): ?string
    {
        $s = $this->prossimaScadenza();

        return match (true) {
            ! $s => null,
            $s->lt(today()) => 'passata',
            $s->lte(today()->addDays(self::PREAVVISO)) => 'vicina',
            default => null,
        };
    }

    public function stato(): string
    {
        return match (true) {
            (bool) $this->annullata_il => 'annullata',
            $this->riesame_il && ! $this->riesame_deciso_il => 'riesame',
            (bool) $this->consegnata_il => 'chiusa',
            (bool) $this->esito => 'decisa',
            $this->scadenza() === null => 'attesa',
            // Passati trenta giorni l'accesso documentale si intende respinto (art. 25, c. 4, L. 241/1990).
            $this->scadenza()->lt(today()) => $this->tipo === 'documentale' && ! $this->proroga_al ? 'silenzio' : 'scaduta',
            default => 'aperta',
        };
    }

    /** Una nuova decisione serve solo dopo un riesame o un differimento. */
    public function siPuoDecidere(): bool
    {
        return ! $this->annullata_il && ! $this->consegnata_il && (! $this->esito || $this->esito === 'differita' || $this->riesame_deciso_il);
    }

    public function siPuoConsegnare(): bool
    {
        return ! $this->annullata_il && ! $this->consegnata_il && in_array($this->esito, ['accolta', 'parziale'], true);
    }

    /** Il riesame si può chiedere dopo una decisione o un termine passato senza risposta. */
    public function siPuoRiesaminare(): bool
    {
        return ! $this->annullata_il && ! $this->riesame_il && ($this->esito || in_array($this->stato(), ['silenzio', 'scaduta'], true));
    }

    public function datiPerLog(array $dati): array
    {
        return array_intersect_key($dati, array_flip(['anno', 'numero', 'tipo', 'arrivata_il', 'esito', 'esito_il', 'consegnata_il', 'annullata_il']));
    }
}
