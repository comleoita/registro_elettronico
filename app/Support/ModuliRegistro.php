<?php

namespace App\Support;

use App\Models\Attivita;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Tentativo;
use App\Models\ElencoLibri;
use App\Models\Elezioni\Elezione;
use App\Models\Fsl\Percorso;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Protocollo\Registrazione;
use App\Models\Sito\Minisito;
use App\Services\CaselleInArrivo;
use App\Services\Posta;
use App\Services\Sito;

/**
 * Parti del registro che la dirigenza accende o spegne una per una. Spegnere nasconde e ferma, non cancella nulla:
 * riaccendendo si ritrova tutto. Chi non ha mai scelto le ha tutte accese.
 */
class ModuliRegistro
{
    /** Codice => nome, icona, che cosa fa. */
    public const TUTTI = [
        'protocollo' => ['Protocollo e gestione documentale', 'protocollo', 'Numeri di protocollo, fascicoli, posta in arrivo, albo online e amministrazione trasparente.'],
        'corsi' => ['Classe virtuale', 'aula-virtuale', 'Corsi delle classi con lezioni, compiti, quiz e commenti.'],
        'libri' => ['Libri di testo', 'libri', 'Adozioni, tetti di spesa ed elenchi per le famiglie, i verbali e il sito.'],
        'fsl' => ['Scuola-lavoro (ex PCTO)', 'scuola-lavoro', 'Ore degli studenti, percorsi in azienda, strutture e convenzioni.'],
        'sito' => ['Sito web', 'sito', 'Sito pubblico della scuola e minisiti.'],
        'elezioni' => ['Elezioni', 'elezioni', 'Voto per gli organi collegiali, online e al seggio.'],
    ];

    /** Incarichi che hanno senso solo con il loro modulo. */
    private const INCARICHI = ['protocollo' => ['protocollo'], 'sito' => ['web'], 'fsl' => ['fsl_istituto', 'fsl_classe']];

    public static function acceso(string $modulo): bool
    {
        return impostazione("modulo_$modulo", '1') === '1';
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
        LogAttivita::scrivi('sicurezza', null, ['evento' => 'modulo '.($si ? 'acceso' : 'spento').': '.self::TUTTI[$modulo][0]]);
    }

    /** Motivo per cui ora non si può spegnere. */
    public static function blocco(string $modulo): ?string
    {
        if ($modulo === 'elezioni' && ($e = Elezione::whereIn('stato', ['indetta', 'scrutinata'])->first())) {
            return "Non si può spegnere: \"{$e->titolo}\" è in corso. Prima va conclusa o annullata.";
        }

        return null;
    }

    /** Che cosa succede spegnendo, con i numeri di questa scuola. @return list<string> */
    public static function conseguenze(string $modulo): array
    {
        $q = fn (int $n, string $uno, string $molti) => $n === 1 ? "1 $uno" : "$n $molti";

        return match ($modulo) {
            'protocollo' => array_values(array_filter([
                'La scuola deve comunque avere un protocollo informatico (D.P.R. 445/2000): spegni questo solo se ne usate un altro.',
                'Circolari, pagelle, verbali e gli altri documenti nuovi non prendono più il numero né il timbro.',
                ($n = Registrazione::count()) ? 'I documenti già protocollati ('.$n.') restano nell\'archivio, con numero e timbro. Per consultare il registro va riacceso il modulo.' : null,
                ($n = Attesa::aperte()->count()) ? $q($n, 'documento aspetta', 'documenti aspettano').' ancora il numero: conviene darlo prima.' : null,
                array_filter(array_keys(Posta::CASELLE), app(CaselleInArrivo::class)->attiva(...)) ? 'Il registro smette di leggere le caselle di posta. Riaccendendo recupera i messaggi arrivati nel frattempo.' : null,
                self::acceso('sito') ? 'Sul sito, i pulsanti Albo online e Amministrazione trasparente hanno bisogno dei nuovi indirizzi: te li chiedo subito dopo.' : null,
                ($n = Pubblicazione::inCorso()->count()) ? $q($n, 'atto è', 'atti sono').' in pubblicazione: sul sito si vedono finché non scrivi i nuovi indirizzi.' : null,
            ])),
            'corsi' => array_values(array_filter([
                'Lezioni, compiti, quiz e commenti non si vedono più, nemmeno nell\'app. Le valutazioni già nel registro restano.',
                'I compiti già in agenda restano visibili, senza il collegamento per consegnare.',
                ($n = Elemento::whereNotNull('pubblicato_il')->where('pubblicato_il', '<=', now())->whereIn('tipo', ['compito', 'quiz'])->where('scadenza', '>=', now())->count()) ? $q($n, 'compito o quiz è ancora aperto', 'compiti o quiz sono ancora aperti').': gli studenti non potranno consegnare.' : null,
                ($n = Elemento::where('pubblicato_il', '>', now())->count()) ? $q($n, 'contenuto programmato', 'contenuti programmati').' uscirà solo quando riaccendi il modulo.' : null,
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
            'sito' => array_values(array_filter([
                app(Sito::class)->attivo() ? 'Il sito non è più in linea: chi apre questo indirizzo trova la pagina di accesso.' : 'Non si può più preparare il sito.',
                ($n = Minisito::where('stato', 'pubblicato')->count()) ? $q($n, 'minisito non sarà', 'minisiti non saranno').' più visibili, nemmeno dal proprio dominio.' : null,
                self::acceso('protocollo') ? 'Albo online e Amministrazione trasparente non saranno più raggiungibili: la scuola deve pubblicarli altrove.' : null,
                Attivita::where('sul_sito', true)->exists() ? 'Circolari e attività con "Al sito web" conservano la scelta.' : null,
            ])),
            'elezioni' => [
                'Non si possono indire elezioni e il seggio non è raggiungibile.',
                'Chi è già stato eletto resta in carica. Verbali e decreti si rivedono riaccendendo il modulo.',
            ],
        };
    }
}
