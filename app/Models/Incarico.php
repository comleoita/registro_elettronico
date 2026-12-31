<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Enums\Ruolo;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\Elezioni\Nomina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Incarico o carica elettiva. Danno permessi in più solo il responsabile BES (fascicoli), il responsabile delle riunioni, i referenti FSL e i permessi Web (sito), Protocollo, Magazzino e inventario, Mensa, Scioperi. */
class Incarico extends Model
{
    use Protocollabile, Tracciabile;

    private const PERSONALE = [Ruolo::Docente, Ruolo::Vicedirigente, ...Ruolo::ATA];

    /** tipo => [nome, ruoli ammessi, riguarda una classe, dura più anni scolastici] */
    public const TIPI = [
        'responsabile_bes' => ['Responsabile BES', [Ruolo::Docente, Ruolo::Vicedirigente], false, false],
        'responsabile_riunioni' => ['Responsabile delle riunioni', [Ruolo::Docente], false, false],
        'fsl_istituto' => ['Referente FSL di istituto', [Ruolo::Docente, Ruolo::Vicedirigente], false, false],
        'fsl_classe' => ['Referente FSL di classe', [Ruolo::Docente, Ruolo::Vicedirigente], true, false],
        'web' => ['Web: cura il sito della scuola', [Ruolo::Docente, ...Ruolo::UFFICIO], false, true],
        'protocollo' => ['Protocollo: registra i documenti e cura l\'archivio', [Ruolo::Docente], false, true],
        'erasmus' => ['Referente Erasmus ed eTwinning', [Ruolo::Docente, Ruolo::Vicedirigente], false, true],
        'magazzino' => ['Magazzino: cura il materiale e i beni della scuola', [Ruolo::Docente, Ruolo::Ata], false, true],
        'mensa' => ['Mensa: cura il servizio di refezione', [Ruolo::Docente, Ruolo::Ata], false, true],
        'scioperi' => ['Scioperi: vede chi aderisce e prepara la giornata', [Ruolo::Vicedirigente, Ruolo::Docente, ...Ruolo::UFFICIO], false, true],
        'sostituto_consegnatario' => ['Sostituto del DSGA', [Ruolo::Segreteria, Ruolo::Ata], false, true],
        'sub_consegnatario' => ['Sub-consegnatario dei beni di un plesso', self::PERSONALE, false, true],
        'rappresentante_genitori' => ['Rappresentante dei genitori della classe', [Ruolo::Genitore], true, false],
        'rappresentante_studenti' => ['Rappresentante degli studenti della classe', [Ruolo::Studente], true, false],
        'rappresentante_istituto' => ['Rappresentante d\'istituto degli studenti', [Ruolo::Studente], false, false],
        'consulta' => ['Consulta provinciale degli studenti', [Ruolo::Studente], false, true],
        'consiglio_istituto' => ['Consiglio di istituto', [...self::PERSONALE, Ruolo::Genitore, Ruolo::Studente], false, true],
        'organo_garanzia' => ['Organo di garanzia', [Ruolo::Genitore, Ruolo::Studente, Ruolo::Docente, Ruolo::Vicedirigente], false, true],
        'rsu' => ['RSU', self::PERSONALE, false, true],
        // Il nome lo scrive la scuola, per esempio "Referente per il teatro". Non dà permessi.
        'altro' => ['Altro', [...self::PERSONALE, Ruolo::Genitore, Ruolo::Studente], false, false],
    ];

    /** Rappresentanti previsti in ogni consiglio di classe (art. 5 D.Lgs. 297/1994). */
    public const PREVISTI = ['primo_grado' => ['rappresentante_genitori' => 4], 'secondo_grado' => ['rappresentante_genitori' => 2, 'rappresentante_studenti' => 2]];

    protected $table = 'incarichi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'decreto_il' => 'datetime', 'inviato_il' => 'datetime'];
    }

    /** Incarichi che solo la dirigenza può dare o togliere. */
    public const DELLA_DIRIGENZA = ['responsabile_bes', 'web', 'protocollo', 'magazzino', 'erasmus', 'mensa', 'sostituto_consegnatario', 'sub_consegnatario', 'fsl_istituto', 'fsl_classe'];

    /** Incarichi che dà o toglie solo il dirigente: mostrano chi aderisce a uno sciopero. */
    public const DEL_DIRIGENTE = ['scioperi'];

    /** Vero se l'utente può dare, cambiare o togliere un incarico di questo tipo. */
    public static function puoDare(User $u, string $tipo): bool
    {
        return $u->dirigente() || (! in_array($tipo, self::DEL_DIRIGENTE, true) && ($u->dirigenza() || ! in_array($tipo, self::DELLA_DIRIGENZA, true)));
    }

    public static function nomi(): array
    {
        return array_map(fn ($t) => $t[0], self::TIPI);
    }

    public static function pluriennali(): array
    {
        return array_keys(array_filter(self::TIPI, fn ($t) => $t[3]));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['decreto', 'created_at', 'updated_at']));
    }

    public function getNomeAttribute(): string
    {
        return $this->titolo ?: self::TIPI[$this->tipo][0];
    }

    /** Eletto con le votazioni del registro: il decreto è quello delle elezioni. */
    public function nomina(): BelongsTo
    {
        return $this->belongsTo(Nomina::class);
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** In carica oggi; gli incarichi annuali decadono con il cambio di anno scolastico. */
    public function scopeAttivi(Builder $q): void
    {
        $oggi = today()->format('Y-m-d');
        $q->where('incarichi.dal', '<=', $oggi)->where(fn ($w) => $w->whereNull('incarichi.al')->orWhere('incarichi.al', '>=', $oggi))
            ->where(fn ($w) => $w->whereIn('incarichi.tipo', self::pluriennali())->orWhere('incarichi.anno_scolastico_id', anno_corrente()?->id));
    }

    public function attivo(): bool
    {
        $oggi = today();

        return $this->dal <= $oggi && (! $this->al || $this->al >= $oggi) && (in_array($this->tipo, self::pluriennali(), true) || $this->anno_scolastico_id === anno_corrente()?->id);
    }
}
