<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Models\Concerns\Tracciabile;
use App\Models\Protocollo\Regola;
use App\Support\Campi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Tipo di richiesta online, costruito dalla scuola oppure fornito con il programma e collegato al registro. */
class Modulo extends Model
{
    use Tracciabile;

    public const INVIA = ['genitori' => 'Genitori', 'maggiorenni' => 'Studenti maggiorenni', 'studenti' => 'Tutti gli studenti', 'docenti' => 'Docenti', 'coordinatori' => 'Coordinatori, per la propria classe'];

    public const GESTISCE = ['dirigenza' => 'Dirigenza', 'segreteria' => 'Segreteria', 'coordinatore' => 'Coordinatore della classe', 'docenti' => 'Docenti della classe'];

    /** Tipi che riguardano l'orario di uno studente e compaiono nel registro di classe. */
    public const ORARIO = ['uscita', 'entrata', 'deroga'];

    /** Richieste dei docenti: se accolte creano l'assenza e le ore da coprire. */
    public const PERSONALE = ['ferie', 'permesso', 'gita', 'scambio'];

    public const EVACUAZIONE = 'evacuazione';

    protected $table = 'moduli';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['istruzioni' => Formattato::class, 'invia' => 'array', 'gestisce' => 'array', 'campi' => 'array', 'regole' => 'array', 'allegati_obbligatori' => 'boolean', 'unica' => 'boolean', 'pratica' => 'boolean', 'attivo' => 'boolean'];
    }

    /** Aggiunge i tipi pronti mancanti, senza toccare quelli già presenti. */
    public static function installa(): void
    {
        $campo = fn (string $id, string $tipo, string $etichetta, bool $obbligatorio = true, array $altro = []) => $altro + ['id' => $id, 'tipo' => $tipo, 'etichetta' => $etichetta, 'obbligatorio' => $obbligatorio, 'opzioni' => [], 'registro' => false, 'fisso' => false];
        $famiglia = ['invia' => ['genitori', 'maggiorenni'], 'gestisce' => ['dirigenza', 'segreteria', 'coordinatore']];
        $docente = ['invia' => ['docenti'], 'gestisce' => ['dirigenza']];
        $fisso = ['fisso' => true];
        $tipi = [
            'uscita' => $famiglia + ['nome' => 'Uscita anticipata', 'istruzioni' => '<p>Per uscire prima della fine delle lezioni in un solo giorno. Se la richiesta è accolta, il docente la trova nel registro e l\'uscita risulta già giustificata.</p>',
                'campi' => [$campo('motivo', 'testo', 'Motivo'), $campo('ritiro', 'testo', 'Chi viene a prendere lo studente', false, ['registro' => true])]],
            'entrata' => $famiglia + ['nome' => 'Entrata posticipata', 'istruzioni' => '<p>Per entrare dopo l\'inizio delle lezioni in un solo giorno. Se la richiesta è accolta, il ritardo risulta già giustificato.</p>', 'campi' => [$campo('motivo', 'testo', 'Motivo')]],
            'deroga' => ['invia' => ['genitori', 'maggiorenni'], 'gestisce' => ['dirigenza', 'segreteria'], 'nome' => 'Deroga permanente d\'orario', 'istruzioni' => '<p>Per entrare più tardi o uscire prima in modo stabile, per esempio per gli orari dei trasporti.</p>',
                'campi' => [$campo('motivo', 'area', 'Motivo'), $campo('impegno', 'dichiarazione', 'Dichiaro che i dati indicati sono veri e mi impegno a comunicare ogni variazione.')], 'allegati_richiesti' => 'Documenti utili, per esempio l\'orario dei mezzi pubblici'],
            'generica' => ['invia' => ['genitori', 'maggiorenni', 'docenti'], 'gestisce' => ['dirigenza', 'segreteria'], 'nome' => 'Richiesta generica', 'istruzioni' => '<p>Per le richieste che non hanno un modulo dedicato.</p>', 'campi' => [$campo('oggetto', 'testo', 'Oggetto'), $campo('testo', 'area', 'Richiesta')]],
            'ferie' => $docente + ['nome' => 'Richiesta di ferie', 'istruzioni' => '<p>Se la richiesta è accolta risulti assente nel periodo indicato e le tue ore vanno fra quelle da coprire.</p>', 'campi' => [$campo('note', 'area', 'Note', false)]],
            'permesso' => $docente + ['nome' => 'Richiesta di permesso', 'istruzioni' => '<p>Per uno o più giorni, oppure solo per alcune ore. Se la richiesta è accolta le tue ore vanno fra quelle da coprire.</p>',
                'campi' => [$campo('tipo', 'scelta', 'Tipo di permesso', true, ['opzioni' => ['Permesso breve, da recuperare', 'Motivi personali o familiari', 'Formazione o aggiornamento', 'Altro']]), $campo('note', 'area', 'Note', false)], 'allegati_richiesti' => 'Eventuali documenti'],
            'gita' => $docente + ['nome' => 'Richiesta gita', 'istruzioni' => '<p>Una sola pratica: descrivi l\'uscita, chiedi l\'approvazione e, quando arriva, avvia la raccolta delle adesioni delle famiglie.</p>',
                'campi' => [$campo('meta', 'testo', 'Destinazione'), $campo('programma', 'area', 'Programma', false)]],
            'scambio' => $docente + ['nome' => 'Richiesta di scambio orario', 'istruzioni' => '<p>Cedi una tua ora a un collega libero e, se vuoi, ne prendi una sua. Se la richiesta è accolta le ore risultano già coperte.</p>',
                'campi' => [$campo('motivo', 'testo', 'Motivo', false), $campo('accordo', 'dichiarazione', 'Dichiaro che il collega è d\'accordo.')]],
            self::EVACUAZIONE => ['invia' => ['docenti', 'coordinatori'], 'gestisce' => ['dirigenza', 'segreteria'], 'pratica' => false, 'nome' => 'Verbale di prova di evacuazione', 'istruzioni' => '<p>Lo compila il docente in servizio nella classe, appena raggiunto il punto di raccolta.</p>', 'campi' => [
                $campo('allarme', 'ora', 'Ora dell\'allarme', true, $fisso), $campo('arrivo', 'ora', 'Arrivo al punto di raccolta', true, $fisso), $campo('punto', 'testo', 'Punto di raccolta', true, $fisso),
                $campo('presenti', 'numero', 'Studenti presenti', true, $fisso), $campo('dispersi', 'numero', 'Dispersi', true, $fisso), $campo('feriti', 'numero', 'Feriti', true, $fisso),
                $campo('nominativi', 'area', 'Nomi di dispersi e feriti', false, $fisso), $campo('osservazioni', 'area', 'Osservazioni', false)]],
        ];
        foreach ($tipi as $codice => $dati) {
            self::withoutEvents(fn () => self::firstOrCreate(['codice' => $codice], $dati));
        }
    }

    public function richieste(): HasMany
    {
        return $this->hasMany(Richiesta::class);
    }

    public function scopeAttivi(Builder $q): void
    {
        $q->where('attivo', true)->orderBy('nome');
    }

    public function orario(): bool
    {
        return in_array($this->codice, self::ORARIO, true);
    }

    public const DOCENTI = ['nessuno' => 'Nessun docente', 'coordinatore' => 'Solo il coordinatore', 'ore' => 'I docenti delle ore perse, compreso chi fa supplenza', 'consiglio' => 'Tutti i docenti del consiglio di classe'];

    /**
     * Regole di entrate e uscite, decise dal dirigente. Quelle permanenti passano sempre da protocollo e ufficio dirigenza.
     *
     * @return array{protocolla: bool, ufficio: bool, docenti: string, preavviso: int, unita: string}
     */
    public function regoleOrario(): array
    {
        $sempre = $this->codice === 'deroga' ? ['protocolla' => true, 'ufficio' => true] : [];

        return $sempre + ($this->regole ?? []) + ['protocolla' => Regola::per('richiesta_famiglia')->modo === 'automatico', 'ufficio' => false, 'docenti' => 'nessuno', 'preavviso' => 0, 'unita' => 'giorni'];
    }

    /** Regole in parole, per chi compila il modulo. */
    public function regoleTesto(): string
    {
        $r = $this->regoleOrario();
        $chi = array_filter([$r['ufficio'] ? 'l\'ufficio dirigenza' : null, ['coordinatore' => 'il coordinatore della classe', 'ore' => 'i docenti delle ore perse', 'consiglio' => 'tutti i docenti della classe'][$r['docenti']] ?? null]);
        $n = $r['preavviso'];

        return trim(($n ? 'Va inviata almeno '.($r['unita'] === 'ore' ? ($n === 1 ? 'un\'ora' : "$n ore").' prima' : ($n === 1 ? 'il giorno prima' : "$n giorni prima")).'. ' : '').($chi ? 'La devono approvare '.implode(' e ', $chi).'.' : ''));
    }

    public function personale(): bool
    {
        return in_array($this->codice, self::PERSONALE, true);
    }

    public function evacuazione(): bool
    {
        return $this->codice === self::EVACUAZIONE;
    }

    /** Studenti per cui l'utente può inviare il modulo: i figli per un genitore, sé stesso per uno studente. */
    public function studentiDi(User $u): Collection
    {
        if (! $u->famiglia()) {
            return collect();
        }

        return $u->alunniSeguiti()->filter(function (Alunno $a) use ($u) {
            $i = $a->iscrizioneCorrente;
            if (! $i || ($i->al && $i->al < today())) {
                return false;
            }

            return $u->genitore ? in_array('genitori', $this->invia, true) && $a->rappresentatoDa($u)
                : in_array('studenti', $this->invia, true) || (in_array('maggiorenni', $this->invia, true) && $a->maggiorenne());
        })->values();
    }

    /** Classi per cui un docente può inviare il modulo. */
    public function classiDi(User $u): Collection
    {
        if (! $u->insegnante() || ($this->personale() && $this->codice !== 'gita')) {
            return collect();
        }
        $docenti = in_array('docenti', $this->invia, true);
        if (! $docenti) {
            return in_array('coordinatori', $this->invia, true) ? $u->classiCoordinate() : collect();
        }

        return Classe::correnti()->get()->filter(fn ($c) => $u->insegnaIn($c) || $u->coordina($c) || ($this->evacuazione() && $u->supplenteOrario($c, today())))->values();
    }

    /** Il coordinatore scrive sempre per una classe; il docente può farlo anche solo per sé. */
    public function classeObbligatoria(): bool
    {
        return $this->evacuazione() || ! in_array('docenti', $this->invia, true);
    }

    public function inviabileDa(User $u): bool
    {
        return $this->attivo && ($this->studentiDi($u)->isNotEmpty() || ($u->insegnante() && in_array('docenti', $this->invia, true) && ! $this->evacuazione()) || $this->classiDi($u)->isNotEmpty());
    }

    public function numeroCampi(): int
    {
        return count(Campi::normalizza($this->campi));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['istruzioni', 'campi', 'created_at', 'updated_at'])) + (isset($dati['campi']) ? ['campi' => 'aggiornati'] : []);
    }
}
