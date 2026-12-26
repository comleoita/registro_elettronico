<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Enums\Ruolo;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Incarico o carica elettiva. Danno permessi in più solo il responsabile BES (fascicoli), il responsabile delle riunioni e i permessi Web (sito) e Protocollo. */
class Incarico extends Model
{
    use Tracciabile;

    private const PERSONALE = [Ruolo::Docente, Ruolo::Vicedirigente, Ruolo::Segreteria];

    /** tipo => [nome, ruoli ammessi, riguarda una classe, dura più anni scolastici] */
    public const TIPI = [
        'responsabile_bes' => ['Responsabile BES', [Ruolo::Docente, Ruolo::Vicedirigente], false, false],
        'responsabile_riunioni' => ['Responsabile delle riunioni', [Ruolo::Docente], false, false],
        'web' => ['Web: cura il sito della scuola', [Ruolo::Docente, Ruolo::Segreteria], false, true],
        'protocollo' => ['Protocollo: registra i documenti e cura l\'archivio', [Ruolo::Docente], false, true],
        'rappresentante_genitori' => ['Rappresentante dei genitori della classe', [Ruolo::Genitore], true, false],
        'rappresentante_studenti' => ['Rappresentante degli studenti della classe', [Ruolo::Studente], true, false],
        'rappresentante_istituto' => ['Rappresentante d\'istituto degli studenti', [Ruolo::Studente], false, false],
        'consulta' => ['Consulta provinciale degli studenti', [Ruolo::Studente], false, true],
        'consiglio_istituto' => ['Consiglio di istituto', [...self::PERSONALE, Ruolo::Genitore, Ruolo::Studente], false, true],
        'organo_garanzia' => ['Organo di garanzia', [Ruolo::Genitore, Ruolo::Studente, Ruolo::Docente, Ruolo::Vicedirigente], false, true],
        'rsu' => ['RSU', self::PERSONALE, false, true],
    ];

    /** Rappresentanti previsti in ogni consiglio di classe (art. 5 D.Lgs. 297/1994). */
    public const PREVISTI = ['primo_grado' => ['rappresentante_genitori' => 4], 'secondo_grado' => ['rappresentante_genitori' => 2, 'rappresentante_studenti' => 2]];

    protected $table = 'incarichi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class];
    }

    /** Incarichi che solo la dirigenza può dare o togliere. */
    public const DELLA_DIRIGENZA = ['responsabile_bes', 'web', 'protocollo'];

    public static function nomi(): array
    {
        return array_map(fn ($t) => $t[0], self::TIPI);
    }

    public static function pluriennali(): array
    {
        return array_keys(array_filter(self::TIPI, fn ($t) => $t[3]));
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
