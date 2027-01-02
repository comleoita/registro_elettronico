<?php

namespace App\Support;

use App\Models\Attivita;
use App\Models\Circolare;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Tentativo;
use App\Models\ElencoLibri;
use App\Models\Elezioni\Elezione;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Mobilita;
use App\Models\Fsl\Percorso;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\Magazzino\BeneAffidato;
use App\Models\Magazzino\RichiestaMateriale;
use App\Models\Mensa\Dieta;
use App\Models\OrarioLezione;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Protocollo\Registrazione;
use App\Models\Scrutinio;
use App\Models\Sito\Contatto;
use App\Models\Sito\Minisito;
use App\Models\SupplenzaOraria;
use App\Services\CaselleInArrivo;
use App\Services\CircolariDaFirmare;
use App\Services\Posta;
use App\Services\Sito;
use FirmaTessera\Modelli\Firma;

/**
 * Parti del registro che la dirigenza attiva o disattiva una per una. Disattivare nasconde e ferma, non cancella nulla:
 * riattivando si ritrova tutto. Chi non ha mai scelto le ha tutte attive, tranne quelle in IN_SVILUPPO e A_RICHIESTA.
 */
class ModuliRegistro
{
    /** Codice => nome, icona, che cosa fa. */
    public const TUTTI = [
        'registro' => ['Registro elettronico', 'registro', 'Firme, presenze, voti, agenda, note, colloqui, scrutini e documenti didattici.'],
        'orario' => ['Orario', 'orario', 'Orario delle lezioni: generazione automatica, consultazione e stampe.'],
        'sostituzioni' => ['Sostituzioni', 'assenze', 'Ore a disposizione, copertura dei docenti assenti e foglio da esporre.'],
        'aule' => ['CAD e disposizione aule', 'aule', 'Disegno della scuola, ricerca delle aule, planimetrie, disposizione delle classi e aule per materia (DADA).'],
        'protocollo' => ['Protocollo e gestione documentale', 'protocollo', 'Numeri di protocollo, fascicoli, posta in arrivo, albo online e amministrazione trasparente.'],
        'sidi' => ['Scambio con il SIDI', 'accessi', 'File da scaricare e caricare sul portale del Ministero: anagrafe, frequenze, scrutini ed esiti.'],
        'firma' => ['Firma digitale', 'firma', 'Firma con la tessera o con un altro programma, anche di molti documenti insieme: documenti protocollati, se c\'è il protocollo, e convenzioni della scuola-lavoro.'],
        'corsi' => ['Classe virtuale', 'aula-virtuale', 'Corsi delle classi con lezioni, compiti, quiz e commenti.'],
        'libri' => ['Libri di testo', 'libri', 'Adozioni, tetti di spesa ed elenchi per le famiglie, i verbali e il sito.'],
        'fsl' => ['Scuola-lavoro (ex PCTO)', 'scuola-lavoro', 'Ore degli studenti, percorsi in azienda, strutture e convenzioni.'],
        'erasmus' => ['Erasmus ed eTwinning', 'erasmus', 'Progetti europei, selezioni, mobilità di studenti e personale, documenti, conti e certificati di qualità.'],
        'mensa' => ['Mensa', 'mensa', 'Iscritti al servizio, presenze a pasto, diete speciali, menu, foglio per la cucina e conteggio dei pasti.'],
        'scioperi' => ['Gestione scioperi', 'consultazioni', 'Scadenze, risposte del personale, previsione per classe, foglio delle firme, avvisi alle famiglie e dati finali.'],
        'sito' => ['Sito web', 'sito', 'Sito pubblico della scuola e minisiti.'],
        'elezioni' => ['Elezioni', 'elezioni', 'Voto per gli organi collegiali, online e al seggio.'],
        'magazzino' => ['Magazzino e inventario', 'materiali', 'Materiale di consumo, richieste del personale, beni affidati, etichette e inventario della scuola.'],
    ];

    /** Moduli non ancora affidabili: partono disattivi e chi li attiva vede un avviso. */
    public const IN_SVILUPPO = ['firma'];

    /** Moduli che non tutte le scuole usano, o che da soli non bastano: partono spenti ovunque, anche nell'installazione. */
    public const A_RICHIESTA = ['mensa', 'protocollo'];

    public const AVVISO = 'Attenzione: il modulo è ancora in sviluppo.';

    /** Che cosa manca al protocollo per essere a norma: si legge prima di attivarlo. */
    public const AVVISO_PROTOCOLLO = [
        'Attenzione: da solo questo modulo non è a norma.',
        'I documenti protocollati e il registro giornaliero vanno conservati nel tempo secondo le regole di AgID (Codice dell\'amministrazione digitale, art. 34 e 44). Il registro prepara i file, ma non è un sistema di conservazione. La scuola deve affidarsi a una struttura esterna con i requisiti AgID, per esempio una di quelle iscritte fra i servizi di conservazione del Cloud Marketplace.',
    ];

    /** Moduli che funzionano solo insieme a un altro. */
    public const RICHIEDE = ['sostituzioni' => 'orario', 'corsi' => 'registro'];

    /** Moduli che servono solo ad alcuni ordini di scuola: dove non ci sono, non si possono attivare. */
    public const ORDINI = ['fsl' => ['secondo_grado']];

    /** Incarichi che hanno senso solo con il loro modulo. */
    private const INCARICHI = ['protocollo' => ['protocollo'], 'sito' => ['web'], 'fsl' => ['fsl_istituto', 'fsl_classe'], 'erasmus' => ['erasmus'], 'mensa' => ['mensa'], 'scioperi' => ['scioperi'], 'magazzino' => ['magazzino', 'sub_consegnatario']];

    public static function acceso(string $modulo): bool
    {
        return impostazione("modulo_$modulo", in_array($modulo, [...self::IN_SVILUPPO, ...self::A_RICHIESTA], true) ? '0' : '1') === '1' && self::adatto($modulo) && ! self::manca($modulo);
    }

    /** Falso se la scuola non ha gli ordini a cui serve: la scuola-lavoro in un istituto comprensivo. */
    public static function adatto(string $modulo): bool
    {
        $ordini = self::ORDINI[$modulo] ?? null;

        return ! $ordini || (bool) array_intersect($ordini, TipoScuola::presenti());
    }

    /** Avviso da leggere prima di attivare: titolo e spiegazione. @return array{string, string}|null */
    public static function avviso(string $modulo): ?array
    {
        return match (true) {
            in_array($modulo, self::IN_SVILUPPO, true) => [self::AVVISO, 'Può contenere errori e problemi di sicurezza: provalo solo con dati inventati.'],
            $modulo === 'protocollo' => self::AVVISO_PROTOCOLLO,
            default => null,
        };
    }

    /** Nome del modulo disattivo senza il quale questo non può funzionare. */
    public static function manca(string $modulo): ?string
    {
        $altro = self::RICHIEDE[$modulo] ?? null;

        return $altro && ! self::acceso($altro) ? self::TUTTI[$altro][0] : null;
    }

    /** Prima scelta, durante l'installazione: gli altri restano disattivi. @param list<string> $scelti */
    public static function scegli(array $scelti): void
    {
        $scelti = self::completa($scelti);
        foreach (array_keys(self::TUTTI) as $m) {
            Impostazione::scrivi("modulo_$m", in_array($m, $scelti, true) ? '1' : '0');
        }
    }

    /** I moduli scelti più quelli di cui hanno bisogno. @return list<string> */
    public static function completa(array $scelti): array
    {
        foreach ($scelti as $m) {
            $scelti[] = self::RICHIEDE[$m] ?? $m;
        }

        return array_values(array_intersect(array_keys(self::TUTTI), $scelti));
    }

    /** Scelta di partenza di una scuola nuova. @param list<string> $ordini @return list<string> */
    public static function predefiniti(array $ordini = ['secondo_grado']): array
    {
        return array_values(array_diff(array_keys(self::TUTTI), self::superflui($ordini), self::IN_SVILUPPO, self::A_RICHIESTA));
    }

    /** Moduli che non servono a una scuola con questi ordini. @param list<string> $ordini @return list<string> */
    public static function superflui(array $ordini): array
    {
        return array_keys(array_filter(self::ORDINI, fn ($o) => ! array_intersect($o, $ordini)));
    }

    /** @return list<string> */
    public static function accesi(): array
    {
        return array_values(array_filter(array_keys(self::TUTTI), self::acceso(...)));
    }

    /** @return list<string> */
    public static function incarichiSpenti(): array
    {
        return array_merge(...array_values(array_filter(self::INCARICHI, fn ($m) => ! self::acceso($m), ARRAY_FILTER_USE_KEY)));
    }

    public static function imposta(string $modulo, bool $si): void
    {
        Impostazione::scrivi("modulo_$modulo", $si ? '1' : '0');
        LogAttivita::scrivi('sicurezza', null, ['evento' => 'modulo '.($si ? 'attivato' : 'disattivato').': '.self::TUTTI[$modulo][0]]);
    }

    /** Motivo per cui ora non si può disattivare. */
    public static function blocco(string $modulo): ?string
    {
        if ($modulo === 'elezioni' && ($e = Elezione::whereIn('stato', ['indetta', 'scrutinata'])->first())) {
            return "Non si può disattivare: \"{$e->titolo}\" è in corso. Prima va conclusa o annullata.";
        }

        return null;
    }

    /** Che cosa succede disattivando, con i numeri di questa scuola. @return list<string> */
    public static function conseguenze(string $modulo): array
    {
        $q = fn (int $n, string $uno, string $molti) => $n === 1 ? "1 $uno" : "$n $molti";

        return match ($modulo) {
            'registro' => array_values(array_filter([
                'La scuola deve comunque usare un registro online (D.L. 95/2012, art. 7): disattiva questo solo se ne usate un altro.',
                'Docenti e famiglie non vedono più firme, presenze, voti, agenda, colloqui, scrutini e documenti didattici.',
                self::acceso('corsi') ? 'Si disattiva anche la Classe virtuale, che usa classi, agenda e voti del registro.' : null,
                ($n = Scrutinio::where('stato', 'aperto')->count()) ? $q($n, 'scrutinio è aperto', 'scrutini sono aperti').': conviene chiuderli prima.' : null,
                'Anagrafiche, circolari, riunioni, moduli e certificati restano.',
            ])),
            'orario' => array_values(array_filter([
                'L\'orario non si consulta più, nemmeno dal sito e dall\'app, e non si può generare.',
                self::acceso('sostituzioni') ? 'Si disattivano anche le Sostituzioni, che partono dall\'orario.' : null,
                self::acceso('aule') ? 'Le aule dedicate alle materie (DADA) non si usano: servono all\'orario.' : null,
                OrarioLezione::exists() ? 'Il registro di classe continua a proporre le ore dell\'ultimo orario pubblicato.' : null,
            ])),
            'sostituzioni' => array_values(array_filter([
                'Le ore dei docenti assenti non si coprono più da qui e il foglio da esporre non si stampa.',
                'Si possono ancora registrare assenze e supplenze su cattedra.',
                ($n = SupplenzaOraria::whereDate('data', '>=', today())->count()) ? $q($n, 'sostituzione già assegnata non si vedrà', 'sostituzioni già assegnate non si vedranno').' più nella pagina dei docenti.' : null,
            ])),
            'aule' => array_values(array_filter([
                'Disegno, planimetrie, ricerca e disposizione delle classi non sono più disponibili, nemmeno sul sito. I disegni e le regole si conservano.',
                'Le aule restano in anagrafica e ogni classe tiene la sua.',
                self::acceso('orario') ? 'I nuovi orari non usano più le aule dedicate alle materie (DADA). Quello pubblicato non cambia.' : null,
            ])),
            'protocollo' => array_values(array_filter([
                'La scuola deve comunque avere un protocollo informatico (D.P.R. 445/2000): disattiva questo solo se ne usate un altro.',
                'Circolari, pagelle, verbali e gli altri documenti nuovi non prendono più il numero né il timbro.',
                self::acceso('firma') ? 'Ai documenti della scuola non si chiede più la firma digitale. Il modulo resta acceso per le convenzioni della scuola-lavoro e per le firme già chieste.' : null,
                CircolariDaFirmare::attiva() ? 'Le circolari nuove si pubblicano subito, senza passare dalla firma del dirigente.' : null,
                ($n = Registrazione::count()) ? 'I documenti già protocollati ('.$n.') restano nell\'archivio, con numero e timbro. Per consultare il registro va riacceso il modulo.' : null,
                ($n = Attesa::aperte()->count()) ? $q($n, 'documento aspetta', 'documenti aspettano').' ancora il numero: conviene darlo prima.' : null,
                array_filter(array_keys(Posta::CASELLE), app(CaselleInArrivo::class)->attiva(...)) ? 'Il registro smette di leggere le caselle di posta. Riattivandolo recupera i messaggi arrivati nel frattempo.' : null,
                self::acceso('sito') ? 'Sul sito, i pulsanti Albo online e Amministrazione trasparente hanno bisogno dei nuovi indirizzi: te li chiedo subito dopo.' : null,
                ($n = Pubblicazione::inCorso()->count()) ? $q($n, 'atto è', 'atti sono').' in pubblicazione: sul sito si vedono finché non scrivi i nuovi indirizzi.' : null,
            ])),
            'scioperi' => array_values(array_filter([
                'Gli scioperi non si organizzano più da qui e il personale non può rispondere dal registro. Quelli già inseriti si conservano.',
                self::acceso('sostituzioni') ? 'Le sostituzioni automatiche funzionano anche nei giorni di sciopero.' : null,
            ])),
            'sidi' => [
                'Non si preparano più i file per il SIDI né si confrontano gli elenchi del Ministero: anagrafe, frequenze e scrutini vanno comunicati comunque, da un altro programma o a mano.',
                'I codici SIDI già salvati restano.',
            ],
            'firma' => array_values(array_filter([
                'Non si chiedono né si fanno più firme digitali. I documenti già firmati restano validi e si scaricano da dove sono conservati.',
                ($n = Firma::daFirmare()->count()) ? $q($n, 'documento aspetta', 'documenti aspettano').' ancora la firma: si ritrovano riattivando il modulo.' : null,
                CircolariDaFirmare::attiva() ? 'Le circolari nuove si pubblicano subito, senza passare dalla firma del dirigente.' : null,
                ($n = Circolare::whereNotNull('firma_richiesta_il')->whereNull('pubblicata_il')->count()) ? $q($n, 'circolare è', 'circolari sono').' in coda per la firma: per pubblicarle vanno prima tolte dalla coda.' : null,
            ])),
            'corsi' => array_values(array_filter([
                'Lezioni, compiti, quiz e commenti non si vedono più, nemmeno nell\'app. Le valutazioni già nel registro restano.',
                'I compiti già in agenda restano visibili, senza il collegamento per consegnare.',
                ($n = Elemento::whereNotNull('pubblicato_il')->where('pubblicato_il', '<=', now())->whereIn('tipo', ['compito', 'quiz'])->where('scadenza', '>=', now())->count()) ? $q($n, 'compito o quiz è ancora aperto', 'compiti o quiz sono ancora aperti').': gli studenti non potranno consegnare.' : null,
                ($n = Elemento::where('pubblicato_il', '>', now())->count()) ? $q($n, 'contenuto programmato', 'contenuti programmati').' uscirà solo quando riattivi il modulo.' : null,
                Tentativo::whereNull('consegnato_il')->exists() ? 'Qualche studente sta svolgendo un quiz in questo momento.' : null,
            ])),
            'libri' => array_values(array_filter([
                'Gli elenchi non si vedono più nel registro, nell\'app e sul sito.',
                'Nei verbali nuovi non entra più l\'elenco dei libri.',
                ($n = ElencoLibri::where('stato', '!=', 'deliberata')->has('adozioni')->count()) ? $q($n, 'elenco non è ancora deliberato', 'elenchi non sono ancora deliberati').'.' : null,
            ])),
            'fsl' => array_values(array_filter([
                'Studenti, famiglie e docenti non vedono più le ore. Restano obbligatorie: vanno seguite altrove.',
                'Le attività extrascolastiche non mostrano più le ore di scuola-lavoro.',
                'Nel documento del 15 maggio la parte sulla scuola-lavoro va scritta a mano.',
                ($n = Percorso::whereDate('dal', '<=', today())->whereDate('al', '>=', today())->count()) ? $q($n, 'percorso in azienda è in corso', 'percorsi in azienda sono in corso').': i tutor non possono più registrare le presenze.' : null,
            ])),
            'erasmus' => array_values(array_filter([
                'Progetti, selezioni, mobilità e documenti non si vedono più, ma si conservano.',
                'Chi è all\'estero continua a non risultare assente e le ore dei docenti in viaggio restano da coprire.',
                ($n = Avviso::pubblicati()->whereNull('definitiva_il')->count()) ? $q($n, 'selezione è ancora aperta', 'selezioni sono ancora aperte').': i candidati non possono più seguirla.' : null,
                ($n = Mobilita::where('stato', 'confermata')->count()) ? $q($n, 'mobilità è confermata', 'mobilità sono confermate').' e non ancora conclusa.' : null,
            ])),
            'mensa' => array_values(array_filter([
                'Presenze a pasto, foglio per la cucina e conteggi non sono più disponibili. Iscritti, diete e certificati si conservano.',
                'Le famiglie non vedono il menu e non possono disdire i pasti né chiedere una dieta.',
                ($n = Dieta::where('stato', 'richiesta')->count()) ? $q($n, 'richiesta di dieta aspetta', 'richieste di dieta aspettano').' ancora una risposta.' : null,
            ])),
            'sito' => array_values(array_filter([
                app(Sito::class)->attivo() ? 'Il sito non è più in linea: chi apre questo indirizzo trova la pagina di accesso.' : 'Non si può più preparare il sito.',
                Contatto::where('attivo', true)->exists() ? 'I moduli di contatto non si vedono più e i messaggi già arrivati non si leggono finché il modulo resta spento.' : null,
                ($n = Minisito::where('stato', 'pubblicato')->count()) ? $q($n, 'minisito non sarà', 'minisiti non saranno').' più visibili, nemmeno dal proprio dominio.' : null,
                self::acceso('protocollo') ? 'Albo online e Amministrazione trasparente non saranno più raggiungibili: la scuola deve pubblicarli altrove.' : null,
                Attivita::where('sul_sito', true)->exists() ? 'Circolari e attività con "Al sito web" conservano la scelta.' : null,
            ])),
            'elezioni' => [
                'Non si possono indire elezioni e il seggio non è raggiungibile.',
                'Chi è già stato eletto resta in carica. Verbali e decreti si rivedono riattivando il modulo.',
            ],
            'magazzino' => array_values(array_filter([
                'Docenti e personale non possono più chiedere materiale né vedere i beni affidati a loro.',
                'I codici QR delle etichette non aprono più la scheda del bene.',
                'Gli inventari non si aggiornano: niente iscrizioni, discarichi e ricognizioni. I registri si conservano.',
                ($n = RichiestaMateriale::whereIn('stato', ['inviata', 'approvata'])->count()) ? $q($n, 'richiesta di materiale è', 'richieste di materiale sono').' ancora da chiudere.' : null,
                ($n = BeneAffidato::whereNotNull('aperto_id')->count()) ? $q($n, 'bene è affidato', 'beni sono affidati').' a qualcuno: la restituzione si registra solo riattivando il modulo.' : null,
            ])),
        };
    }
}
