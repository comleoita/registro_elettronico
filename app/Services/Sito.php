<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Attivita;
use App\Models\Aula;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\ElencoLibri;
use App\Models\Impostazione;
use App\Models\Indirizzo;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Sito\Area;
use App\Models\Sito\Argomento;
use App\Models\Sito\Contenuto;
use App\Models\Sito\Voce;
use App\Models\User;
use App\Services\Aule\DoveSiTrova;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Sito pubblico della scuola: attivazione, menu, dati presi dal registro e contenuti iniziali. */
class Sito
{
    public function attivo(): bool
    {
        return modulo('sito') && impostazione('sito_attivo', '0') === '1';
    }

    /** Le pagine del sito esistono solo se è attivo; chi lo cura le vede in anteprima anche prima. */
    public function raggiungibile(?User $u): bool
    {
        return $this->attivo() || $u?->gestisceSito() || $u?->pagineAssegnate()->isNotEmpty();
    }

    /** Usato dalle Impostazioni e dall'installazione. */
    public function attiva(bool $si): void
    {
        if ($si) {
            $this->prepara();
        }
        Impostazione::scrivi('sito_attivo', $si ? '1' : '0');
    }

    /** Parti del registro che il sito può mostrare: chi ha il permesso Web le accende e le spegne. */
    public const DAL_REGISTRO = [
        'orario' => ['Orario delle lezioni', 'Orario di classi, docenti e aule, da consultare e scaricare in PDF. Se lo spegni lo vede solo chi ha accesso al registro.'],
        'circolari' => ['Circolari', 'Solo quelle che hanno "Al sito web" tra i destinatari.'],
        'attivita' => ['Attività e progetti extrascolastici', 'Solo le attività con l\'opzione "Mostra sul sito": titolo, periodo e descrizione, mai gli iscritti.'],
        'numeri' => ['I numeri della scuola', 'Quanti studenti, classi e docenti ci sono nell\'anno in corso.'],
        'libri' => ['Libri di testo', 'Elenchi deliberati di ogni classe, con copertine, prezzi e spesa. Le proposte non si vedono mai.'],
        'aule' => ['Dove si trova', 'Ricerca delle aule con piano e posizione. Si vedono solo quelle che la dirigenza ha reso pubbliche, mai le classi.'],
        'quadri' => ['Quadri orari dei percorsi di studio', 'Materie e ore settimanali di ogni indirizzo.'],
    ];

    /** Parti che esistono solo se è acceso il modulo con lo stesso nome. */
    public const CON_MODULO = ['libri', 'orario', 'aule'];

    public function mostra(string $parte): bool
    {
        return (! in_array($parte, self::CON_MODULO, true) || modulo($parte)) && impostazione($parte === 'orario' ? 'orario_pubblico' : "sito_mostra_$parte", '1') === '1';
    }

    public function imposta(string $parte, bool $si): void
    {
        Impostazione::scrivi($parte === 'orario' ? 'orario_pubblico' : "sito_mostra_$parte", $si ? '1' : '0');
    }

    /** Pagine che dipendono dal protocollo: senza, il pulsante porta all'indirizzo scritto dalla scuola. */
    public const ATTI = ['albo' => 'Albo online', 'trasparenza' => 'Amministrazione trasparente'];

    public function indirizzoEsterno(string $dove): ?string
    {
        return modulo('protocollo') ? null : (impostazione("sito_esterno_$dove") ?: null);
    }

    /** @return list<string> nomi dei pulsanti a cui serve ancora un indirizzo */
    public function indirizziMancanti(): array
    {
        return modulo('protocollo') || ! modulo('sito') ? [] : array_values(array_filter(self::ATTI, fn ($n, $dove) => ! $this->indirizzoEsterno($dove), ARRAY_FILTER_USE_BOTH));
    }

    /** @return array{tipo: ?string, nome: string, citta: ?string, motto: ?string} */
    public function scuola(): array
    {
        return ['tipo' => impostazione('sito_tipo') ?: null, 'nome' => impostazione('istituto_nome', 'La nostra scuola'), 'citta' => comune_scuola() ?: null, 'motto' => impostazione('sito_motto') ?: null];
    }

    /** Menu principale per chi guarda: senza le voci nascoste e senza quelle che non può aprire. */
    public function menu(?User $u): Collection
    {
        $chiuse = array_filter(['orario' => ! modulo('orario') || (! $u && ! $this->mostra('orario')), 'circolari' => ! $this->mostra('circolari'), 'numeri' => ! $this->mostra('numeri'), 'libri' => ! $this->mostra('libri'), 'dove' => ! app(DoveSiTrova::class)->pubblico()]);
        $livelli = Contenuto::livelli($u);

        return Voce::whereNull('genitore_id')->where('visibile', true)->with(['contenuto', 'voci' => fn ($q) => $q->where('visibile', true)->with('contenuto')])->orderBy('ordine')->orderBy('id')->get()
            ->each(fn ($v) => $v->setRelation('voci', $v->voci->reject(fn ($x) => isset($chiuse[(string) $x->chiave]) || ($x->contenuto_id && ! $u?->gestisceSito() && ! ($x->contenuto?->inLinea() && in_array($x->contenuto->visibilita, $livelli, true))))->values()));
    }

    public function argomentiMenu(): Collection
    {
        return Argomento::where('nel_menu', true)->orderBy('nome')->limit(3)->get();
    }

    public function circolari(): Builder
    {
        return Circolare::sulSito()->with('regole')->when(! $this->mostra('circolari'), fn ($q) => $q->whereRaw('1 = 0'))->orderByDesc('pubblicata_il')->orderByDesc('id');
    }

    /** Attività extrascolastiche che il referente ha scelto di mostrare. */
    public function attivita(): Builder
    {
        return Attivita::where('sul_sito', true)->with('annoScolastico')->when(! $this->mostra('attivita'), fn ($q) => $q->whereRaw('1 = 0'))->orderByDesc('dal');
    }

    /** Libri di testo: solo elenchi definitivi, dell'anno in corso e di quello dopo. */
    public function elenchiLibri(): Collection
    {
        return ElencoLibri::with('adozioni.libro')->where('stato', 'deliberata')->where('anno_inizio', '>=', app(LibriDiTesto::class)->annoCorrente())->orderByDesc('anno_inizio')->ordinati()->get()
            ->filter(fn ($e) => $e->adozioni->isNotEmpty() && $e->pubblico())->values();
    }

    /** @return array<string, int|string> Totali dell'anno in corso: nessun dato riferibile a una persona. */
    public function numeri(): array
    {
        $classi = Classe::correnti()->count();
        $studenti = Alunno::whereHas('iscrizioni', fn ($q) => $q->whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', today()->format('Y-m-d'))))->count();

        return array_filter([
            'studenti' => $studenti, 'classi' => $classi, 'studenti per classe, in media' => $classi ? (int) round($studenti / $classi) : 0,
            'docenti' => Docente::where('attivo', true)->count(), 'percorsi di studio' => Classe::correnti()->reorder()->whereNotNull('indirizzo_id')->distinct()->count('indirizzo_id'),
            'laboratori' => Aula::where('attiva', true)->where('tipo', 'laboratorio')->count(), 'palestre' => Aula::where('attiva', true)->where('tipo', 'palestra')->count(),
        ]);
    }

    /** Collegamenti a siti esterni nel piè di pagina: quelli comuni a tutte le scuole e quelli del territorio. */
    public function esterni(): array
    {
        $m = array_filter(['Ufficio Scolastico Regionale' => impostazione('sito_usr'), 'Ufficio Scolastico Territoriale' => impostazione('sito_ust'), 'Comune' => impostazione('sito_comune')]);
        $e = config('sito.esterni');
        if ($cod = impostazione('istituto_codice')) {
            $e['Scuola in Chiaro'] = "https://unica.istruzione.gov.it/cercalatuascuola/istituti/$cod/scheda";
        }

        return $e + $m;
    }

    public function sociali(): array
    {
        return array_filter(collect(config('sito.sociali'))->mapWithKeys(fn ($n, $k) => [$n => impostazione("sito_$k")])->all());
    }

    /** Che cosa manca perché il sito sia completo e in regola. @return list<array{testo: string, url: string}> */
    public function daCompletare(): array
    {
        $x = [];
        $serve = function (bool $manca, string $testo, string $url) use (&$x) {
            if ($manca) {
                $x[] = compact('testo', 'url');
            }
        };
        $serve(! impostazione('sito_accessibilita'), 'Aggiungi il collegamento alla dichiarazione di accessibilità (si compila su form.agid.gov.it entro il 23 settembre di ogni anno).', route('impostazioni.istituto').'#accessibilita');
        $serve(! impostazione('sito_obiettivi'), 'Aggiungi il collegamento agli obiettivi di accessibilità (entro il 31 marzo di ogni anno).', route('impostazioni.istituto').'#accessibilita');
        // Le due scadenze tornano ogni anno: si ricordano nelle settimane prima.
        $oggi = today()->format('m-d');
        $serve((bool) impostazione('sito_accessibilita') && $oggi >= '09-01' && $oggi <= '09-23', 'Entro il 23 settembre va riesaminata la dichiarazione di accessibilità su form.agid.gov.it.', route('impostazioni.istituto').'#accessibilita');
        $serve((bool) impostazione('sito_obiettivi') && $oggi >= '03-01' && $oggi <= '03-31', 'Entro il 31 marzo vanno pubblicati gli obiettivi di accessibilità di quest\'anno: aggiorna il collegamento.', route('impostazioni.istituto').'#accessibilita');
        $serve(! impostazione('sito_accessibilita_email') && ! impostazione('istituto_email'), 'Aggiungi un\'email a cui segnalare i problemi di accessibilità.', route('impostazioni.istituto').'#accessibilita');
        $n = count(app(AccessibilitaSito::class)->controlla());
        $serve($n > 0, $n === 1 ? 'Un contenuto ha qualcosa da correggere per l\'accessibilità.' : "$n contenuti hanno qualcosa da correggere per l'accessibilità.", route('gestione-sito.accessibilita'));
        foreach (['privacy' => 'Scrivi l\'informativa privacy insieme al responsabile della protezione dei dati e pubblicala.', 'note' => 'Rileggi e pubblica le note legali.'] as $k => $t) {
            $p = Contenuto::find(impostazione("sito_pagina_$k"));
            $serve(! $p?->inLinea(), $t, $p ? route('gestione-sito.contenuti.modifica', $p) : route('gestione-sito.contenuti.nuovo', 'pagina'));
        }
        $serve(! impostazione('istituto_pec') || ! impostazione('istituto_telefono') || ! impostazione('istituto_indirizzo'), 'Completa indirizzo, telefono e PEC della scuola.', route('impostazioni.istituto'));
        foreach ($this->indirizziMancanti() as $nome) {
            $serve(true, "Il protocollo è spento: scrivi l'indirizzo del pulsante \"$nome\".", route('gestione-sito.registro').'#indirizzi');
        }
        $serve(modulo('protocollo') && ! Pubblicazione::where('dove', 'trasparenza')->inCorso()->exists(), 'Pubblica i documenti di Amministrazione trasparente, dal protocollo.', auth()->user()?->gestisceProtocollo() ? route('protocollo.registro') : route('sito.trasparenza'));
        foreach (Voce::whereIn('chiave', ['presentazione', 'storia', 'offerta'])->where('visibile', true)->with('contenuto')->get() as $v) {
            $serve(! $v->contenuto?->inLinea(), "Scrivi e pubblica la pagina \"{$v->nome}\".", $v->contenuto ? route('gestione-sito.contenuti.modifica', $v->contenuto) : route('gestione-sito.menu'));
        }

        return $x;
    }

    /** Crea menu, home e schede iniziali. Si può ripetere: non tocca ciò che esiste già. */
    public function prepara(): void
    {
        if (Voce::exists()) {
            return;
        }
        DB::transaction(function () {
            $pagine = $this->pagineIniziali();
            $n = 0;
            foreach (config('sito.sezioni') as $k => [$nome, $url]) {
                $v = Voce::create(['chiave' => $k, 'nome' => $nome, 'url' => $url, 'ordine' => ++$n]);
                $m = 0;
                foreach (config("sito.menu.$k") as $chiave => [$nomeVoce, $percorso]) {
                    // Le schede didattiche sono facoltative: meglio nasconderle che lasciarle vuote.
                    Voce::create(['genitore_id' => $v->id, 'chiave' => $chiave, 'nome' => $nomeVoce, 'url' => $percorso, 'contenuto_id' => $pagine[$chiave] ?? null, 'ordine' => ++$m, 'visibile' => $chiave !== 'schede']);
                }
            }
            $aree = [['copertina'], ['notizie', 'Novità'], ['calendario', 'Prossimi eventi'], ['servizi', 'Servizi'], ['didattica', 'La didattica'], ['risorse', 'Esplora le risorse didattiche'], ['trasparenza', 'Albo e trasparenza'], ['argomenti', 'Argomenti']];
            foreach ($aree as $i => $a) {
                Area::create(['tipo' => $a[0], 'titolo' => $a[1] ?? null, 'ordine' => $i + 1]);
            }
            $this->importa();
            $this->serviziIniziali();
        });
    }

    /** Porta nel sito luoghi, percorsi e organi che il registro conosce già. @return int Schede aggiunte. */
    public function importa(): int
    {
        $prima = Contenuto::count();
        $crea = fn (string $tipo, string $titolo, array $dati) => Contenuto::where('tipo', $tipo)->where('titolo', $titolo)->first() ?? Contenuto::create(['tipo' => $tipo, 'titolo' => $titolo, 'stato' => 'pubblicato'] + $dati);
        $recapiti = array_filter(['telefono' => impostazione('istituto_telefono'), 'email' => impostazione('istituto_email'), 'pec' => impostazione('istituto_pec')]);

        $sede = $crea('luogo', 'Sede principale', ['categoria' => 'Edificio scolastico', 'sommario' => 'La sede della scuola, con la dirigenza e la segreteria.', 'ordine' => 1, 'dati' => $recapiti + array_filter(['indirizzo' => impostazione('istituto_indirizzo'), 'citta' => impostazione('istituto_comune')])]);
        foreach (Aula::where('attiva', true)->whereIn('tipo', ['laboratorio', 'palestra'])->orderBy('nome')->get() as $a) {
            $crea('luogo', $a->nome, ['categoria' => $a->tipo === 'palestra' ? 'Palestra' : 'Laboratorio', 'sommario' => ($a->tipo === 'palestra' ? 'Palestra' : 'Laboratorio').' della scuola'.($a->posti ? ", con {$a->posti} posti" : '').'.', 'ordine' => 2, 'dati' => array_filter(['parte_di' => $sede->id, 'posti' => $a->posti])]);
        }

        $persone = [];
        foreach (['istituto_dirigente' => ['Dirigente scolastico', 1], 'istituto_dsga' => ['Direttore dei servizi generali e amministrativi', 2]] as $k => [$ruolo, $o]) {
            if ($nome = $k === 'istituto_dsga' ? nome_dsga() : impostazione($k)) {
                $persone[$k] = $crea('persona', $nome, ['categoria' => $o === 1 ? 'Dirigenza' : 'Personale ATA', 'sommario' => $ruolo, 'ordine' => $o, 'dati' => ['ruolo' => $ruolo]])->id;
            }
        }
        $strutture = [
            ['Dirigenza scolastica', 'Dirigenza scolastica', 'Dirige la scuola e ne ha la rappresentanza legale.', '<p>Il dirigente scolastico assicura la gestione unitaria dell\'istituzione, ne ha la legale rappresentanza ed è responsabile dei risultati del servizio (art. 25 del D.Lgs. 165/2001). È aiutato da docenti collaboratori.</p>', 'istituto_dirigente'],
            ['Ufficio di segreteria', 'Segreteria', 'Si occupa di iscrizioni, certificati, personale e acquisti.', '<p>L\'ufficio cura le pratiche di studenti, famiglie e personale: iscrizioni, certificati, contratti, acquisti e contabilità. È diretto dal Direttore dei servizi generali e amministrativi.</p>', 'istituto_dsga'],
            ['Collegio dei docenti', 'Organo collegiale', 'Riunisce tutti i docenti e decide sulla didattica.', '<p>Il collegio dei docenti è composto da tutti i docenti in servizio ed è presieduto dal dirigente scolastico. Delibera sul funzionamento didattico ed elabora il Piano triennale dell\'offerta formativa (art. 7 del D.Lgs. 297/1994).</p>', 'istituto_dirigente'],
            ['Consiglio di istituto', 'Organo collegiale', 'Rappresenta tutte le componenti della scuola.', '<p>Il consiglio di istituto riunisce i rappresentanti di docenti, personale, genitori e, nelle superiori, studenti. Approva il bilancio, il regolamento e il Piano triennale dell\'offerta formativa (art. 10 del D.Lgs. 297/1994).</p>', null],
            ['Consigli di classe', 'Organo collegiale', 'Seguono l\'andamento di ogni classe.', '<p>Ogni consiglio di classe è formato dai docenti della classe e dai rappresentanti eletti. Propone l\'attività educativa e didattica e cura i rapporti con le famiglie (art. 5 del D.Lgs. 297/1994).</p>', null],
        ];
        foreach ($strutture as $i => [$nome, $categoria, $sommario, $testo, $resp]) {
            $crea('struttura', $nome, ['categoria' => $categoria, 'sommario' => $sommario, 'testo' => $testo, 'ordine' => $i + 1, 'dati' => array_filter(['sede' => $sede->id, 'responsabile' => $persone[$resp] ?? null]) + ($i < 2 ? $recapiti : [])]);
        }

        $segreteria = Contenuto::where('tipo', 'struttura')->where('categoria', 'Segreteria')->value('id');
        $gia = Contenuto::withTrashed()->where('tipo', 'percorso')->get()->map(fn ($c) => (int) $c->dato('indirizzo_id'))->all();
        foreach (Indirizzo::whereIn('id', Classe::correnti()->reorder()->whereNotNull('indirizzo_id')->select('indirizzo_id'))->whereNotIn('id', $gia)->orderBy('nome')->get() as $i) {
            $anni = $i->durata();
            $crea('percorso', $i->nome, ['categoria' => match (true) {
                str_contains(mb_strtolower($i->nome), 'liceo') => 'Licei', $i->ordine === 'primaria' => 'Scuola primaria', $i->ordine === 'primo_grado' => 'Scuola secondaria di primo grado',
                str_contains(mb_strtolower($i->nome.$i->gruppo), 'professional') => 'Istituti professionali', str_contains(mb_strtolower($i->nome.$i->gruppo), 'tecnic') => 'Istituti tecnici', default => 'Altri percorsi'
            }, 'sommario' => $anni > 1 ? "Percorso di $anni anni." : 'Percorso di un anno.', 'dati' => array_filter(['indirizzo_id' => $i->id, 'sede' => $sede->id, 'struttura' => $segreteria])]);
        }

        return Contenuto::count() - $prima;
    }

    /** Pagine da completare: restano in bozza finché la scuola non le scrive. @return array<string, int> */
    private function pagineIniziali(): array
    {
        $nuova = fn (string $titolo, string $testo, ?string $sommario = null) => Contenuto::create(['tipo' => 'pagina', 'titolo' => $titolo, 'testo' => $testo, 'sommario' => $sommario])->id;
        $p = [
            'presentazione' => $nuova('Presentazione', '<h2>Chi siamo</h2><p>Racconta in poche righe la scuola: a chi si rivolge, che cosa la distingue, dove si trova.</p><h2>La nostra idea di scuola</h2><p>Descrivi i valori e gli obiettivi educativi.</p>'),
            'storia' => $nuova('La storia', '<h2>Le origini</h2><p>Quando è nata la scuola e a chi è intitolata.</p><h2>Oggi</h2><p>Come è cambiata negli anni.</p>'),
            'offerta' => $nuova('Offerta formativa', '<h2>Il Piano triennale dell\'offerta formativa</h2><p>Riassumi il PTOF e allega il documento approvato.</p><h2>Ampliamento dell\'offerta</h2><p>Corsi, certificazioni e progetti.</p>'),
        ];
        Impostazione::scrivi('sito_pagina_privacy', (string) $nuova('Privacy policy', '<h2>Titolare del trattamento</h2><p>Indica la scuola, rappresentata dal dirigente scolastico, e i suoi recapiti.</p><h2>Responsabile della protezione dei dati</h2><p>Nome e contatti.</p><h2>Quali dati si raccolgono e perché</h2><p>Descrivi i trattamenti collegati al sito e ai servizi online.</p><h2>Cookie</h2><p>Questo sito usa solo cookie tecnici: uno per la sessione e uno per la sicurezza dei moduli. Non usa cookie di profilazione né statistiche di terzi. I video di altre piattaforme si caricano solo se il visitatore li apre.</p><h2>Diritti degli interessati</h2><p>Come chiedere accesso, correzione o cancellazione dei dati.</p>'));
        Impostazione::scrivi('sito_pagina_note', (string) $nuova('Note legali', '<h2>Uso del sito</h2><p>Descrivi le condizioni di utilizzo.</p><h2>Licenza dei contenuti</h2><p>In applicazione del principio open by default ai sensi dell\'articolo 52 del decreto legislativo 7 marzo 2005, n. 82 (CAD) e salvo dove diversamente specificato (compresi i contenuti incorporati di terzi), i dati, i documenti e le informazioni pubblicati sul sito sono rilasciati con licenza CC-BY 4.0. Gli utenti sono quindi liberi di condividere, distribuire e trasmettere i contenuti, anche a scopo commerciale, con qualsiasi mezzo e formato, citando la fonte e indicando se sono state fatte modifiche.</p>'));

        return $p;
    }

    private function serviziIniziali(): void
    {
        $segreteria = Contenuto::where('tipo', 'struttura')->where('categoria', 'Segreteria')->value('id');
        $credenziali = '<p>Le credenziali consegnate dalla segreteria. Chi le ha perse può reimpostare la password dalla pagina di accesso.</p>';
        $servizi = [
            ['Registro elettronico', 'Famiglie e studenti', 'Voti, assenze, compiti e comunicazioni in un solo posto.', '<p>Il registro raccoglie valutazioni, assenze, argomenti delle lezioni, compiti, note, materiali e pagelle.</p>', '<p>Permette a studenti e famiglie di seguire l\'andamento scolastico e di giustificare le assenze.</p>', '<p>Online, con il pulsante qui sotto.</p>', $credenziali, '<p>Il servizio è sempre disponibile.</p>', route('login', [], false), 'Accedi al registro', true],
            ['Colloqui con i docenti', 'Famiglie e studenti', 'Prenotazione online dei colloqui individuali.', '<p>I genitori prenotano un colloquio negli orari messi a disposizione da ogni docente.</p>', '<p>Serve a parlare con i docenti dell\'andamento del figlio o della figlia.</p>', '<p>Dal registro elettronico, alla voce Colloqui.</p>', $credenziali, '<p>Si prenota nei giorni e negli orari indicati da ciascun docente.</p>', route('login', [], false), 'Prenota dal registro', true],
            ['Iscrizioni online', 'Famiglie e studenti', 'Iscrizione alle classi prime per il prossimo anno scolastico.', '<p>La domanda di iscrizione si presenta sulla piattaforma Unica del Ministero.</p>', '<p>Serve a iscrivere un figlio o una figlia al primo anno di un percorso di studi.</p>', '<p>Online sulla piattaforma ministeriale. La segreteria aiuta chi non ha gli strumenti per farlo.</p>', '<p>Identità digitale SPID, CIE, CNS o eIDAS e i dati dello studente.</p>', '<p>Le date sono fissate ogni anno dalla circolare ministeriale sulle iscrizioni.</p>', 'https://unica.istruzione.gov.it/it/orientamento/iscrizioni', 'Vai alle iscrizioni', true],
            ['Richieste e autorizzazioni', 'Famiglie e studenti', 'Uscite anticipate, entrate posticipate e consensi per le uscite.', '<p>Le famiglie inviano richieste alla scuola e rispondono alle autorizzazioni per uscite, viaggi ed eventi.</p>', '<p>Evita moduli cartacei e permette di seguire lo stato della richiesta.</p>', '<p>Dal registro elettronico, nel menu Comunicazioni.</p>', $credenziali, '<p>Ogni richiesta indica i propri termini.</p>', route('login', [], false), 'Accedi al registro', false],
            ['Area del personale', 'Personale scolastico', 'Registro, orario, sostituzioni, riunioni e richieste.', '<p>Docenti e personale trovano gli strumenti di lavoro quotidiani.</p>', '<p>Permette di compilare il registro, chiedere ferie e permessi, partecipare alle riunioni e consultare le circolari.</p>', '<p>Online, con il pulsante qui sotto.</p>', '<p>Le credenziali personali consegnate dalla segreteria.</p>', '<p>Il servizio è sempre disponibile.</p>', route('login', [], false), 'Accedi', true],
        ];
        foreach ($servizi as $i => [$titolo, $per, $sommario, $testo, $scopo, $accesso, $occorrente, $scadenze, $link, $pulsante, $evidenza]) {
            Contenuto::create(['tipo' => 'servizio', 'titolo' => $titolo, 'categoria' => $per, 'sommario' => $sommario, 'testo' => $testo, 'stato' => 'pubblicato', 'in_evidenza' => $evidenza, 'ordine' => $i + 1,
                'dati' => array_filter(['scopo' => $scopo, 'accesso' => $accesso, 'occorrente' => $occorrente, 'scadenze' => $scadenze, 'link' => $link, 'link_nome' => $pulsante, 'struttura' => $segreteria, 'telefono' => impostazione('istituto_telefono'), 'email' => impostazione('istituto_email')])]);
        }
    }
}
