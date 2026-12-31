<?php

namespace App\Support;

use App\Http\Controllers\FamigliaController;
use App\Models\Partecipante;
use App\Models\User;
use App\Services\Obiettivi;

/**
 * Voci di menu consentite a un utente, uguali per tutti i temi.
 * Ogni voce ha nome, icona, descrizione e un url oppure un elenco di sottovoci (nome => url).
 */
class VociMenu
{
    private const ICONE = ['voti' => 'voti', 'assenze' => 'assenze', 'agenda' => 'agenda', 'lezioni' => 'registro', 'note' => 'note', 'materiali' => 'materiali', 'scrutini' => 'scrutini', 'documenti' => 'documenti', 'colloqui' => 'colloqui'];

    private const FAMIGLIA = ['voti' => 'Valutazioni e medie', 'assenze' => 'Assenze, ritardi e giustificazioni', 'agenda' => 'Compiti, verifiche e comunicazioni', 'lezioni' => 'Argomenti svolti in classe', 'note' => 'Note e annotazioni', 'materiali' => 'Materiale per la didattica', 'scrutini' => 'Pagelle, recuperi e pagelline da leggere', 'documenti' => 'Certificati e altri documenti', 'colloqui' => 'Prenota i colloqui con i docenti'];

    /** @return list<array{nome: string, icona: string, descrizione: string, url: ?string, voci: array<string, string>}> */
    public static function per(User $u): array
    {
        if ($u->ata()) {
            return self::ata($u);
        }

        return self::conModuli($u->famiglia() ? self::famiglia($u) : self::personale($u), $u);
    }

    /** Voci che restano da sole nella barra; le altre si raccolgono nei gruppi, e quelle senza gruppo in "Altro". */
    private const DIRETTE = ['insegnante' => ['Registro', 'Voti', 'Agenda', 'Orario'], 'gestione' => ['Orario'], 'famiglia' => ['Voti', 'Assenze', 'Agenda', 'Orario']];

    private const GRUPPI = [
        'Didattica' => ['Registro', 'Classe virtuale', 'Voti', 'Agenda', 'Argomenti', 'Note', 'Scrutini', 'Le mie classi', 'Materiali', 'Libri di testo', 'Attività', 'Documenti', 'Dove si trova', 'Mensa', 'Ritiro degli alunni', 'Materiale e beni'],
        'Comunicazioni' => ['Circolari', 'Colloqui', 'Moduli', 'Riunioni', 'Elezioni', 'Scioperi', 'Protocollo', 'Accesso agli atti', 'Firma digitale', 'Certificati'],
        'Persone' => ['Anagrafiche', 'Personale', 'Ufficio del DSGA', 'Scambio con il SIDI'],
        'Aule e magazzino' => ['Aule e spazi', 'Magazzino'],
        'Sito web' => ['Sito web', 'Minisiti'],
        'Impostazioni' => ['Impostazioni'],
    ];

    /**
     * Le stesse voci raccolte in pochi gruppi, per una barra breve. Ogni colonna ha un titolo (o null) e le sue voci.
     *
     * @return list<array{nome: string, url: ?string, colonne: list<array{titolo: ?string, voci: array<string, string>}>}>
     */
    public static function gruppi(User $u): array
    {
        $voci = collect(self::per($u))->keyBy('nome');
        $dirette = self::DIRETTE[$u->famiglia() ? 'famiglia' : ($u->gestione() ? 'gestione' : 'insegnante')];
        if ($u->dsga()) {
            array_unshift($dirette, 'Ufficio del DSGA');
        }
        // Chi segue più figli ha una voce per ciascuno: resta nella barra con il suo nome.
        $figli = $u->famiglia() ? $u->alunniSeguiti()->pluck('nome')->intersect($voci->keys())->all() : [];
        $barra = [];
        foreach ([...$figli, ...$dirette] as $nome) {
            if ($v = $voci->pull($nome)) {
                $barra[] = ['nome' => $nome, 'url' => $v['url'], 'colonne' => $v['voci'] ? [['titolo' => null, 'voci' => $v['voci']]] : []];
            }
        }
        $gruppi = self::GRUPPI + ['Altro' => $voci->keys()->diff(array_merge(...array_values(self::GRUPPI)))->all()];
        foreach ($gruppi as $gruppo => $nomi) {
            $trovate = collect($nomi)->map(fn ($n) => $voci->get($n))->filter();
            $singole = $trovate->where('url', '!=', null)->pluck('url', 'nome')->all();
            $colonne = $singole ? [['titolo' => null, 'voci' => $singole]] : [];
            foreach ($trovate->where('url', null) as $v) {
                $colonne[] = ['titolo' => $v['nome'], 'voci' => $v['voci']];
            }
            if ($colonne) {
                // Con uno solo dei due moduli il gruppo prende il suo nome.
                $barra[] = ['nome' => $gruppo === 'Aule e magazzino' && $trovate->count() === 1 ? $trovate->first()['nome'] : $gruppo, 'url' => null, 'colonne' => $colonne];
            }
        }

        return $barra;
    }

    /** Le azioni più frequenti, da mostrare grandi nella pagina iniziale. */
    public static function scorciatoie(User $u): array
    {
        $scelte = match (true) {
            $u->famiglia() => ['Classe virtuale', 'Voti', 'Assenze', 'Agenda', 'Argomenti', 'Scrutini', 'Colloqui', 'Circolari', 'Richieste', 'Orario', 'Attività'],
            $u->gestione() => ['Studenti', 'Docenti', $u->dirigenza() && modulo('sostituzioni') ? 'Sostituzioni' : 'Assenze e supplenze', 'Registro', 'Circolari', 'Scrutini', 'Orario', 'Riunioni'],
            default => ['Registro', 'Classe virtuale', 'Voti', 'Agenda', 'Circolari', 'Scrutini', 'Orario', 'Richieste', 'Riunioni'],
        };
        $altre = ['Studenti' => ['classi', 'Cerca, iscrivi e modifica'], 'Docenti' => ['persona', 'Schede, contratti e cattedre'], 'Sostituzioni' => ['assenze', 'Chi manca oggi e chi sostituisce'], 'Assenze e supplenze' => ['assenze', 'Assenze dei docenti e supplenze'], 'Richieste' => ['moduli', $u->famiglia() ? 'Entrate, uscite e altri moduli' : 'Ferie, permessi, gite e scambi']];
        $tutte = [];
        foreach (self::per($u) as $v) {
            $tutte[$v['nome']] ??= ['nome' => $v['nome'], 'icona' => $v['icona'], 'descrizione' => $v['descrizione'], 'url' => $v['url'] ?? reset($v['voci'])];
            foreach (array_intersect_key($v['voci'], $altre) as $n => $url) {
                $tutte[$n] = ['nome' => $n, 'icona' => $altre[$n][0], 'descrizione' => $altre[$n][1], 'url' => $url];
            }
        }

        return array_values(array_filter(array_map(fn ($n) => $tutte[$n] ?? null, $scelte)));
    }

    /** Aggiunge le voci dei moduli in App\Support\Menu: a una voce esistente si accodano le sottovoci, le altre si creano. */
    private static function conModuli(array $voci, User $u): array
    {
        foreach (glob(__DIR__.'/Menu/*.php') as $file) {
            $classe = __NAMESPACE__.'\\Menu\\'.basename($file, '.php');
            if (! class_exists($classe)) {
                continue;
            }
            foreach ($classe::voci($u) as $nome => $v) {
                $i = array_search($nome, array_column($voci, 'nome'), true);
                if ($i === false) {
                    $voci[] = self::voce($nome, $v['icona'] ?? 'documenti', $v['descrizione'] ?? '', $v['url'] ?? $v['voci'] ?? $v);
                } elseif ($nuove = array_filter($v['voci'] ?? $v)) {
                    $voci[$i]['voci'] = ($voci[$i]['voci'] ?: [$nome => $voci[$i]['url']]) + $nuove;
                    $voci[$i]['url'] = null;
                }
            }
        }

        return $voci;
    }

    /** La voce corrisponde alla pagina aperta. */
    public static function attiva(string $url): bool
    {
        return url()->current() === $url || str_starts_with(url()->current(), $url.'/');
    }

    private static function voce(string $nome, string $icona, string $descrizione, string|array $destinazione): array
    {
        return ['nome' => $nome, 'icona' => $icona, 'descrizione' => $descrizione, 'url' => is_array($destinazione) ? null : $destinazione, 'voci' => is_array($destinazione) ? array_filter($destinazione) : []];
    }

    private static function famiglia(User $u): array
    {
        $voci = [];
        $figli = $u->alunniSeguiti();
        foreach (modulo('registro') ? $figli : [] as $a) {
            if ($figli->count() > 1) {
                $voci[] = self::voce($a->nome, 'persona', 'Il registro di '.$a->nome, collect(FamigliaController::SEZIONI)->mapWithKeys(fn ($n, $s) => [$n => route('famiglia.show', [$a, $s])])->all());
            } else {
                foreach (FamigliaController::SEZIONI as $s => $n) {
                    $voci[] = self::voce($n, self::ICONE[$s], self::FAMIGLIA[$s], route('famiglia.show', [$a, $s]));
                }
            }
        }
        if (modulo('orario')) {
            $voci[] = self::voce('Orario', 'orario', 'Orario di classi, docenti e aule', route('orari'));
        }
        $voci[] = self::voce('Attività', 'extra', 'Corsi e progetti extrascolastici, presenze e attestati', route('attivita.index'));
        if (Partecipante::where('user_id', $u->id)->exists()) {
            $voci[] = self::voce('Riunioni', 'riunioni', 'Convocazioni, votazioni e verbali', route('riunioni.index'));
        }
        $voci[] = self::voce('Circolari', 'circolari', 'Circolari e comunicazioni della scuola', route('circolari.index'));

        return $voci;
    }

    private static function ata(User $u): array
    {
        $voci = [self::voce('Circolari', 'circolari', 'Circolari e comunicazioni della scuola', route('circolari.index'))];
        if (modulo('orario')) {
            $voci[] = self::voce('Orario', 'orario', 'Orario di classi, docenti e aule', route('orari'));
        }
        if (Partecipante::where('user_id', $u->id)->exists()) {
            $voci[] = self::voce('Riunioni', 'riunioni', 'Convocazioni, votazioni e verbali', route('riunioni.index'));
        }
        foreach ([Menu\Aule::class, Menu\Elezioni::class, Menu\Minisiti::class, Menu\Magazzino::class, Menu\Mensa::class, Menu\Scioperi::class, Menu\Erasmus::class, Menu\Dsga::class, Menu\RitiroAlunni::class] as $m) {
            foreach ($m::voci($u) as $nome => $v) {
                $voci[] = self::voce($nome, $v['icona'], $v['descrizione'], $v['url'] ?? $v['voci']);
            }
        }

        return $voci;
    }

    private static function personale(User $u): array
    {
        $registro = modulo('registro');
        $voci = $registro ? [self::voce('Registro', 'registro', 'Firme, appello e lezioni delle classi', route('registro.index'))] : [];
        if ($registro && ($u->insegnante() || $u->dirigenza())) {
            $voci[] = self::voce('Voti', 'voti', 'Valutazioni per classe e materia', route('voti.index'));
        }
        if ($registro) {
            $voci[] = self::voce('Agenda', 'agenda', 'Compiti e comunicazioni alle classi', route('agenda.index'));
        }
        if (modulo('orario')) {
            $voci[] = self::voce('Orario', 'orario', 'Orario di classi, docenti e aule', $u->gestione() ? ['Consulta' => route('orari'), 'Genera e pubblica' => route('orario.generatore'), 'Ore a disposizione' => modulo('sostituzioni') ? route('orario.disposizioni') : null, 'Aule e laboratori' => route('orario.aule.index'), 'Disponibilità' => route('orario.vincoli'), 'Suddivisione delle ore' => route('orario.attivita'), 'Modifica manuale' => route('orario.index'), 'Gestione orario' => $u->dirigenza() ? route('impostazioni.calendario') : null] : route('orari'));
        }
        $voci[] = self::voce('Circolari', 'circolari', 'Circolari e comunicazioni della scuola', route('circolari.index'));
        if ($registro) {
            $voci[] = self::voce('Scrutini', 'scrutini', 'Proposte di voto, tabelloni e prove di recupero', ['Tabelloni e proposte' => route('scrutini.index'), 'Calendario di scrutini e consigli' => route('riunioni.calendario'), 'Pagelline per le famiglie' => $u->dirigenza() || $u->classiCoordinate()->isNotEmpty() ? route('pagelline.index') : null, 'Prove di recupero' => route('recuperi.index'), 'Obiettivi della primaria' => app(Obiettivi::class)->vede($u) ? route('scrutini.obiettivi') : null]);
        }
        $voci[] = self::voce('Riunioni', 'riunioni', 'Convocazioni, votazioni, verbali e firme', ['Le tue riunioni' => route('riunioni.index'), 'Documenti da firmare' => route('riunioni.firma'), 'Delibere' => route('riunioni.delibere'), 'Documenti delle riunioni' => route('riunioni.documenti'), 'Calendario di scrutini e consigli' => route('riunioni.calendario'), 'Tutte le riunioni' => $u->gestisceRiunioni() || $u->classiCoordinate()->isNotEmpty() ? route('riunioni.index', ['vista' => 'tutte']) : null, 'Tipi di riunione' => $u->gestione() ? route('riunioni.tipi.index') : null]);
        $voci[] = self::voce('Attività', 'extra', 'Corsi e progetti extrascolastici, presenze e attestati', route('attivita.index'));
        if ($registro && $u->insegnante()) {
            $voci[] = self::voce('Colloqui', 'colloqui', 'Disponibilità e prenotazioni', route('colloqui.index'));
            $voci[] = self::voce('Materiali', 'materiali', 'Materiale per la didattica', route('materiali.index'));
        }
        if (! $u->gestione()) {
            $voci[] = self::voce('Le mie classi', 'classi', 'Studenti e consiglio di classe', route('classi.index'));

            return $voci;
        }
        $voci[] = self::voce('Anagrafiche', 'classi', 'Studenti, famiglie e classi', ['Studenti' => route('alunni.index'), 'Genitori' => route('genitori.index'), 'Classi' => route('classi.index'), 'Aule e laboratori' => modulo('orario') ? null : route('orario.aule.index'), 'Utenze e credenziali' => route('utenti.index'), 'Lettere con le credenziali' => route('utenti.lettere')]);
        $voci[] = self::voce('Personale', 'persona', 'Docenti, cattedre e supplenze', ['Docenti' => route('docenti.index'), 'Tempo determinato' => route('docenti.determinato'), 'Cattedre' => route('cattedre.index'), 'Sostituzioni' => $u->dirigenza() && modulo('sostituzioni') ? route('sostituzioni.index') : null, 'Assenze e supplenze' => route('supplenze.index')]);
        $voci[] = self::voce('Impostazioni', 'impostazioni', 'Configurazione della scuola', [
            'Indirizzi di studio' => route('indirizzi.index'), 'Materie' => route('impostazioni.materie'), 'Classi di concorso' => route('impostazioni.concorso'),
            'Istituto' => $u->dirigenza() ? route('impostazioni.istituto') : null, 'Testata documenti' => $u->dirigenza() ? route('impostazioni.testata') : null,
            'Modelli dei documenti' => $u->dirigente() ? route('modelli.index') : null, 'Tema grafico' => $u->dirigente() ? route('impostazioni.temi') : null, 'Registro delle attività' => $u->dirigenza() ? route('impostazioni.log') : null,
        ]);

        return $voci;
    }
}
