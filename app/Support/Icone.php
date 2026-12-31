<?php

namespace App\Support;

use App\Services\GestoreTemi;
use Illuminate\Support\Str;

/**
 * Le icone del registro: stanno in public/svg/registro.svg (simboli "reg-nome") e, per i temi che
 * hanno un loro insieme, in public/themes/{tema}/svg/sprites.svg (simboli "it-nome").
 * Qui si decide quale icona va a ogni voce di menu e a ogni pagina.
 */
class Icone
{
    /** Nome della voce o sottovoce di menu (o della scorciatoia) => icona. */
    public const VOCI = [
        'Scambio con il SIDI' => 'accessi', 'Ufficio del DSGA' => 'quadro', 'Classe virtuale' => 'aula-virtuale', 'Registro' => 'registro', 'Registro di sostegno' => 'sostegno', 'Argomenti' => 'lezioni', 'Voti' => 'voti', 'Agenda' => 'agenda', 'Note' => 'note', 'Materiali' => 'materiali',
        'Orario' => 'orario', 'Consulta' => 'orario', 'Genera e pubblica' => 'generatore', 'Aule e laboratori' => 'laboratori', 'Disponibilità' => 'disponibilita', 'Suddivisione delle ore' => 'suddivisione', 'Aule e spazi' => 'aule', 'Panoramica delle aule' => 'aule', 'Planimetrie da stampare' => 'documenti', 'Dove si trova' => 'aule', 'Disegno della scuola' => 'istituto', 'Aule e capienza' => 'aule', 'Disposizione delle classi' => 'classi', 'Aule per materia (DADA)' => 'materie', 'Modifica manuale' => 'modifica',
        'Circolari' => 'circolari', 'Scrutini' => 'scrutini', 'Pagelline per le famiglie' => 'pagelle', 'Colloqui' => 'colloqui', 'Attività' => 'extra',
        'Riunioni' => 'riunioni', 'Le tue riunioni' => 'riunioni', 'Documenti da firmare' => 'firma', 'Delibere' => 'delibere', 'Tutte le riunioni' => 'riunioni', 'Calendario di scrutini e consigli' => 'calendario', 'Tabelloni e proposte' => 'scrutini', 'Prove di recupero' => 'scrutini', 'Tipi di riunione' => 'modelli',
        'Le mie classi' => 'classi', 'Anagrafiche' => 'classi', 'Studenti' => 'studenti', 'Genitori' => 'genitori', 'Classi' => 'classi', 'Utenze e credenziali' => 'utenze',
        'Personale' => 'docenti', 'Docenti' => 'docenti', 'Tempo determinato' => 'determinato', 'Cattedre' => 'cattedre', 'Assenze e supplenze' => 'supplenze', 'Sostituzioni' => 'sostituzioni', 'Ore a disposizione' => 'disposizione', 'Documenti delle riunioni' => 'documenti', 'Incarichi e rappresentanti' => 'incarichi',
        'Assenze' => 'assenze', 'Ritiro degli alunni' => 'genitori', 'Obiettivi della primaria' => 'competenze',
        'Documenti' => 'fascicolo', 'I tuoi documenti' => 'documenti', 'Documenti pubblicati' => 'documenti', 'Quadro delle consegne' => 'quadro', 'Osservazioni' => 'osservazioni', 'Appunti personali' => 'appunti', 'Certificazione delle competenze' => 'competenze', 'Fascicoli PEI e PDP' => 'fascicolo',
        'Moduli' => 'moduli', 'Richieste' => 'richieste', 'Gite e autorizzazioni' => 'gite', 'Assemblee' => 'riunioni', 'Consultazioni' => 'consultazioni', 'Prove di evacuazione' => 'evacuazione', 'Tipi di modulo' => 'moduli',
        'Libri di testo' => 'libri', 'Adozioni per classe' => 'libri', 'Catalogo dei libri' => 'libri', 'Tetti di spesa' => 'libri', 'Importa dal Ministero' => 'libri', 'Protocollo' => 'protocollo', 'Accesso agli atti' => 'accesso-atti', 'Certificati' => 'competenze', 'Elezioni' => 'elezioni',
        'Mensa' => 'mensa', 'Presenze a mensa' => 'mensa', 'Iscritti alla mensa' => 'studenti', 'Diete speciali' => 'fascicolo', 'Foglio per la cucina' => 'documenti', 'Pasti del mese' => 'quadro', 'Menu della mensa' => 'mensa', 'Turni e impostazioni della mensa' => 'impostazioni',
        'Erasmus ed eTwinning' => 'erasmus', 'eTwinning' => 'erasmus',
        'Scuola-lavoro (ex PCTO)' => 'scuola-lavoro', 'Percorsi in azienda' => 'incarichi', 'Strutture e convenzioni' => 'delibere',
        'Scioperi' => 'consultazioni',
        'Magazzino' => 'materiali', 'Materiale e beni' => 'materiali', 'Panoramica del magazzino' => 'materiali', 'Materiale di consumo' => 'materiali', 'Giornale dei movimenti' => 'cronologia', 'Richieste di materiale' => 'richieste', 'Beni della scuola' => 'laboratori', 'Affidamenti' => 'delibere', 'Le tue richieste e i tuoi beni' => 'persona',
        'Nuovo anno scolastico' => 'nuovo-anno', 'Archivio dei registri' => 'archivio-registri',
        'Impostazioni' => 'impostazioni', 'Servizi collegati' => 'accessi', 'Google Workspace' => 'accessi', 'Sito web' => 'sito', 'Panoramica del sito' => 'sito', 'Immagini' => 'immagini', 'Minisiti' => 'minisiti', 'Pagine e notizie' => 'circolari', 'Pagina iniziale' => 'istituto', 'Menu del sito' => 'suddivisione', 'File' => 'documenti', 'Avvisi del sito' => 'notifiche', 'Dal registro al sito' => 'archivio-registri', 'Permessi del sito' => 'accessi', 'Indirizzi di studio' => 'indirizzi', 'Materie' => 'materie', 'Classi di concorso' => 'concorso', 'Istituto' => 'istituto', 'Gestione orario' => 'calendario', 'Modelli dei documenti' => 'modelli', 'Tema grafico' => 'tema', 'Registro delle attività' => 'cronologia', 'Avvisi, Telegram e SMS' => 'notifiche', 'Posta elettronica' => 'protocollo', 'Accessi e sicurezza' => 'accessi',
    ];

    /** Nome della rotta => icona del titolo di pagina; vale la prima riga che corrisponde. */
    private const PAGINE = [
        'scioperi.*' => 'consultazioni', 'ritiro.*' => 'genitori', 'scrutini.obiettivi*' => 'competenze', 'erasmus.*' => 'erasmus', 'mensa.*' => 'mensa', 'sidi.*' => 'accessi', 'dsga.*' => 'quadro', 'aule.disegno*' => 'istituto', 'aule.disposizione*' => 'classi', 'aule.dada*' => 'materie', 'aule.*' => 'aule',
        'magazzino.movimenti*' => 'cronologia', 'magazzino.richieste.*' => 'richieste', 'magazzino.beni.*' => 'laboratori', 'magazzino.affidamenti.*' => 'delibere', 'magazzino.*' => 'materiali',
        'scuola-lavoro.percorsi.*' => 'incarichi', 'scuola-lavoro.strutture.*' => 'delibere', 'scuola-lavoro.convenzioni.*' => 'delibere', 'scuola-lavoro.*' => 'scuola-lavoro',
        'corsi.*' => 'aula-virtuale', 'certificati.*' => 'competenze', 'libri.*' => 'libri', 'protocollo.*' => 'protocollo', 'accesso-atti.*' => 'accesso-atti', 'firma-tessera.*' => 'firma', 'elezioni.*' => 'elezioni',
        'gestione-sito.raccolta' => 'immagini', 'gestione-minisiti.*' => 'minisiti', 'gestione-sito.*' => 'sito', 'passaggio.*' => 'nuovo-anno', 'archivio.*' => 'archivio-registri',
        'registro.*' => 'registro', 'sostegno.*' => 'sostegno', 'voti.*' => 'voti', 'agenda.*' => 'agenda', 'colloqui.*' => 'colloqui', 'materiali.*' => 'materiali',
        'orari' => 'orario', 'orario.aule.*' => 'laboratori', 'orario.generatore' => 'generatore', 'orario.vincoli' => 'disponibilita', 'orario.attivita' => 'suddivisione', 'orario.index' => 'modifica', 'orario.disposizioni' => 'disposizione', 'orario.*' => 'orario',
        'circolari.*' => 'circolari', 'scrutini.*' => 'scrutini', 'recuperi.*' => 'scrutini', 'pagelline.*' => 'pagelle', 'attivita.*' => 'extra',
        'riunioni.firma' => 'firma', 'riunioni.delibere' => 'delibere', 'riunioni.documenti' => 'documenti', 'riunioni.tipi.*' => 'modelli', 'riunioni.*' => 'riunioni',
        'alunni.*' => 'studenti', 'genitori.*' => 'genitori', 'classi.*' => 'classi', 'gruppi.*' => 'classi', 'utenti.*' => 'utenze',
        'docenti.determinato' => 'determinato', 'docenti.*' => 'docenti', 'cattedre.*' => 'cattedre', 'supplenze.*' => 'supplenze', 'sostituzioni.*' => 'sostituzioni', 'incarichi.*' => 'incarichi',
        'documenti.quadro' => 'quadro', 'documenti.*' => 'documenti', 'osservazioni.appunti' => 'appunti', 'osservazioni.*' => 'osservazioni', 'competenze.*' => 'competenze', 'fascicoli.*' => 'fascicolo',
        'moduli.richieste.*' => 'richieste', 'moduli.autorizzazioni.*' => 'gite', 'moduli.assemblee.*' => 'riunioni', 'moduli.consultazioni.*' => 'consultazioni', 'moduli.evacuazione' => 'evacuazione', 'moduli.tipi.*' => 'moduli',
        'indirizzi.*' => 'indirizzi', 'modelli.*' => 'modelli',
        'impostazioni.materie' => 'materie', 'impostazioni.concorso' => 'concorso', 'impostazioni.istituto' => 'istituto', 'impostazioni.calendario' => 'calendario', 'impostazioni.temi' => 'tema', 'impostazioni.log' => 'cronologia', 'impostazioni.circolari' => 'circolari', 'impostazioni.notifiche' => 'notifiche', 'impostazioni.google' => 'accessi', 'impostazioni.accessi' => 'accessi', 'impostazioni.servizi.*' => 'accessi',
        'avvisi.*' => 'notifiche', 'profilo.*' => 'persona',
    ];

    /** Sezione del registro visto dalle famiglie => icona. */
    private const SEZIONI = ['voti' => 'voti', 'assenze' => 'assenze', 'agenda' => 'agenda', 'lezioni' => 'lezioni', 'note' => 'note', 'materiali' => 'materiali', 'scrutini' => 'pagelle', 'documenti' => 'documenti', 'colloqui' => 'colloqui'];

    /** Icona di una voce di menu; per i nomi non elencati (per esempio il nome di un figlio) vale il ripiego. */
    public static function per(string $voce, string $ripiego = 'documenti'): string
    {
        return self::VOCI[$voce] ?? $ripiego;
    }

    public static function sezione(string $sezione): string
    {
        return self::SEZIONI[$sezione] ?? 'documenti';
    }

    /** Icona della pagina aperta, o null se non ne ha una. */
    public static function pagina(): ?string
    {
        $rotta = request()->route()?->getName();
        if (! $rotta) {
            return null;
        }
        if ($rotta === 'famiglia.show') {
            return self::sezione(request()->route('sezione') ?? 'voti');
        }
        foreach (self::PAGINE as $modello => $icona) {
            if (Str::is($modello, $rotta)) {
                return $icona;
            }
        }

        return null;
    }

    /** Tutte le icone che la mappa può chiedere. */
    public static function usate(): array
    {
        return array_values(array_unique([...array_values(self::VOCI), ...array_values(self::PAGINE), ...array_values(self::SEZIONI)]));
    }

    /**
     * Indirizzo del disegno da usare con il tema attivo: l'insieme del tema se ne ha uno,
     * poi le icone del registro, infine quelle generiche della libreria (cerca, chiudi, frecce...).
     */
    public static function indirizzo(string $nome): string
    {
        $temi = app(GestoreTemi::class);
        $tema = $temi->attivo();
        if ($tema !== GestoreTemi::PREDEFINITO && in_array($nome, self::simboli("themes/$tema/svg/sprites.svg", 'it-'), true)) {
            return $temi->asset('svg/sprites.svg')."#it-$nome";
        }
        if (in_array($nome, self::simboli('svg/registro.svg', 'reg-'), true)) {
            return risorsa('svg/registro.svg')."#reg-$nome";
        }

        return risorsa('themes/'.GestoreTemi::PREDEFINITO.'/svg/sprites.svg')."#it-$nome";
    }

    /** Nomi (senza prefisso) dei simboli di uno sprite in public/, letti una sola volta. */
    public static function simboli(string $file, string $prefisso): array
    {
        static $letti = [];

        return $letti[$file] ??= is_file(public_path($file)) && preg_match_all('/<symbol\b[^>]*\bid="'.$prefisso.'([\w-]+)"/', file_get_contents(public_path($file)), $trovati) ? $trovati[1] : [];
    }
}
