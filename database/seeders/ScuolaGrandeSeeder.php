<?php

namespace Database\Seeders;

use App\Enums\Ruolo;
use App\Models\AnnoScolastico;
use App\Models\AssenzaDocente;
use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\ClasseConcorso;
use App\Models\Contratto;
use App\Models\Docente;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Models\Sostituzione;
use App\Models\User;
use App\Services\Credenziali;
use App\Services\EducazioneCivica;
use App\Services\Orario\Generatore;
use App\Services\Orario\Problema;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Porta la scuola dimostrativa a mille studenti: classi, docenti, orario e attività. Dati inventati. */
class ScuolaGrandeSeeder extends Seeder
{
    private const PASSWORD = 'Registro2026';

    private const STUDENTI_TOTALI = 1000;

    /** Ore assegnate a un docente nella distribuzione automatica: mai oltre 20. */
    private const CARICO = 18;

    private const POSTI_SCOPERTI = 27;

    private const NOMI_F = ['Alice', 'Anna', 'Beatrice', 'Camilla', 'Chiara', 'Elena', 'Emma', 'Gaia', 'Giulia', 'Laura', 'Marta', 'Nadia', 'Olga', 'Rita', 'Sara', 'Teresa', 'Viola', 'Martina', 'Francesca', 'Valentina', 'Ilaria', 'Silvia', 'Federica', 'Alessia', 'Sofia', 'Greta', 'Noemi', 'Arianna', 'Lucia', 'Eleonora', 'Benedetta', 'Vittoria'];

    private const NOMI_M = ['Andrea', 'Bruno', 'Carlo', 'Davide', 'Fabio', 'Federico', 'Ivan', 'Lorenzo', 'Luca', 'Matteo', 'Nicola', 'Paolo', 'Simone', 'Marco', 'Stefano', 'Riccardo', 'Tommaso', 'Edoardo', 'Gabriele', 'Alessandro', 'Pietro', 'Filippo', 'Giacomo', 'Emanuele', 'Samuele', 'Daniele', 'Michele', 'Diego', 'Enrico', 'Salvatore', 'Mattia', 'Giovanni'];

    private const COGNOMI = ['Abate', 'Adamo', 'Agostini', 'Alberti', 'Amato', 'Angeli', 'Ardizzone', 'Barbieri', 'Basile', 'Bellini', 'Benedetti', 'Berti', 'Bertolini', 'Bianchi', 'Bonetti', 'Bottari', 'Brambilla', 'Bruno', 'Caputo', 'Cattaneo', 'Cavallaro', 'Cerruti', 'Chiesa', 'Ciampi', 'Cocco', 'Colombo', 'Conti', 'Cortesi', 'Costa', 'Crisafulli', 'Damico', 'D\'Angelo', 'De Luca', 'De Santis', 'Di Stefano', 'Donati', 'Esposito', 'Fabbri', 'Ferrara', 'Ferrari', 'Filippi', 'Fiore', 'Fontana', 'Fusco', 'Galli', 'Gallo', 'Gatti', 'Gentile', 'Giordano', 'Greco', 'Guerra', 'Leone', 'Lombardi', 'Lombardo', 'Longo', 'Lupi', 'Magnani', 'Mancini', 'Marchetti', 'Mariani', 'Marini', 'Martinelli', 'Martini', 'Mazza', 'Melis', 'Monti', 'Morelli', 'Moretti', 'Negri', 'Neri', 'Nicolini', 'Olivieri', 'Orlando', 'Pagano', 'Palumbo', 'Parisi', 'Pellegrini', 'Piras', 'Pistone', 'Ricci', 'Rinaldi', 'Riva', 'Rizzo', 'Romano', 'Rossetti', 'Rossi', 'Russo', 'Sala', 'Sanna', 'Santoro', 'Sartori', 'Serra', 'Sorrentino', 'Sparacino', 'Tedesco', 'Testa', 'Tosi', 'Valentini', 'Vecchi', 'Villa', 'Vinci', 'Vitale', 'Zanella', 'Zanetti', 'Zito'];

    private const LUOGHI = ['Milano', 'Roma', 'Napoli', 'Torino', 'Palermo', 'Genova', 'Bologna', 'Firenze', 'Bari', 'Catania', 'Venezia', 'Verona', 'Padova', 'Brescia', 'Parma', 'Trieste', 'Taranto', 'Perugia', 'Cagliari', 'Pescara', 'Reggio Calabria', 'Livorno', 'Ancona', 'Salerno', 'Lecce', 'Monza', 'Bergamo', 'Vicenza', 'Modena', 'Pisa'];

    private static ?string $hash = null;

    /** Studenti totali dopo l'ampliamento; le 3 classi esistenti restano ma vengono completate. */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Lo seeder di scala non si esegue in produzione.');
        }
        if (DB::table('alunni')->count() > 100) {
            throw new \RuntimeException('Gli alunni sono già più di 100: lo seeder è già stato eseguito.');
        }
        $anno = anno_corrente() ?? throw new \RuntimeException('Manca l\'anno scolastico corrente.');
        mt_srand(2026);
        $dirigente = User::firstWhere('username', 'dirigente')->id;

        // Dati in un'unica transazione breve; l'orario si genera fuori, perché SQLite blocca le scritture.
        $strutture = DB::transaction(fn () => $this->anagrafica($anno));

        $errori = array_filter((new Problema)->controlli(), fn ($c) => $c[0] === 'errore');
        if ($errori) {
            throw new \RuntimeException('Problemi di orario da risolvere prima della generazione: '.implode(' | ', array_column($errori, 1)));
        }

        $generatore = app(Generatore::class);
        $generatore->copiaCorrente('Orario precedente alla scuola da 1000 studenti', $dirigente);
        $bozza = $generatore->genera('Orario 2026/27 - scuola da 1000 studenti', 120, $dirigente);
        if ($bozza->esito['mancanti'] ?? []) {
            $bozza = $generatore->genera('Orario 2026/27 - scuola da 1000 studenti (ripresa)', 120, $dirigente, [], $bozza);
        }
        $generatore->pubblica($bozza);
        if ($mancanti = $bozza->esito['mancanti'] ?? []) {
            $this->command?->warn('Ore non collocate: '.implode(' | ', $mancanti));
        }

        DB::transaction(fn () => $this->attivita($anno, $strutture['classi'], $strutture['alunni']));
        app(Credenziali::class)->uniforma([Ruolo::Studente, Ruolo::Genitore, Ruolo::Docente, Ruolo::Vicedirigente]);
        CodiciInventati::assegna();
        $this->command?->info('Scuola ampliata: '.count($strutture['alunni']).' nuovi studenti, '.count($strutture['classi']).' classi nuove.');
        EducazioneCivica::allineaTutte();
    }

    /** Classi del piano: [codice indirizzo, anno, sezione]. Le prime tre LI-SCI 1ª, 3ª e 5ª A esistono già. */
    private static function piano(): array
    {
        $piano = [];
        foreach ([['LI-SCI', ['A', 'B']], ['LI-SCA', ['C', 'D']], ['LI-LIN', ['E', 'F']], ['LI-SUM', ['G', 'H']], ['LI-LES', ['I']]] as [$codice, $sezioni]) {
            foreach ($sezioni as $sezione) {
                for ($anno = 1; $anno <= 5; $anno++) {
                    $piano[] = [$codice, $anno, $sezione];
                }
            }
        }
        $piano[] = ['LI-SCA', 1, 'L'];

        return $piano;
    }

    /** Aule, classi, studenti e genitori, docenti con le loro cattedre e contratti. */
    private function anagrafica(AnnoScolastico $anno): array
    {
        $piano = self::piano();
        $cc = ClasseConcorso::pluck('id', 'codice');
        $adesso = now()->format('Y-m-d H:i:s');
        $inizio = $anno->inizio->format('Y-m-d');
        $annoInizio = (int) substr($inizio, 0, 4);
        $esistenti = Classe::where('anno_scolastico_id', $anno->id)->get()->keyBy(fn ($c) => $c->anno.$c->sezione);
        $indirizzi = Indirizzo::with('materie')->get()->keyBy('codice');

        // Un'aula per classe, poi palestre e laboratori collegati alle materie.
        $aule = [];
        foreach ($piano as [$codice, $anni, $sezione]) {
            $aule[$anni.$sezione] = Aula::create(['nome' => "Aula {$anni}ª {$sezione}", 'tipo' => 'aula', 'posti' => mt_rand(26, 30), 'classi_insieme' => 1]);
        }
        foreach ([
            ['Palestra 1', 'palestra', 60, 2, ['Scienze motorie e sportive']],
            ['Palestra 2', 'palestra', 60, 2, ['Scienze motorie e sportive']],
            ['Laboratorio di scienze 1', 'laboratorio', 28, 2, ['Scienze naturali']],
            ['Laboratorio di scienze 2', 'laboratorio', 28, 2, ['Scienze naturali']],
            ['Laboratorio di informatica 1', 'laboratorio', 28, 2, ['Informatica']],
            ['Laboratorio di informatica 2', 'laboratorio', 28, 2, ['Informatica']],
            ['Laboratorio di fisica', 'laboratorio', 28, 2, ['Fisica']],
            ['Laboratorio linguistico 1', 'laboratorio', 28, 1, ['Lingua inglese', 'Seconda lingua comunitaria']],
            ['Laboratorio linguistico 2', 'laboratorio', 28, 1, ['Lingua inglese', 'Seconda lingua comunitaria']],
        ] as [$nome, $tipo, $posti, $insieme, $materie]) {
            $aula = Aula::create(['nome' => $nome, 'tipo' => $tipo, 'posti' => $posti, 'classi_insieme' => $insieme]);
            $aula->materie()->attach(Materia::whereIn('nome', $materie)->pluck('id'));
        }

        // Classi: le esistenti ricevono solo l'aula, le altre si creano con Eloquent (l'evento saved prepara le materie).
        $classi = [];
        $nuove = [];
        foreach ($piano as [$codice, $anni, $sezione]) {
            $ind = $indirizzi[$codice];
            $esistente = $esistenti["$anni$sezione"] ?? null;
            if ($esistente) {
                // La classe articolata della demo resta com'è.
                if ($esistente->indirizzo_id === $ind->id && ! $esistente->articolata()) {
                    $esistente->update(['aula_id' => $aule["$anni$sezione"]->id]);
                    $classi[] = $esistente;
                }

                continue;
            }
            $classe = Classe::create(['aula_id' => $aule["$anni$sezione"]->id, 'anno_scolastico_id' => $anno->id, 'anno' => $anni, 'sezione' => $sezione, 'ordine' => 'secondo_grado', 'indirizzo_id' => $ind->id, 'indirizzo' => $ind->nome, 'ore_settimanali' => $ind->oreAnno($anni)]);
            $classi[] = $classe;
            $nuove[] = $classe;
        }

        // Studenti: 18-25 per classe, somma 1000, con i 36 esistenti già contati.
        $giaIscritti = DB::table('iscrizioni')->selectRaw('classe_id, count(*) as n')->groupBy('classe_id')->pluck('n', 'classe_id');
        $usati = [];
        foreach (DB::table('alunni as a')->join('iscrizioni as i', 'i.alunno_id', '=', 'a.id')->get(['i.classe_id', 'a.cognome', 'a.nome']) as $r) {
            $usati[$r->classe_id]["$r->cognome|$r->nome"] = true;
        }
        $dimensioni = array_fill(0, count($classi), 18);
        for ($resto = self::STUDENTI_TOTALI - 18 * count($classi); $resto > 0;) {
            $i = mt_rand(0, count($classi) - 1);
            if ($dimensioni[$i] < 25) {
                $dimensioni[$i]++;
                $resto--;
            }
        }

        $nuovi = [];
        foreach ($classi as $i => $classe) {
            $n = $dimensioni[$i] - (int) ($giaIscritti[$classe->id] ?? 0);
            for ($k = 0; $k < $n; $k++) {
                do {
                    $femmina = mt_rand(0, 1) === 1;
                    $nome = $femmina ? self::NOMI_F[mt_rand(0, count(self::NOMI_F) - 1)] : self::NOMI_M[mt_rand(0, count(self::NOMI_M) - 1)];
                    $cognome = self::COGNOMI[mt_rand(0, count(self::COGNOMI) - 1)];
                } while (isset($usati[$classe->id]["$cognome|$nome"]));
                $usati[$classe->id]["$cognome|$nome"] = true;
                $nuovi[] = ['classe' => $classe->id, 'anno' => $classe->anno, 'cognome' => $cognome, 'nome' => $nome, 'sesso' => $femmina ? 'F' : 'M', 'irc' => mt_rand(1, 100) > 12,
                    'nascita' => Carbon::create($annoInizio - 13 - $classe->anno, mt_rand(1, 12), mt_rand(1, 28))->format('Y-m-d'), 'luogo' => self::LUOGHI[mt_rand(0, count(self::LUOGHI) - 1)]];
            }
        }

        // 60 coppie di fratelli: il secondo prende cognome e genitori del primo.
        $ordine = range(0, count($nuovi) - 1);
        shuffle($ordine);
        $secondoDi = [];
        for ($p = 0; $p < 60; $p++) {
            [$i, $j] = [$ordine[2 * $p], $ordine[2 * $p + 1]];
            $secondoDi[$j] = $i;
            $classeJ = $nuovi[$j]['classe'];
            unset($usati[$classeJ]["{$nuovi[$j]['cognome']}|{$nuovi[$j]['nome']}"]);
            $cognome = $nuovi[$i]['cognome'];
            $elenco = $nuovi[$j]['sesso'] === 'F' ? self::NOMI_F : self::NOMI_M;
            do {
                $nome = $elenco[mt_rand(0, count($elenco) - 1)];
            } while (isset($usati[$classeJ]["$cognome|$nome"]));
            $usati[$classeJ]["$cognome|$nome"] = true;
            $nuovi[$j]['cognome'] = $cognome;
            $nuovi[$j]['nome'] = $nome;
        }

        // Genitori: una coppia (madre e padre) nel 60% delle famiglie, altrimenti un solo genitore.
        $genitori = [];
        $famiglie = [];
        $famigliaDi = [];
        foreach ($nuovi as $k => $s) {
            if (isset($secondoDi[$k])) {
                continue;
            }
            if (mt_rand(1, 100) <= 60) {
                $genitori[] = ['cognome' => $s['cognome'], 'nome' => self::NOMI_F[mt_rand(0, count(self::NOMI_F) - 1)], 'parentela' => 'madre'];
                $genitori[] = ['cognome' => $s['cognome'], 'nome' => self::NOMI_M[mt_rand(0, count(self::NOMI_M) - 1)], 'parentela' => 'padre'];
                $famiglie[] = [count($genitori) - 2, count($genitori) - 1];
            } else {
                $femmina = mt_rand(0, 1) === 1;
                $nome = $femmina ? self::NOMI_F[mt_rand(0, count(self::NOMI_F) - 1)] : self::NOMI_M[mt_rand(0, count(self::NOMI_M) - 1)];
                $genitori[] = ['cognome' => $s['cognome'], 'nome' => $nome, 'parentela' => 'genitore'];
                $famiglie[] = [count($genitori) - 1];
            }
            $famigliaDi[$k] = count($famiglie) - 1;
        }
        foreach ($secondoDi as $j => $i) {
            $famigliaDi[$j] = $famigliaDi[$i];
        }

        // Utenti (inserimento a blocchi: niente log_attivita per le tabelle grandi).
        $primoStudente = DB::table('alunni')->count() + 1;
        $primoGenitore = DB::table('genitori')->count() + 1;
        $hash = self::hash();
        $righeUtenti = [];
        foreach ($nuovi as $k => $s) {
            $righeUtenti[] = $this->utente('studente'.($primoStudente + $k), $s['cognome'], $s['nome'], 'studente', $hash, $adesso);
        }
        foreach ($genitori as $g => $gen) {
            $righeUtenti[] = $this->utente('genitore'.($primoGenitore + $g), $gen['cognome'], $gen['nome'], 'genitore', $hash, $adesso);
        }
        $this->inserisci('users', $righeUtenti);
        $idUtente = $this->mappa('users', 'username', array_column($righeUtenti, 'username'), 'id');

        $righeAlunni = [];
        $matricole = [];
        foreach ($nuovi as $k => $s) {
            $matricola = 'M'.str_pad((string) ($primoStudente + $k), 5, '0', STR_PAD_LEFT);
            $matricole[] = $matricola;
            $righeAlunni[] = ['user_id' => $idUtente['studente'.($primoStudente + $k)], 'matricola' => $matricola, 'cognome' => $s['cognome'], 'nome' => $s['nome'], 'codice_fiscale' => null, 'sesso' => $s['sesso'], 'data_nascita' => $s['nascita'], 'luogo_nascita' => $s['luogo'], 'irc' => (int) $s['irc'], 'religione' => $s['irc'] ? 'avvale' : 'non_avvale', 'uscita_autonoma' => 0, 'created_at' => $adesso, 'updated_at' => $adesso];
        }
        $this->inserisci('alunni', $righeAlunni);
        $idAlunno = $this->mappa('alunni', 'matricola', $matricole, 'id');

        $righeIscrizioni = [];
        $alunniNuovi = [];
        foreach ($nuovi as $k => $s) {
            $id = $idAlunno[$matricole[$k]];
            $righeIscrizioni[] = ['alunno_id' => $id, 'classe_id' => $s['classe'], 'dal' => $inizio, 'al' => null, 'created_at' => $adesso, 'updated_at' => $adesso];
            $alunniNuovi[] = ['id' => $id, 'classe' => $s['classe'], 'irc' => $s['irc']];
        }
        $this->inserisci('iscrizioni', $righeIscrizioni);

        $righeGenitori = [];
        foreach ($genitori as $g => $gen) {
            $numero = $primoGenitore + $g;
            $righeGenitori[] = ['user_id' => $idUtente['genitore'.$numero], 'cognome' => $gen['cognome'], 'nome' => $gen['nome'], 'email' => "genitore$numero@example.org", 'created_at' => $adesso, 'updated_at' => $adesso];
        }
        $this->inserisci('genitori', $righeGenitori);
        $idGenitoreDaUtente = $this->mappa('genitori', 'user_id', array_map(fn ($r) => $r['user_id'], $righeGenitori), 'id');
        $idGenitore = [];
        foreach ($genitori as $g => $gen) {
            $idGenitore[$g] = $idGenitoreDaUtente[$idUtente['genitore'.($primoGenitore + $g)]];
        }
        $legami = [];
        foreach ($nuovi as $k => $s) {
            foreach ($famiglie[$famigliaDi[$k]] as $g) {
                $legami[] = ['alunno_id' => $idAlunno[$matricole[$k]], 'genitore_id' => $idGenitore[$g], 'parentela' => $genitori[$g]['parentela']];
            }
        }
        $this->inserisci('alunno_genitore', $legami);

        // Docenti: le ore dei quadri orari delle classi nuove, distribuite per classe di concorso ammessa.
        $materie = Materia::pluck('id', 'nome');
        $bisogni = [];
        foreach ($nuove as $c) {
            foreach ($indirizzi->firstWhere('id', $c->indirizzo_id)->quadro($c->anno) as $q) {
                $bisogni[] = ['classe' => $c->id, 'materia' => $q->materia, 'ore' => $q->oreProposte($c->anno), 'codici' => $q->codici()];
            }
        }

        // Posti scoperti: una materia senza docente in una classe diversa per volta, mai in 1ª, 3ª e 5ª A.
        $idonei = array_keys(array_filter($bisogni, fn ($b) => $b['materia'] !== 'Religione cattolica o attività alternative'));
        shuffle($idonei);
        $scoperti = [];
        $materieScoperte = [];
        $classiScoperte = [];
        foreach ($idonei as $n) {
            if (count($scoperti) >= self::POSTI_SCOPERTI) {
                break;
            }
            $b = $bisogni[$n];
            if (isset($classiScoperte[$b['classe']]) || ($materieScoperte[$b['materia']] ?? 0) >= 3) {
                continue;
            }
            $scoperti[$n] = true;
            $classiScoperte[$b['classe']] = true;
            $materieScoperte[$b['materia']] = ($materieScoperte[$b['materia']] ?? 0) + 1;
        }
        $bisogni = array_values(array_filter($bisogni, fn ($b, $n) => ! isset($scoperti[$n]), ARRAY_FILTER_USE_BOTH));
        usort($bisogni, fn ($a, $b) => [-$a['ore'], $a['classe'], $a['materia']] <=> [-$b['ore'], $b['classe'], $b['materia']]);

        // Assegnazione: il primo docente con classe di concorso ammessa e ore libere sotto il limite; altrimenti se ne crea uno.
        $pool = DB::table('docenti as d')->join('classi_concorso as k', 'k.id', '=', 'd.classe_concorso_id')
            ->where('d.tempo_determinato', false)->where('d.attivo', true)->orderBy('d.id')->get(['d.id', 'k.codice'])
            ->map(fn ($d) => ['id' => $d->id, 'cc' => $d->codice, 'cc_id' => $cc[$d->codice], 'carico' => (int) Cattedra::where('docente_id', $d->id)->sum('ore_settimanali'), 'nuovo' => false, 'det' => false])->all();
        foreach ($bisogni as $n => $b) {
            $scelto = null;
            // Miglior adattamento: tra i docenti che entrano, quello già più carico, così i resti sono pochi.
            foreach ($pool as $p => $t) {
                if (in_array($t['cc'], $b['codici'], true) && $t['carico'] + $b['ore'] <= self::CARICO && ($scelto === null || $t['carico'] > $pool[$scelto]['carico'])) {
                    $scelto = $p;
                }
            }
            if ($scelto === null) {
                $pool[] = ['id' => null, 'cc' => $b['codici'][0], 'cc_id' => $cc[$b['codici'][0]], 'carico' => 0, 'nuovo' => true, 'det' => false];
                $scelto = array_key_last($pool);
            }
            $pool[$scelto]['carico'] += $b['ore'];
            $bisogni[$n]['pool'] = $scelto;
        }
        // Ricollocazione: un docente nuovo con meno di 10 ore cede le sue cattedre a chi ha ancora posto nella stessa classe di concorso.
        foreach ($pool as $p => $t) {
            if (! $t['nuovo'] || $t['carico'] === 0 || $t['carico'] >= 10) {
                continue;
            }
            foreach ($bisogni as $n => $b) {
                if ($b['pool'] !== $p) {
                    continue;
                }
                foreach ($pool as $q => $u) {
                    // Qui si arriva fino a 20 ore, il massimo consentito, per non lasciare docenti con due o quattro ore.
                    if ($q !== $p && in_array($u['cc'], $b['codici'], true) && self::CARICO + 2 >= $u['carico'] + $b['ore']) {
                        $pool[$p]['carico'] -= $b['ore'];
                        $pool[$q]['carico'] += $b['ore'];
                        $bisogni[$n]['pool'] = $q;
                        break;
                    }
                }
            }
        }
        // Numerazione senza buchi: si creano solo i docenti che restano con almeno una cattedra.
        $prossimo = 10;
        foreach ($pool as $p => $t) {
            if ($t['nuovo'] && $t['carico'] > 0) {
                $cognome = self::COGNOMI[mt_rand(0, count(self::COGNOMI) - 1)];
                $nome = mt_rand(0, 1) === 1 ? self::NOMI_F[mt_rand(0, count(self::NOMI_F) - 1)] : self::NOMI_M[mt_rand(0, count(self::NOMI_M) - 1)];
                $pool[$p]['det'] = in_array(($prossimo - 10) % 10, [2, 5, 9], true);
                $pool[$p]['id'] = $this->creaDocente($prossimo++, $t['cc_id'], $pool[$p]['det'], $cognome, $nome);
            }
        }

        $righeCattedre = [];
        foreach ($bisogni as $b) {
            $t = $pool[$b['pool']];
            $righeCattedre[] = ['docente_id' => $t['id'], 'classe_id' => $b['classe'], 'materia_id' => $materie[$b['materia']], 'classe_concorso_id' => $t['cc_id'], 'tipo' => 'titolare', 'ore_settimanali' => $b['ore'],
                'ore_speciali' => in_array($b['materia'], ['Scienze naturali', 'Fisica', 'Informatica'], true) ? 1 : null, 'created_at' => $adesso, 'updated_at' => $adesso];
        }
        $this->inserisci('cattedre', $righeCattedre);

        foreach ($nuove as $c) {
            $docenti = DB::table('cattedre')->where('classe_id', $c->id)->orderByDesc('ore_settimanali')->orderBy('id')->pluck('docente_id')->unique()->values();
            $c->update(['coordinatore_id' => $docenti[0], 'segretario_id' => $docenti[1]]);
        }

        // Contratti dei soli docenti a tempo determinato, con ore pari alle cattedre assegnate.
        $determinati = [];
        $indeterminati = [];
        foreach ($pool as $p => $t) {
            if ($t['nuovo'] && $t['det']) {
                $determinati[] = $p;
            } elseif ($t['nuovo'] && $t['carico'] >= 6) {
                $indeterminati[] = $p;
            }
        }
        // Due supplenti nominati, ciascuno per un titolare assente della stessa classe di concorso; altri due titolari assenti senza supplente.
        $supplenti = [];
        $assenti = [];
        foreach ($determinati as $s) {
            if (count($supplenti) === 2) {
                break;
            }
            foreach ($indeterminati as $a) {
                if (! in_array($a, $assenti, true) && $pool[$a]['cc'] === $pool[$s]['cc']) {
                    $supplenti[] = $s;
                    $assenti[] = $a;
                    break;
                }
            }
        }
        foreach ($indeterminati as $a) {
            if (count($assenti) === 4) {
                break;
            }
            if (! in_array($a, $assenti, true)) {
                $assenti[] = $a;
            }
        }

        // Quattro contratti 'breve' che scadono entro 30 giorni; gli altri alternano annuale e termine attività.
        $brevi = ['2027-01-08', '2027-01-12', '2027-01-15', '2027-01-19'];
        $graduatorie = ['GPS1', 'GPS2', 'GI1', 'GI2'];
        $nBrevi = 0;
        $alternati = 0;
        foreach ($determinati as $n => $p) {
            if (in_array($p, $supplenti, true)) {
                continue;
            }
            $t = $pool[$p];
            $corpo = ['docente_id' => $t['id'], 'classe_concorso_id' => $t['cc_id'], 'graduatoria' => $graduatorie[$n % 4], 'ore_settimanali' => $t['carico'], 'protocollo' => null, 'note' => null];
            if ($nBrevi < 4) {
                Contratto::create($corpo + ['tipo' => 'breve', 'dal' => '2026-12-01', 'al' => $brevi[$nBrevi]]);
                $nBrevi++;
            } else {
                $tipo = $alternati % 2 === 0 ? 'annuale' : 'termine_attivita';
                $alternati++;
                Contratto::create($corpo + ['tipo' => $tipo, 'dal' => '2026-09-01', 'al' => $tipo === 'annuale' ? '2027-08-31' : '2027-06-30']);
            }
        }
        foreach ($supplenti as $n => $s) {
            $t = $pool[$s];
            Contratto::create(['docente_id' => $t['id'], 'tipo' => 'altro', 'classe_concorso_id' => $t['cc_id'], 'docente_sostituito_id' => $pool[$assenti[$n]]['id'], 'graduatoria' => 'GI1', 'dal' => '2026-12-23', 'al' => '2027-01-31', 'ore_settimanali' => $t['carico'], 'protocollo' => null, 'note' => null]);
        }

        // Due docenti con contratto scaduto e nessuna cattedra.
        foreach (['A-12', 'A-26'] as $codice) {
            $id = $this->creaDocente($prossimo++, $cc[$codice], true, self::COGNOMI[mt_rand(0, count(self::COGNOMI) - 1)], self::NOMI_M[mt_rand(0, count(self::NOMI_M) - 1)]);
            Contratto::create(['docente_id' => $id, 'tipo' => 'annuale', 'classe_concorso_id' => $cc[$codice], 'docente_sostituito_id' => null, 'graduatoria' => 'GPS1', 'dal' => '2025-09-01', 'al' => '2026-08-31', 'ore_settimanali' => 0, 'protocollo' => null, 'note' => null]);
        }

        // Quattro assenze in corso: due con supplente nominato, due senza.
        $dateAssenza = ['2027-01-07', '2026-12-23', '2027-01-07', '2026-12-23'];
        $motivi = ['malattia', 'malattia', 'aspettativa', 'permesso'];
        foreach ($assenti as $n => $a) {
            $idAssente = $pool[$a]['id'];
            AssenzaDocente::create(['docente_id' => $idAssente, 'dal' => $dateAssenza[$n], 'al' => '2027-01-31', 'motivo' => $motivi[$n], 'note' => null]);
            if ($n < 2) {
                $cattedra = Cattedra::where('docente_id', $idAssente)->orderBy('id')->value('id');
                Sostituzione::create(['cattedra_id' => $cattedra, 'supplente_id' => $pool[$supplenti[$n]]['id'], 'dal' => $dateAssenza[$n], 'al' => '2027-01-31']);
            }
        }

        return ['classi' => array_map(fn ($c) => $c->id, $nuove), 'alunni' => $alunniNuovi];
    }

    /** Lezioni, assenze, voti e agenda delle classi nuove e dei nuovi studenti, dall'inizio dell'anno a ieri. */
    private function attivita(AnnoScolastico $anno, array $nuoveClassi, array $nuoviAlunni): void
    {
        $inizio = $anno->inizio->copy();
        $ieri = today()->subDay()->min(Carbon::parse($anno->fine));
        $adesso = now()->format('Y-m-d H:i:s');
        $giorni = [];
        for ($g = $inizio->copy(); $g <= $ieri; $g->addDay()) {
            if (! $g->isWeekend() && ! Chiusura::sospesa($g)) {
                $giorni[] = $g->copy();
            }
        }

        // Lezioni secondo l'orario pubblicato, firmate dal docente della cattedra.
        $orario = DB::table('orario as o')->join('cattedre as c', 'c.id', '=', 'o.cattedra_id')->whereIn('c.classe_id', $nuoveClassi)
            ->get(['c.classe_id', 'c.docente_id', 'c.materia_id', 'o.giorno', 'o.ora'])->groupBy('giorno');
        $righe = [];
        foreach ($giorni as $g) {
            foreach ($orario->get($g->dayOfWeekIso, []) as $o) {
                $righe[] = ['classe_id' => $o->classe_id, 'docente_id' => $o->docente_id, 'materia_id' => $o->materia_id, 'data' => $g->format('Y-m-d'), 'ora' => $o->ora, 'tipo' => 'ordinaria', 'argomento' => 'Lezione ed esercizi sul programma.', 'educazione_civica' => 0, 'orientamento' => 0, 'created_at' => $adesso, 'updated_at' => $adesso];
            }
        }
        $this->inserisci('lezioni', $righe);

        // Assenze (circa 5%) e ritardi (circa 2%) per i nuovi studenti; giustificate se più vecchie di cinque giorni.
        $motivazioni = ['Motivi di salute', 'Visita medica', 'Motivi familiari'];
        $righe = [];
        foreach ($nuoviAlunni as $a) {
            foreach ($giorni as $g) {
                $caso = mt_rand(1, 100);
                if ($caso > 7) {
                    continue;
                }
                $assenza = $caso <= 5;
                $giustificata = $g->diffInDays($ieri) > 5;
                $righe[] = ['alunno_id' => $a['id'], 'classe_id' => $a['classe'], 'data' => $g->format('Y-m-d'), 'tipo' => $assenza ? 'assenza' : 'ritardo', 'ora' => $assenza ? null : 2, 'orario' => null, 'deroga' => 0,
                    'motivazione' => $giustificata ? $motivazioni[mt_rand(0, 2)] : null, 'giustificata_da' => null, 'giustificata_il' => $giustificata ? $adesso : null, 'registrata_da' => null, 'created_at' => $adesso, 'updated_at' => $adesso];
            }
        }
        $this->inserisci('eventi_presenza', $righe);

        // Tre voti per materia e studente, in tre date di lezione; niente IRC a chi non se ne avvale.
        $date = [];
        foreach ([25, 55, 80] as $giorniDopo) {
            $d = Chiusura::prossimaLezione($inizio->copy()->addDays($giorniDopo - 1), false);
            if ($d <= $ieri) {
                $date[] = $d;
            }
        }
        $cattedrePer = DB::table('cattedre')->get()->groupBy('classe_id');
        $ircId = DB::table('materie')->where('tipo', 'irc')->pluck('id')->all();
        $motoriaId = DB::table('materie')->where('nome', 'Scienze motorie e sportive')->value('id');
        $righe = [];
        foreach ($nuoviAlunni as $a) {
            $base = mt_rand(50, 80) / 10;
            foreach ($cattedrePer->get($a['classe'], []) as $c) {
                if (! $a['irc'] && in_array($c->materia_id, $ircId, true)) {
                    continue;
                }
                $scarto = mt_rand(-5, 5) / 10;
                foreach ($date as $n => $d) {
                    $valore = max(4, min(10, round(($base + $scarto + mt_rand(-20, 15) / 10) * 4) / 4));
                    $motoria = $c->materia_id === $motoriaId;
                    $righe[] = ['alunno_id' => $a['id'], 'classe_id' => $a['classe'], 'materia_id' => $c->materia_id, 'docente_id' => $c->docente_id, 'data' => $d->format('Y-m-d'),
                        'tipo' => $motoria ? 'pratico' : ($n % 2 ? 'orale' : 'scritto'), 'valore' => $valore, 'codice' => null, 'peso' => 100,
                        'descrizione' => $motoria ? 'Prova pratica' : ($n % 2 ? 'Interrogazione' : 'Verifica scritta'), 'commento' => null, 'created_at' => $adesso, 'updated_at' => $adesso];
                }
            }
        }
        $this->inserisci('voti', $righe);

        // Tre eventi di agenda per ogni classe nuova.
        $primo = Chiusura::prossimaLezione(today(), false);
        $secondo = Chiusura::prossimaLezione($primo, false);
        $terzo = Chiusura::prossimaLezione($secondo, false);
        $righe = [];
        $idMatematica = Materia::where('nome', 'Matematica')->value('id');
        $idItaliano = Materia::where('nome', 'Lingua e letteratura italiana')->value('id');
        foreach ($nuoveClassi as $classe) {
            $lezioni = $cattedrePer->get($classe, collect());
            $compito = $lezioni->firstWhere('materia_id', $idMatematica) ?? $lezioni->first();
            $verifica = $lezioni->firstWhere('materia_id', $idItaliano) ?? $lezioni->first();
            $coordinatore = DB::table('classi')->where('id', $classe)->value('coordinatore_id');
            $utenteCoordinatore = DB::table('docenti')->where('id', $coordinatore)->value('user_id');
            $righe[] = ['classe_id' => $classe, 'autore_id' => DB::table('docenti')->where('id', $compito->docente_id)->value('user_id'), 'materia_id' => $compito->materia_id, 'tipo' => 'compito', 'data' => $primo->format('Y-m-d'), 'ora' => null, 'titolo' => 'Esercizi pag. '.mt_rand(20, 140), 'descrizione' => 'Svolgere gli esercizi assegnati.', 'created_at' => $adesso, 'updated_at' => $adesso];
            $righe[] = ['classe_id' => $classe, 'autore_id' => DB::table('docenti')->where('id', $verifica->docente_id)->value('user_id'), 'materia_id' => $verifica->materia_id, 'tipo' => 'verifica', 'data' => $terzo->format('Y-m-d'), 'ora' => null, 'titolo' => 'Verifica di metà quadrimestre', 'descrizione' => null, 'created_at' => $adesso, 'updated_at' => $adesso];
            $righe[] = ['classe_id' => $classe, 'autore_id' => $utenteCoordinatore, 'materia_id' => null, 'tipo' => 'comunicazione', 'data' => $secondo->format('Y-m-d'), 'ora' => null, 'titolo' => 'Uscita didattica', 'descrizione' => 'Portare l\'autorizzazione firmata.', 'created_at' => $adesso, 'updated_at' => $adesso];
        }
        $this->inserisci('eventi_agenda', $righe);
    }

    private function creaDocente(int $numero, int $ccId, bool $determinato, string $cognome, string $nome): int
    {
        $utente = User::create(['username' => app(Credenziali::class)->username($cognome, $nome), 'cognome' => $cognome, 'nome' => $nome, 'ruolo' => Ruolo::Docente, 'password' => self::hash(), 'cambio_password' => false]);

        return Docente::create(['cognome' => $cognome, 'nome' => $nome, 'email' => "docente$numero@example.org", 'classe_concorso_id' => $ccId, 'tempo_determinato' => $determinato, 'user_id' => $utente->id])->id;
    }

    private function utente(string $username, string $cognome, string $nome, string $ruolo, string $hash, string $adesso): array
    {
        return ['username' => $username, 'cognome' => $cognome, 'nome' => $nome, 'codice_fiscale' => null, 'email' => null, 'ruolo' => $ruolo, 'attivo' => 1, 'cambio_password' => 0, 'ultimo_accesso' => null, 'password' => $hash, 'remember_token' => null, 'created_at' => $adesso, 'updated_at' => $adesso];
    }

    /** Ritorna [valore della colonna => id] per le righe appena inserite. */
    private function mappa(string $tabella, string $colonna, array $valori, string $chiave): array
    {
        $mappa = [];
        foreach (array_chunk(array_values(array_unique($valori)), 500) as $parte) {
            foreach (DB::table($tabella)->whereIn($colonna, $parte)->get([$colonna, $chiave]) as $r) {
                $mappa[$r->$colonna] = $r->$chiave;
            }
        }

        return $mappa;
    }

    private function inserisci(string $tabella, array $righe): void
    {
        foreach (array_chunk($righe, 200) as $parte) {
            DB::table($tabella)->insert($parte);
        }
    }

    private static function hash(): string
    {
        return self::$hash ??= bcrypt(self::PASSWORD);
    }
}
