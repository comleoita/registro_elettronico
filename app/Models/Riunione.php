<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Concerns\ConVersioni;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

/** Riunione di un organo collegiale: calendarizzata, convocata, in corso, in firma, terminata (oppure annullata). */
class Riunione extends Model
{
    use ConVersioni, Protocollabile, Tracciabile;

    public const CAMPO_TESTO = 'verbale';

    public const STATI = ['calendarizzata' => 'Calendarizzata', 'convocata' => 'Convocata', 'in_corso' => 'In corso', 'in_firma' => 'In firma', 'terminata' => 'Terminata', 'annullata' => 'Annullata'];

    public const RUOLI = ['presidente' => 'Presidente', 'segretario' => 'Segretario', 'dirigente' => 'Dirigente scolastico', 'dsga' => 'DSGA', 'rappresentante' => 'Rappresentante', 'membro' => 'Membro', 'esterno' => 'Esterno'];

    public const PRESENZE = ['presente' => 'Presente', 'giustificato' => 'Assente giustificato', 'ingiustificato' => 'Assente non giustificato', 'altra_riunione' => 'Assente per altra riunione'];

    public const FIRME = ['codice' => 'Conferma con la password', 'grafica' => 'Firma disegnata', 'presa_visione' => 'Presa visione', 'nessuna' => 'Nessuna firma nel registro'];

    public const FIRMATARI = ['presidenza' => 'Presidente e segretario', 'presenti' => 'Tutti i presenti'];

    public const DOCUMENTI_FIRMA = ['convocazione' => 'Convocazione', 'delibere' => 'Delibere', 'allegati' => 'Allegati'];

    protected $table = 'riunioni';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'calendarizzata', 'avvisa_dirigente' => false, 'integrativo' => false];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'convocazione' => Formattato::class, 'verbale' => Formattato::class, 'convocata_il' => 'datetime', 'terminata_il' => 'datetime', 'live_il' => 'datetime', 'live_fine' => 'datetime', 'documenti_firma' => 'array', 'stampa' => 'array', 'avvisa_dirigente' => 'boolean', 'integrativo' => 'boolean'];
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoRiunione::class);
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    /** Scrutinio della classe e del periodo, se la riunione è di questo tipo e lo scrutinio è già aperto. */
    public function scrutinio(): ?Scrutinio
    {
        return $this->periodo_id ? Scrutinio::firstWhere(['classe_id' => $this->classe_id, 'periodo_id' => $this->periodo_id]) : null;
    }

    /** Seduta a distanza in corso. */
    public function live(): bool
    {
        return $this->stato === 'in_corso' && $this->live_il && ! $this->live_fine;
    }

    /**
     * Documenti da firmare: il verbale e quelli scelti da chi lo chiude.
     *
     * @return array<string, array{0: string, 1: string}> chiave => [nome, indirizzo]
     */
    public function documentiDaFirmare(): array
    {
        $altri = $this->documenti_firma ?? [];
        $d = ['verbale' => ['Verbale', route('riunioni.pdf', [$this, 'verbale'])]];
        if (in_array('convocazione', $altri, true) && $this->convocazione) {
            $d['convocazione'] = ['Convocazione', route('riunioni.pdf', [$this, 'convocazione'])];
        }
        foreach (in_array('delibere', $altri, true) ? $this->delibere : [] as $x) {
            $d["delibera-$x->id"] = ["Delibera n. {$x->numero}: {$x->oggetto}", route('riunioni.delibere.pdf', $x)];
        }
        foreach (in_array('allegati', $altri, true) ? $this->allegati : [] as $x) {
            $d["allegato-$x->id"] = ["Allegato: {$x->nome}", route('allegati.scarica', $x)];
        }

        return $d;
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function partecipanti(): HasMany
    {
        return $this->hasMany(Partecipante::class)->orderByRaw("case ruolo when 'presidente' then 0 when 'segretario' then 1 when 'dirigente' then 2 else 3 end")->orderBy('nome');
    }

    public function punti(): HasMany
    {
        return $this->hasMany(PuntoRiunione::class)->orderBy('ordine')->orderBy('id');
    }

    public function votazioni(): HasMany
    {
        return $this->hasMany(Votazione::class)->orderBy('id');
    }

    public function delibere(): HasMany
    {
        return $this->hasMany(Delibera::class)->orderBy('numero');
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    public function partecipazione(User $u): ?Partecipante
    {
        return $this->partecipanti->firstWhere('user_id', $u->id);
    }

    /** Calendario, convocazione e convocati. */
    public function organizza(User $u): bool
    {
        return $u->gestisceRiunioni() || $this->autore_id === $u->id || $this->conduce($u);
    }

    /** Appello, votazioni, verbale e chiusura: dirigenza, presidente, segretario o coordinatore della classe. */
    public function conduce(User $u): bool
    {
        return $u->dirigenza() || in_array($this->partecipazione($u)?->ruolo, ['presidente', 'segretario'], true) || ($this->classe && $u->coordina($this->classe));
    }

    public function vede(User $u): bool
    {
        return $this->organizza($u) || ($this->partecipazione($u) && $this->stato !== 'calendarizzata');
    }

    /** Il verbale si legge quando è terminato; prima, solo chi lo redige o deve firmarlo. */
    public function vedeVerbale(User $u): bool
    {
        return $this->verbale && ($this->conduce($u) || ($this->stato === 'terminata' && $this->vede($u)) || ($this->stato === 'in_firma' && $this->partecipazione($u)?->deve_firmare));
    }

    public function modificabile(): bool
    {
        return in_array($this->stato, ['calendarizzata', 'convocata'], true);
    }

    public function scopeVisibiliA(Builder $q, User $u): void
    {
        if ($u->gestisceRiunioni()) {
            return;
        }
        $q->where(fn ($w) => $w->where('autore_id', $u->id)
            ->orWhereIn('classe_id', $u->classiCoordinate()->pluck('id'))
            ->orWhereHas('partecipanti', fn ($p) => $p->where('user_id', $u->id)->where(fn ($x) => $x->whereIn('ruolo', ['presidente', 'segretario'])->orWhere('riunioni.stato', '!=', 'calendarizzata'))));
    }

    /** Documenti che l'utente deve ancora firmare. */
    public static function daFirmare(User $u): Collection
    {
        return self::with(['tipo', 'classe', 'partecipanti.firme', 'delibere', 'allegati'])->where('stato', 'in_firma')
            ->whereHas('partecipanti', fn ($q) => $q->where(['user_id' => $u->id, 'deve_firmare' => true])->whereNull('firmata_il'))->orderBy('data')->get();
    }

    public function getSedeRiunioneAttribute(): string
    {
        return implode(', ', array_filter([$this->aula?->nome, $this->luogo])) ?: ($this->collegamento ? 'Riunione a distanza' : 'Luogo da definire');
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['convocazione', 'verbale', 'created_at', 'updated_at']));
    }
}
