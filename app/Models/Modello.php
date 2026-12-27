<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Models\Concerns\ConVersioni;
use App\Models\Concerns\Tracciabile;
use App\Support\TestoFormattato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modello di documento: quelli generali li modifica il dirigente, quello di un'attività il docente referente. */
class Modello extends Model
{
    use ConVersioni, Tracciabile;

    public const CAMPO_TESTO = 'testo';

    /** Tipo => [nome, segnaposto => spiegazione]. */
    public const TIPI = [
        'attestato' => ['Attestato di attività extrascolastica', ['alunno' => 'Cognome e nome', 'nascita' => 'Luogo e data di nascita', 'classe' => 'Classe', 'attivita' => 'Titolo dell\'attività', 'dal' => 'Inizio', 'al' => 'Fine', 'ore' => 'Ore frequentate', 'ore_totali' => 'Ore svolte', 'percentuale' => 'Frequenza', 'gruppo' => 'Gruppo', 'referente' => 'Docente referente']],
        'convocazione' => ['Convocazione', ['titolo' => 'Titolo della riunione', 'classe' => 'Classe', 'materia' => 'Materia', 'data' => 'Data', 'orario' => 'Orario', 'luogo' => 'Aula o luogo', 'collegamento' => 'Collegamento a distanza', 'odg' => 'Ordine del giorno', 'partecipanti' => 'Elenco dei convocati']],
        'verbale' => ['Verbale', ['titolo' => 'Titolo della riunione', 'classe' => 'Classe', 'materia' => 'Materia', 'data' => 'Data', 'orario' => 'Orario', 'luogo' => 'Aula o luogo', 'odg' => 'Ordine del giorno', 'presenti' => 'Presenti', 'assenti' => 'Assenti', 'presidente' => 'Presidente', 'segretario' => 'Segretario', 'discussione' => 'Discussione dei punti', 'delibere' => 'Delibere e votazioni', 'apertura' => 'Ora di apertura', 'chiusura' => 'Ora di chiusura']],
        'delibera' => ['Delibera', ['numero' => 'Numero', 'oggetto' => 'Oggetto', 'testo' => 'Testo della delibera', 'titolo' => 'Organo o riunione', 'classe' => 'Classe', 'data' => 'Data', 'favorevoli' => 'Favorevoli', 'contrari' => 'Contrari', 'astenuti' => 'Astenuti', 'esito' => 'Esito', 'presidente' => 'Presidente', 'segretario' => 'Segretario']],
        'piano_lavoro' => ['Piano di lavoro annuale', self::CATTEDRA],
        'programma_svolto' => ['Programma svolto', self::CATTEDRA],
        'relazione_finale' => ['Relazione finale', self::CATTEDRA],
        'documento_maggio' => ['Documento del 15 maggio', ['classe' => 'Classe', 'coordinatore' => 'Coordinatore', 'alunni' => 'Numero di studenti', 'consiglio' => 'Elenco di materie e docenti', 'contributi' => 'Contributi dei docenti']],
        'manifesto_elezione' => ['Manifesto delle elezioni', self::ELEZIONE + ['chi_vota' => 'Chi vota, per ogni componente', 'preferenze' => 'Numero di preferenze', 'regolamento' => 'Regolamento o delibera sul voto online']],
        'manifesto_eletti' => ['Manifesto degli eletti', self::ELEZIONE + ['ricorsi' => 'Ultimo giorno per i ricorsi']],
        'verbale_elezione' => ['Verbale delle elezioni', self::ELEZIONE + ['data_scrutinio' => 'Giorno dello scrutinio', 'ora_scrutinio' => 'Ora dello scrutinio', 'commissione' => 'Commissione elettorale', 'controllo' => 'Votanti e schede', 'risultati' => 'Voti ed eletti', 'sorteggi' => 'Sorteggi', 'osservazioni' => 'Osservazioni della commissione', 'regolamento' => 'Regolamento o delibera sul voto online']],
        'decreto_elezione' => ['Decreto di nomina degli eletti', self::ELEZIONE + ['nominativo' => 'Cognome e nome', 'carica' => 'Carica', 'classe' => 'Classe', 'premessa' => 'Motivo della nomina', 'durata' => 'Durata della carica', 'decorrenza' => 'Data di inizio']],
        'decreto_incarico' => ['Decreto di nomina per un incarico', ['nominativo' => 'Cognome e nome', 'incarico' => 'Incarico, con la classe se c\'è', 'classe' => 'Classe', 'decorrenza' => 'Data di inizio', 'durata' => 'Durata dell\'incarico', 'note' => 'Note scritte alla nomina']],
        'manuale_protocollo' => ['Manuale di gestione del protocollo', []],
        'autorizzazione' => ['Autorizzazione per uscite e iniziative', ['alunno' => 'Cognome e nome', 'classe' => 'Classe', 'tipo' => 'Tipo di iniziativa', 'titolo' => 'Titolo', 'data' => 'Data o periodo', 'orario' => 'Orario', 'luogo' => 'Luogo', 'accompagnatori' => 'Accompagnatori', 'costo' => 'Costo indicativo', 'scadenza' => 'Termine per rispondere']],
    ];

    private const ELEZIONE = ['titolo' => 'Titolo dell\'elezione', 'organo' => 'Organo da eleggere', 'periodo' => 'Giorni e orari del voto'];

    private const CATTEDRA = ['docente' => 'Docente', 'materia' => 'Materia', 'classe' => 'Classe', 'alunni' => 'Numero di studenti', 'ore_settimanali' => 'Ore settimanali', 'ore_svolte' => 'Ore firmate nel registro', 'argomenti' => 'Argomenti firmati nel registro'];

    public const COMUNI = ['anno_scolastico' => 'Anno scolastico', 'istituto' => 'Nome della scuola', 'dirigente' => 'Dirigente scolastico', 'oggi' => 'Data di oggi'];

    protected $table = 'modelli';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'di_sistema' => 'boolean'];
    }

    /** Carica i testi forniti con il programma, senza toccare quelli già presenti. */
    public static function installa(array $tipi): void
    {
        foreach ($tipi as $tipo) {
            if (! self::where('tipo', $tipo)->where('di_sistema', true)->exists()) {
                $testo = TestoFormattato::pulisci(file_get_contents(resource_path("modelli/$tipo.html")));
                self::withoutEvents(fn () => self::create(['tipo' => $tipo, 'nome' => self::TIPI[$tipo][0], 'testo' => $testo, 'originale' => $testo, 'di_sistema' => true]));
            }
        }
    }

    public function scopeGenerali(Builder $q, ?string $tipo = null): void
    {
        $q->whereNull('attivita_id')->when($tipo, fn ($w) => $w->where('tipo', $tipo))->orderByDesc('di_sistema')->orderBy('nome');
    }

    public static function predefinito(string $tipo): self
    {
        return self::generali($tipo)->firstOrFail();
    }

    public static function segnaposto(string $tipo): array
    {
        return self::TIPI[$tipo][1] + self::COMUNI;
    }

    public function attivita(): BelongsTo
    {
        return $this->belongsTo(Attivita::class);
    }

    public function inUso(): bool
    {
        return Attivita::where('modello_id', $this->id)->exists() || TipoRiunione::where('modello_convocazione_id', $this->id)->orWhere('modello_verbale_id', $this->id)->exists();
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'originale', 'created_at', 'updated_at'])) + (isset($dati['testo']) ? ['testo' => 'aggiornato'] : []);
    }
}
