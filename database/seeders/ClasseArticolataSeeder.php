<?php

namespace Database\Seeders;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\ClasseConcorso;
use App\Models\Docente;
use App\Models\Genitore;
use App\Models\Indirizzo;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\Materia;
use App\Models\OrarioLezione;
use App\Models\User;
use App\Models\Voto;
use App\Services\Articolazione;
use App\Services\Credenziali;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Aggiunge a una scuola già popolata una 3ª articolata: liceo scientifico tradizionale e scienze applicate.
 * Crea solo dati nuovi (aule, docenti, studenti, cattedre e orario) senza toccare quelli esistenti; se la classe c'è già non fa nulla.
 * Si lancia con: php artisan db:seed --class=ClasseArticolataSeeder. Dati inventati.
 */
class ClasseArticolataSeeder extends Seeder
{
    private const PASSWORD = 'Registro2026';

    /** Riconosce la classe creata da questo seeder. */
    private const SEGNO = 'articolata.lettere@example.org';

    private const DOCENTI = ['lettere' => ['Marchetti', 'Cecilia', 'A-11'], 'matematica' => ['Ferraris', 'Aldo', 'A-27'], 'inglese' => ['Bassani', 'Livia', 'A-22'], 'filosofia' => ['Quaranta', 'Ettore', 'A-19'], 'arte' => ['Solari', 'Bianca', 'A-01'],
        'motoria' => ['Tognetti', 'Dario', 'A-48'], 'religione' => ['Zucchi', 'Renato', 'IRC'], 'scienze' => ['Olivieri', 'Marcella', 'A-50'], 'biologia' => ['Peruzzi', 'Nino', 'A-50'], 'informatica' => ['Vanni', 'Loris', 'A-41']];

    /** Sigla nell'orario => materia, docente, indirizzo del gruppo (vuoto: tutta la classe), ore. */
    private const CATTEDRE = ['ITA' => ['Lingua e letteratura italiana', 'lettere', null, 4], 'MAT' => ['Matematica', 'matematica', null, 4], 'FIS' => ['Fisica', 'matematica', null, 3], 'ING' => ['Lingua inglese', 'inglese', null, 3],
        'STO' => ['Storia', 'filosofia', null, 2], 'ART' => ['Disegno e storia dell\'arte', 'arte', null, 2], 'MOT' => ['Scienze motorie e sportive', 'motoria', null, 2], 'IRC' => ['Religione cattolica o attività alternative', 'religione', null, 1],
        'LAT' => ['Lingua e cultura latina', 'lettere', 'LI-SCI', 3], 'FIL' => ['Filosofia', 'filosofia', 'LI-SCI', 3], 'SCI' => ['Scienze naturali', 'scienze', 'LI-SCI', 3],
        'INF' => ['Informatica', 'informatica', 'LI-SCA', 2], 'FI2' => ['Filosofia', 'filosofia', 'LI-SCA', 2], 'SC2' => ['Scienze naturali', 'biologia', 'LI-SCA', 5]];

    /** Una riga per giorno; il + unisce le lezioni dei due gruppi nella stessa ora. Le ore di motoria si spostano dove c'è una palestra libera. */
    private const ORARIO = ['IRC SCI+SC2 ART ING STO STO', 'ART MOT MOT ING FIL+INF FIL+INF', 'ITA ITA SCI+FI2 FIL+SC2 SCI+FI2 ING', 'ITA ITA MAT MAT FIS LAT+SC2', 'MAT MAT FIS FIS LAT+SC2 LAT+SC2'];

    /** Cognome e nome: i primi tredici seguono il liceo tradizionale, gli altri scienze applicate. */
    private const STUDENTI = ['Albanese Irene', 'Baldi Tommaso', 'Carraro Miriam', 'Donadoni Leo', 'Fontanesi Carola', 'Gherardi Nicolò', 'Lombardi Asia', 'Mazzoleni Pietro', 'Negroni Giada', 'Pozzi Achille', 'Rinaldi Luna', 'Salvetti Ivo', 'Testa Marianna',
        'Avanzi Kevin', 'Bruni Denise', 'Cantoni Omar', 'Delfino Rebecca', 'Fabbri Thomas', 'Galimberti Aurora', 'Marelli Joel', 'Piras Carlotta', 'Ruggeri Elia', 'Tedesco Ambra', 'Zanella Mirko'];

    private const TRADIZIONALE = 13;

    private string $hash;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Questo seeder crea dati di prova: non si esegue in produzione.');
        }
        $anno = anno_corrente() ?? throw new \RuntimeException('Manca l\'anno scolastico corrente.');
        if ($gia = Docente::firstWhere('email', self::SEGNO)) {
            $this->command?->info('La classe articolata di prova c\'è già ('.(Cattedra::with('classe')->firstWhere('docente_id', $gia->id)?->classe->nome ?? 'senza cattedre').'): nessuna modifica.');

            return;
        }
        $this->hash = bcrypt(self::PASSWORD);
        $classe = DB::transaction(fn () => $this->crea($anno));
        CodiciInventati::assegna();
        $this->command?->info("Creata la classe articolata {$classe->nome} con ".count(self::STUDENTI).' studenti. Password di tutte le nuove utenze: '.self::PASSWORD);
    }

    private function utente(string $cognome, string $nome, Ruolo $ruolo): int
    {
        return User::create(['username' => app(Credenziali::class)->username($cognome, $nome), 'cognome' => $cognome, 'nome' => $nome, 'ruolo' => $ruolo, 'password' => $this->hash, 'cambio_password' => false])->id;
    }

    private function crea(AnnoScolastico $anno): Classe
    {
        $cdc = ClasseConcorso::pluck('id', 'codice');
        $docenti = [];
        foreach (self::DOCENTI as $k => [$cognome, $nome, $codice]) {
            $docenti[$k] = Docente::create(['cognome' => $cognome, 'nome' => $nome, 'email' => "articolata.$k@example.org", 'classe_concorso_id' => $cdc[$codice] ?? null, 'tempo_determinato' => false, 'user_id' => $this->utente($cognome, $nome, Ruolo::Docente)]);
        }
        $usate = Classe::where(['anno_scolastico_id' => $anno->id, 'ordine' => 'secondo_grado', 'anno' => 3])->pluck('sezione')->all();
        $sezione = collect([...range('M', 'Z'), ...range('A', 'L')])->first(fn ($s) => ! in_array($s, $usate, true)) ?? '1';
        $aule = array_map(fn ($n) => Aula::create(['nome' => "Aula 3ª $sezione$n", 'tipo' => 'aula', 'posti' => 26, 'classi_insieme' => 1]), ['', ' bis']);
        $indirizzi = Indirizzo::whereIn('codice', ['LI-SCI', 'LI-SCA'])->get()->keyBy('codice');
        $classe = Classe::create(['aula_id' => $aule[0]->id, 'anno_scolastico_id' => $anno->id, 'anno' => 3, 'sezione' => $sezione, 'ordine' => 'secondo_grado', 'indirizzo_id' => $indirizzi['LI-SCI']->id, 'indirizzo' => $indirizzi['LI-SCI']->nome, 'ore_settimanali' => 30,
            'coordinatore_id' => $docenti['lettere']->id, 'segretario_id' => $docenti['biologia']->id]);
        app(Articolazione::class)->crea($classe, [$indirizzi['LI-SCI']->id, $indirizzi['LI-SCA']->id]);
        $gruppi = $classe->gruppi()->get()->keyBy(fn ($g) => $g->indirizzoStudio->codice);

        $materie = Materia::pluck('id', 'nome');
        $cattedre = collect(self::CATTEDRE)->map(fn ($c) => Cattedra::create(['docente_id' => $docenti[$c[1]]->id, 'classe_id' => $classe->id, 'materia_id' => $materie[$c[0]], 'gruppo_id' => $c[2] ? $gruppi[$c[2]]->id : null, 'classe_concorso_id' => $docenti[$c[1]]->classe_concorso_id, 'ore_settimanali' => $c[3]]));
        $alunni = [];
        foreach (self::STUDENTI as $i => $n) {
            [$cognome, $nome] = explode(' ', $n);
            $a = Alunno::create(['cognome' => $cognome, 'nome' => $nome, 'data_nascita' => ($anno->inizio->year - 16).'-'.str_pad((string) ($i % 12 + 1), 2, '0', STR_PAD_LEFT).'-1'.$i % 10, 'luogo_nascita' => 'Città di Esempio', 'religione' => $i % 9 === 5 ? 'uscita' : 'avvale', 'user_id' => $this->utente($cognome, $nome, Ruolo::Studente)]);
            Iscrizione::create(['alunno_id' => $a->id, 'classe_id' => $classe->id, 'dal' => $anno->inizio, 'gruppo_id' => $gruppi[$i < self::TRADIZIONALE ? 'LI-SCI' : 'LI-SCA']->id]);
            $g = Genitore::create(['cognome' => $cognome, 'nome' => $i % 2 ? 'Monica' : 'Sergio', 'user_id' => $this->utente($cognome, $i % 2 ? 'Monica' : 'Sergio', Ruolo::Genitore)]);
            $g->alunni()->attach($a->id, ['parentela' => $i % 2 ? 'madre' : 'padre']);
            $alunni[] = $a;
        }
        $orario = $this->orario($cattedre, $aule, $materie['Scienze motorie e sportive']);
        $this->attivita($anno, $classe, $cattedre, $orario, $alunni);

        return $classe;
    }

    /** I docenti e le aule sono nuovi, quindi l'unico conflitto possibile è la palestra: si sceglie un momento in cui ha ancora posto. */
    private function orario($cattedre, array $aule, int $motoria): array
    {
        $settimana = array_map(fn ($r) => explode(' ', $r), self::ORARIO);
        $riga = array_search(true, array_map(fn ($r) => in_array('MOT', $r, true), $settimana), true);
        $palestre = Aula::with('materie:id')->where('attiva', true)->where('tipo', 'palestra')->get()->filter(fn ($a) => $a->materie->isEmpty() || $a->materie->contains('id', $motoria));
        $libera = fn (Aula $p, int $g, int $o) => OrarioLezione::correnti()->where(['aula_id' => $p->id, 'giorno' => $g, 'ora' => $o])->with('cattedra')->get()->unique(fn ($l) => $l->cattedra->classe_id.'-'.$l->cattedra->gruppo_id)->count() < $p->classi_insieme;
        $palestra = null;
        foreach ($palestre as $p) {
            for ($g = 1; $g <= 5; $g++) {
                for ($o = 1; $o <= 5; $o++) {
                    if ($libera($p, $g, $o) && $libera($p, $g, $o + 1)) {
                        $palestra = $p;
                        $altre = array_values(array_diff($settimana[$riga], ['MOT']));
                        array_splice($altre, $o - 1, 0, ['MOT', 'MOT']);
                        [$settimana[$riga], $settimana[$g - 1]] = [$settimana[$g - 1], $altre];
                        if ($riga === $g - 1) {
                            $settimana[$riga] = $altre;
                        }
                        break 3;
                    }
                }
            }
        }
        if (! $palestra) {
            $this->command?->warn('Nessuna palestra libera per due ore: le ore di scienze motorie restano senza locale.');
        }
        $righe = [];
        foreach ($settimana as $g => $giorno) {
            foreach ($giorno as $o => $cella) {
                foreach (explode('+', $cella) as $n => $k) {
                    $aula = $k === 'MOT' ? $palestra : $aule[$n];
                    $righe[$g + 1][] = [$o + 1, $cattedre[$k]];
                    OrarioLezione::create(['cattedra_id' => $cattedre[$k]->id, 'giorno' => $g + 1, 'ora' => $o + 1, 'aula_id' => $aula?->id, 'aula' => $aula ? mb_substr($aula->nome, 0, 40) : null]);
                }
            }
        }

        return $righe;
    }

    /** Lezioni firmate da inizio anno e due voti per materia, ognuno solo per il proprio gruppo. */
    private function attivita(AnnoScolastico $anno, Classe $classe, $cattedre, array $orario, array $alunni): void
    {
        $ieri = today()->subDay()->min($anno->fine);
        $adesso = ['created_at' => now(), 'updated_at' => now()];
        $lezioni = $voti = [];
        for ($g = $anno->inizio->copy(); $g <= $ieri; $g->addDay()) {
            foreach (Chiusura::sospesa($g) ? [] : $orario[$g->dayOfWeekIso] ?? [] as [$ora, $c]) {
                $lezioni[] = ['classe_id' => $classe->id, 'docente_id' => $c->docente_id, 'materia_id' => $c->materia_id, 'gruppo_id' => $c->gruppo_id, 'data' => $g->format('Y-m-d'), 'ora' => $ora, 'tipo' => 'ordinaria', 'argomento' => 'Lezione ed esercizi sul programma.'] + $adesso;
            }
        }
        foreach ([30, 60] as $n => $giorni) {
            $data = Chiusura::prossimaLezione($anno->inizio->copy()->addDays($giorni), false);
            foreach ($data > $ieri ? [] : $cattedre->values() as $k => $c) {
                foreach ($alunni as $i => $a) {
                    if ($c->riguarda($a, $classe)) {
                        $voti[] = ['alunno_id' => $a->id, 'classe_id' => $classe->id, 'materia_id' => $c->materia_id, 'docente_id' => $c->docente_id, 'data' => $data->format('Y-m-d'), 'tipo' => $n ? 'orale' : 'scritto', 'valore' => 5 + ($i + $n + $k) % 5, 'peso' => 100] + $adesso;
                    }
                }
            }
        }
        foreach ([Lezione::class => $lezioni, Voto::class => $voti] as $modello => $righe) {
            foreach (array_chunk($righe, 100) as $blocco) {
                $modello::insert($blocco);
            }
        }
    }
}
