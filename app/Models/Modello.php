<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Models\Concerns\ConVersioni;
use App\Models\Concerns\Tracciabile;
use App\Models\Elezioni\Elezione;
use App\Models\Erasmus\Atto;
use App\Models\Fsl\Percorso;
use App\Support\TestoFormattato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/** Modello di documento: quelli generali li modifica il dirigente, quello di un'attività il docente referente. */
class Modello extends Model
{
    use ConVersioni, Tracciabile;

    public const CAMPO_TESTO = 'testo';

    /** Tipo => [nome, segnaposto => spiegazione]. */
    private const MOBILITA = ['numero' => 'Codice del documento', 'progetto' => 'Progetto', 'codice_progetto' => 'Codice del progetto', 'cup' => 'CUP', 'mobilita' => 'Titolo della mobilità', 'tipo' => 'Tipo di mobilità', 'dal' => 'Inizio', 'al' => 'Fine', 'luogo' => 'Città e Paese', 'ospitante' => 'Ente ospitante', 'referente' => 'Docente responsabile', 'obiettivi' => 'Obiettivi e programma'];

    private const PARTECIPANTE = ['nominativo' => 'Cognome e nome', 'nascita' => 'Luogo e data di nascita', 'classe' => 'Classe', 'ruolo' => 'Studente, docente, accompagnatore', 'dati' => 'Tabella con periodo, luogo, ente e tutor', 'risultati' => 'Risultati di apprendimento', 'attivita' => 'Attività e compiti', 'valutazione' => 'Monitoraggio e valutazione', 'riconoscimento' => 'Riconoscimento al rientro', 'tutor' => 'Tutor della scuola', 'tutor_ospitante' => 'Tutor dell\'ente ospitante'];

    public const TIPI = [
        'attestato' => ['Attestato di attività extrascolastica', ['alunno' => 'Cognome e nome', 'nascita' => 'Luogo e data di nascita', 'classe' => 'Classe', 'attivita' => 'Titolo dell\'attività', 'dal' => 'Inizio', 'al' => 'Fine', 'ore' => 'Ore frequentate', 'ore_totali' => 'Ore svolte', 'percentuale' => 'Frequenza', 'gruppo' => 'Gruppo', 'referente' => 'Docente referente']],
        'convocazione' => ['Convocazione', ['titolo' => 'Titolo della riunione', 'classe' => 'Classe', 'materia' => 'Materia', 'data' => 'Data', 'orario' => 'Orario', 'luogo' => 'Aula o luogo', 'collegamento' => 'Collegamento a distanza', 'odg' => 'Ordine del giorno', 'partecipanti' => 'Elenco dei convocati']],
        'verbale' => ['Verbale', ['titolo' => 'Titolo della riunione', 'classe' => 'Classe', 'materia' => 'Materia', 'data' => 'Data', 'orario' => 'Orario', 'luogo' => 'Aula o luogo', 'odg' => 'Ordine del giorno', 'presenti' => 'Presenti', 'assenti' => 'Assenti', 'presidente' => 'Presidente', 'segretario' => 'Segretario', 'discussione' => 'Discussione dei punti', 'delibere' => 'Delibere e votazioni', 'apertura' => 'Ora di apertura', 'chiusura' => 'Ora di chiusura']],
        'delibera' => ['Delibera', ['numero' => 'Numero', 'oggetto' => 'Oggetto', 'testo' => 'Testo della delibera', 'titolo' => 'Organo o riunione', 'classe' => 'Classe', 'data' => 'Data', 'favorevoli' => 'Favorevoli', 'contrari' => 'Contrari', 'astenuti' => 'Astenuti', 'esito' => 'Esito', 'presidente' => 'Presidente', 'segretario' => 'Segretario']],
        'piano_lavoro' => ['Piano di lavoro annuale', self::CATTEDRA],
        'programma_svolto' => ['Programma svolto', self::CATTEDRA],
        'relazione_finale' => ['Relazione finale', self::CATTEDRA],
        'documento_maggio' => ['Documento del 15 maggio', ['classe' => 'Classe', 'coordinatore' => 'Coordinatore', 'alunni' => 'Numero di studenti', 'consiglio' => 'Elenco di materie e docenti', 'contributi' => 'Contributi dei docenti', 'formazione_lavoro' => 'Attività di formazione scuola-lavoro, senza nomi']],
        'manifesto_elezione' => ['Manifesto delle elezioni', self::ELEZIONE + ['chi_vota' => 'Chi vota, per ogni componente', 'preferenze' => 'Numero di preferenze', 'come_si_vota' => 'Voto online, a scuola o entrambi', 'regolamento' => 'Regolamento o delibera sul voto elettronico']],
        'manifesto_eletti' => ['Manifesto degli eletti', self::ELEZIONE + ['ricorsi' => 'Ultimo giorno per i ricorsi']],
        'verbale_elezione' => ['Verbale delle elezioni', self::ELEZIONE + ['data_scrutinio' => 'Giorno dello scrutinio', 'ora_scrutinio' => 'Ora dello scrutinio', 'modo_voto' => 'Online, a scuola o entrambi', 'commissione' => 'Commissione elettorale', 'controllo' => 'Votanti e schede', 'risultati' => 'Voti ed eletti', 'sorteggi' => 'Sorteggi', 'osservazioni' => 'Osservazioni della commissione', 'regolamento' => 'Regolamento o delibera sul voto elettronico']],
        'decreto_elezione' => ['Decreto di nomina degli eletti', self::ELEZIONE + ['nominativo' => 'Cognome e nome', 'carica' => 'Carica', 'classe' => 'Classe', 'premessa' => 'Motivo della nomina', 'durata' => 'Durata della carica', 'decorrenza' => 'Data di inizio']],
        'decreto_incarico' => ['Decreto di nomina per un incarico', ['nominativo' => 'Cognome e nome', 'incarico' => 'Incarico, con la classe se c\'è', 'classe' => 'Classe', 'decorrenza' => 'Data di inizio', 'durata' => 'Durata dell\'incarico', 'note' => 'Note scritte alla nomina']],
        'convenzione_fsl' => ['Convenzione per la formazione scuola-lavoro', ['codice' => 'Codice della convenzione', 'struttura' => 'Struttura ospitante', 'sede' => 'Sede', 'codice_fiscale' => 'Codice fiscale o partita IVA', 'rappresentante' => 'Legale rappresentante', 'referente' => 'Referente della struttura', 'posti' => 'Numero di studenti', 'dal' => 'Inizio', 'al' => 'Fine']],
        'patto_fsl' => ['Patto formativo per la formazione scuola-lavoro', ['codice' => 'Codice del percorso', 'convenzione' => 'Codice della convenzione', 'alunno' => 'Cognome e nome', 'nascita' => 'Luogo e data di nascita', 'classe' => 'Classe', 'dati' => 'Tabella con struttura, periodo, orario, ore e tutor', 'attivita' => 'Attività e obiettivi']],
        'avviso_erasmus' => ['Avviso di selezione Erasmus', ['titolo' => 'Titolo', 'progetto' => 'Progetto', 'codice_progetto' => 'Codice del progetto', 'cup' => 'CUP', 'destinatari' => 'A chi è rivolto', 'posti' => 'Numero di posti', 'scadenza' => 'Ultimo giorno per candidarsi', 'mobilita' => 'Destinazione e date', 'criteri' => 'Tabella di criteri e punteggi', 'reclami' => 'Giorni per i reclami', 'referente' => 'Docente responsabile']],
        'accordo_erasmus' => ['Accordo di apprendimento Erasmus', self::MOBILITA + self::PARTECIPANTE],
        'contratto_erasmus' => ['Contratto formativo per lo studio all\'estero', self::MOBILITA + self::PARTECIPANTE],
        'programma_erasmus' => ['Programma di una mobilità di gruppo', self::MOBILITA + ['partecipanti' => 'Elenco dei partecipanti', 'accompagnatori' => 'Elenco degli accompagnatori']],
        'risultati_erasmus' => ['Certificato dei risultati di apprendimento Erasmus', self::MOBILITA + self::PARTECIPANTE],
        'attestato_erasmus' => ['Attestato di partecipazione Erasmus', self::MOBILITA + self::PARTECIPANTE],
        'incarico_erasmus' => ['Lettera di incarico Erasmus', self::MOBILITA + self::PARTECIPANTE],
        'certificato_iscrizione' => ['Certificato di iscrizione', self::PERSONA + self::CLASSE],
        'certificato_frequenza' => ['Certificato di iscrizione e frequenza', self::PERSONA + self::CLASSE + ['frequenza' => '"frequenta" oppure "ha frequentato"', 'periodo' => 'Periodo di frequenza']],
        'certificato_esito' => ['Certificato con voti e risultato finale', self::PERSONA + self::CLASSE + ['iscritto' => '"iscritto" o "iscritta"', 'voti' => 'Tabella dei voti finali', 'esito' => 'Risultato dello scrutinio finale', 'credito' => 'Credito scolastico']],
        'certificato_esame' => ['Certificato di superamento dell\'esame di Stato', self::PERSONA + ['anno' => 'Anno scolastico dell\'esame', 'esame' => 'Nome dell\'esame', 'corso' => 'Percorso di studi', 'voto' => 'Punteggio, con la lode', 'dettagli' => 'Commissione, data e numero del diploma']],
        'certificato_sostitutivo' => ['Certificato sostitutivo del diploma del primo ciclo', self::PERSONA + ['anno' => 'Anno scolastico dell\'esame', 'voto' => 'Votazione', 'diploma' => 'Numero del diploma']],
        'certificato_servizio' => ['Certificato di servizio', self::PERSONA + ['servizi' => 'Elenco dei periodi di servizio']],
        'certificato_altro' => ['Altro certificato', self::PERSONA],
        'lettera_credenziali' => ['Lettera con le credenziali', ['nominativo' => 'Cognome e nome', 'ruolo' => 'Studente o genitore', 'studenti' => 'Studente e classe, o tutti i figli', 'credenziali' => 'Tabella con indirizzo, nome utente, password e, se il collegamento è attivo, account Google', 'google' => 'Account Google, se il collegamento è attivo', 'indirizzo' => 'Indirizzo del registro', 'utente' => 'Nome utente', 'password' => 'Password provvisoria']],
        'manuale_protocollo' => ['Manuale di gestione del protocollo', []],
        'autorizzazione' => ['Autorizzazione per uscite e iniziative', ['alunno' => 'Cognome e nome', 'classe' => 'Classe', 'tipo' => 'Tipo di iniziativa', 'titolo' => 'Titolo', 'data' => 'Data o periodo', 'orario' => 'Orario', 'luogo' => 'Luogo', 'accompagnatori' => 'Accompagnatori', 'costo' => 'Costo indicativo', 'scadenza' => 'Termine per rispondere']],
    ];

    private const PERSONA = ['persona' => 'Nome, nascita e codice fiscale'];

    private const CLASSE = ['iscrizione' => '"è iscritto" oppure "è stato iscritto"', 'anno' => 'Anno scolastico', 'classe' => 'Classe', 'corso' => 'Ordine di scuola e indirizzo'];

    private const ELEZIONE = ['titolo' => 'Titolo dell\'elezione', 'organo' => 'Organo da eleggere', 'periodo' => 'Giorni e orari del voto'];

    private const CATTEDRA = ['docente' => 'Docente', 'materia' => 'Materia', 'classe' => 'Classe', 'alunni' => 'Numero di studenti', 'ore_settimanali' => 'Ore settimanali', 'ore_svolte' => 'Ore firmate nel registro', 'argomenti' => 'Argomenti firmati nel registro'];

    public const COMUNI = ['anno_scolastico' => 'Anno scolastico', 'istituto' => 'Nome della scuola', 'dirigente' => 'Dirigente scolastico', 'oggi' => 'Data di oggi'];

    protected $table = 'modelli';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'di_sistema' => 'boolean', 'principale' => 'boolean'];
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
        $q->whereNull('attivita_id')->when($tipo, fn ($w) => $w->where('tipo', $tipo))->orderByDesc('principale')->orderByDesc('di_sistema')->orderBy('nome');
    }

    public static function predefinito(string $tipo): self
    {
        return self::generali($tipo)->firstOrFail();
    }

    /** Il modello indicato, se vale per questo tipo di documento; altrimenti quello principale. */
    public static function scelto(string $tipo, int|string|null $id): self
    {
        return ($id ? self::generali($tipo)->find((int) $id) : null) ?? self::predefinito($tipo);
    }

    /** @return list<mixed> regola per il campo con cui si sceglie il modello */
    public static function regola(string $tipo): array
    {
        return ['nullable', 'integer', Rule::exists('modelli', 'id')->where('tipo', $tipo)->whereNull('attivita_id')];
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
        return Attivita::where('modello_id', $this->id)->exists() || TipoRiunione::where('modello_convocazione_id', $this->id)->orWhere('modello_verbale_id', $this->id)->exists()
            || Delibera::where('modello_id', $this->id)->exists() || Incarico::where('modello_id', $this->id)->exists() || Percorso::where('modello_id', $this->id)->exists() || Atto::where('modello_id', $this->id)->exists()
            || ConsegnaCredenziali::where('modello_id', $this->id)->where('stato', 'in_coda')->exists() || Elezione::where("modelli->{$this->tipo}", $this->id)->exists();
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'originale', 'created_at', 'updated_at'])) + (isset($dati['testo']) ? ['testo' => 'aggiornato'] : []);
    }
}
