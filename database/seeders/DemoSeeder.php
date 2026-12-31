<?php

namespace Database\Seeders;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\AppuntoPersonale;
use App\Models\Attivita;
use App\Models\AttivitaSostegno;
use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Aule\Regola;
use App\Models\Autorizzazione;
use App\Models\Avviso;
use App\Models\Cattedra;
use App\Models\Chiusura;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\ClasseConcorso;
use App\Models\Consultazione;
use App\Models\Corsi\Griglia;
use App\Models\DisponibilitaColloquio;
use App\Models\Docente;
use App\Models\DocumentoDidattico;
use App\Models\Elezioni\Nomina;
use App\Models\Erasmus\DocenteEtwinning;
use App\Models\Erasmus\Progetto;
use App\Models\EventoAgenda;
use App\Models\EventoPresenza;
use App\Models\Fsl\Struttura;
use App\Models\Genitore;
use App\Models\GruppoClasse;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Indirizzo;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\Magazzino\Articolo;
use App\Models\Magazzino\RichiestaMateriale;
use App\Models\Materia;
use App\Models\Mensa\Dieta;
use App\Models\Mensa\Iscrizione as IscrizioneMensa;
use App\Models\Mensa\Piatto;
use App\Models\Mensa\Turno;
use App\Models\Modello;
use App\Models\Modulo;
use App\Models\OrarioLezione;
use App\Models\Osservazione;
use App\Models\PreferenzaNotifiche;
use App\Models\Protocollo\Corrispondente;
use App\Models\Protocollo\Registrazione;
use App\Models\Richiesta;
use App\Models\Riunione;
use App\Models\ScadenzaDocumento;
use App\Models\Sito\Minisito;
use App\Models\Sostituzione;
use App\Models\Sso\Applicazione;
use App\Models\TipoRiunione;
use App\Models\User;
use App\Models\Voto;
use App\Services\AccessoAtti;
use App\Services\ArchivioProtocollo;
use App\Services\ClasseVirtuale;
use App\Services\ConvenzioniFsl;
use App\Services\CorrezioneQuiz;
use App\Services\Credenziali;
use App\Services\DestinatariCircolare;
use App\Services\Disposizioni;
use App\Services\Documenti;
use App\Services\DocumentiProtocollo;
use App\Services\EducazioneCivica;
use App\Services\Elezioni;
use App\Services\Erasmus\Regole;
use App\Services\Inventario;
use App\Services\Magazzino;
use App\Services\Notifiche;
use App\Services\Protocollo;
use App\Services\Riunioni;
use App\Services\ScuolaLavoro;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/** Scuola inventata per provare il registro. Da non usare in produzione: le password sono note. */
class DemoSeeder extends Seeder
{
    private const PASSWORD = 'Registro2026';

    private const NOMI = ['Alice', 'Andrea', 'Anna', 'Beatrice', 'Bruno', 'Camilla', 'Carlo', 'Chiara', 'Davide', 'Elena', 'Emma', 'Fabio', 'Federico', 'Gaia', 'Giulia', 'Ivan', 'Laura', 'Lorenzo', 'Luca', 'Marta', 'Matteo', 'Nadia', 'Nicola', 'Olga', 'Paolo', 'Rita', 'Sara', 'Simone', 'Teresa', 'Viola'];

    private const COGNOMI = ['Abate', 'Amato', 'Barbieri', 'Basile', 'Bianchi', 'Bruno', 'Caputo', 'Colombo', 'Conti', 'Costa', 'De Luca', 'Esposito', 'Fabbri', 'Ferrari', 'Fontana', 'Gallo', 'Gatti', 'Greco', 'Leone', 'Longo', 'Mancini', 'Marini', 'Martini', 'Monti', 'Moretti', 'Neri', 'Orlando', 'Pellegrini', 'Ricci', 'Rinaldi', 'Riva', 'Romano', 'Russo', 'Sala', 'Santoro', 'Serra', 'Testa', 'Valentini', 'Villa', 'Vitale'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('I dati dimostrativi non si caricano in produzione.');
        }
        if (User::exists()) {
            $this->command?->warn('Esistono già utenti: per ricaricare la demo usare php artisan migrate:fresh --seed --seeder=DemoSeeder.');

            return;
        }
        mt_srand(2026);
        EducazioneCivica::$sospesa = true;
        $this->call(DatiBaseSeeder::class);
        Impostazione::scrivi('modulo_protocollo', '1'); // Una scuola vera parte senza: qui serve a mostrarlo con documenti inventati.
        foreach (['istituto_nome' => 'Istituto di Istruzione Superiore "Esempio"', 'istituto_codice' => 'XXIS000000', 'istituto_indirizzo' => 'Via della Scuola 1', 'istituto_comune' => '00100 Città di Esempio', 'istituto_email' => 'segreteria@example.org', 'istituto_dirigente' => 'Prof.ssa Livia Dirigente'] as $k => $v) {
            Impostazione::scrivi($k, $v);
        }

        $y = today()->month >= 8 ? today()->year : today()->year - 1;
        $anno = AnnoScolastico::create(['nome' => $y.'/'.($y + 1), 'inizio' => "$y-09-14", 'fine' => ($y + 1).'-06-08', 'corrente' => true]);
        $anno->periodi()->createMany([
            ['nome' => 'Primo quadrimestre', 'inizio' => "$y-09-14", 'fine' => ($y + 1).'-01-31'],
            ['nome' => 'Secondo quadrimestre', 'inizio' => ($y + 1).'-02-01', 'fine' => ($y + 1).'-06-08', 'finale' => true],
        ]);
        Chiusura::create(['dal' => "$y-12-23", 'al' => ($y + 1).'-01-06', 'descrizione' => 'Vacanze di Natale']);

        $this->utente('dirigente', 'Dirigente', 'Livia', Ruolo::Dirigente);
        $this->utente('segreteria', 'Segreteria', 'Franco', Ruolo::Segreteria);

        $cdc = ClasseConcorso::pluck('id', 'codice');
        $docenti = [];
        foreach ([['italiano', 'Manzi', 'Clara', 'A-11'], ['matematica', 'Volpi', 'Sergio', 'A-27'], ['inglese', 'Barone', 'Irene', 'A-22'], ['storia', 'Ferri', 'Aldo', 'A-19'], ['scienze', 'Pace', 'Silvia', 'A-50'], ['arte', 'Donati', 'Ugo', 'A-01'], ['motoria', 'Sorrentino', 'Lucia', 'A-48'], ['religione', 'Benedetti', 'Marco', 'IRC'], ['supplente', 'Rizzi', 'Noemi', 'A-22']] as [$u, $c, $n, $codice]) {
            $vice = $u === 'storia';
            $docenti[$u] = Docente::create(['cognome' => $c, 'nome' => $n, 'email' => "$u@example.org", 'classe_concorso_id' => $cdc[$codice], 'tempo_determinato' => $u === 'supplente',
                'user_id' => $this->utente($vice ? 'vicedirigente' : "docente.$u", $c, $n, $vice ? Ruolo::Vicedirigente : Ruolo::Docente)->id]);
        }
        $docenti['supplente']->contratti()->create(['tipo' => 'termine_attivita', 'dal' => "$y-10-01", 'al' => ($y + 1).'-06-30', 'ore_settimanali' => 18, 'graduatoria' => 'GPS1', 'classe_concorso_id' => $cdc['A-22'], 'docente_sostituito_id' => $docenti['inglese']->id]);

        $m = Materia::pluck('id', 'sigla');
        // Chi insegna che cosa; ore e materie di ogni anno vengono dal quadro orario del liceo scientifico.
        $insegna = ['ITA' => 'italiano', 'LAT' => 'italiano', 'GST' => 'italiano', 'STO' => 'storia', 'FIL' => 'storia', 'MAT' => 'matematica', 'FIS' => 'matematica', 'ING' => 'inglese', 'SCI' => 'scienze', 'ART' => 'arte', 'MOT' => 'motoria', 'IRC' => 'religione'];
        $indirizzo = Indirizzo::where('codice', 'LI-SCI')->first();
        $sigle = Materia::pluck('sigla', 'nome');
        $aule = [];
        foreach ([['Aula 1', 'aula', 26, 1], ['Aula 2', 'aula', 28, 1], ['Aula 3', 'aula', 24, 1], ['Laboratorio di scienze', 'laboratorio', 28, 1], ['Palestra', 'palestra', 56, 2]] as [$n, $t, $posti, $insieme]) {
            $aule[] = Aula::create(['nome' => $n, 'tipo' => $t, 'posti' => $posti, 'classi_insieme' => $insieme]);
        }
        $aule[3]->materie()->attach($m['SCI']);
        $aule[4]->materie()->attach($m['MOT']);
        $occupati = [];
        $indice = 0;
        foreach ([[1, 'A'], [3, 'A'], [5, 'A']] as $posizione => [$a, $sez]) {
            $classe = Classe::create(['aula_id' => $aule[$posizione]->id, 'anno_scolastico_id' => $anno->id, 'anno' => $a, 'sezione' => $sez, 'ordine' => 'secondo_grado', 'indirizzo_id' => $indirizzo->id, 'indirizzo' => $indirizzo->nome, 'ore_settimanali' => $indirizzo->oreAnno($a),
                'coordinatore_id' => $docenti[$a === 3 ? 'matematica' : 'italiano']->id, 'segretario_id' => $docenti['scienze']->id]);
            $cattedre = [];
            foreach ($indirizzo->quadro($a) as $q) {
                [$sigla, $ore] = [$sigle[$q->materia], $q->oreProposte($a)];
                $chi = $insegna[$sigla];
                $cattedre[$sigla] = Cattedra::create(['docente_id' => $docenti[$chi]->id, 'classe_id' => $classe->id, 'materia_id' => $m[$sigla], 'classe_concorso_id' => $docenti[$chi]->classe_concorso_id, 'ore_settimanali' => $ore, 'ore_speciali' => $sigla === 'SCI' ? 1 : null]);
                for ($g = 1, $messe = 0; $g <= 5 && $messe < $ore; $g++) {
                    for ($o = 1; $o <= 6; $o++) {
                        if (! isset($occupati["c$classe->id-$g-$o"]) && ! isset($occupati["$chi-$g-$o"])) {
                            OrarioLezione::create(['cattedra_id' => $cattedre[$sigla]->id, 'giorno' => $g, 'ora' => $o, 'aula_id' => $sigla === 'MOT' ? $aule[4]->id : $classe->aula_id]);
                            $occupati["c$classe->id-$g-$o"] = $occupati["$chi-$g-$o"] = true;
                            $messe++;
                            break;
                        }
                    }
                }
            }
            $alunni = [];
            for ($i = 0; $i < 12; $i++, $indice++) {
                $cognome = self::COGNOMI[$indice % count(self::COGNOMI)];
                $nome = self::NOMI[($indice * 7) % count(self::NOMI)];
                $primo = $i === 0;
                $alunno = Alunno::create(['cognome' => $cognome, 'nome' => $nome, 'matricola' => 'M'.str_pad($indice + 1, 5, '0', STR_PAD_LEFT), 'data_nascita' => ($y - 13 - $a).'-'.str_pad(1 + $i % 12, 2, '0', STR_PAD_LEFT).'-15', 'luogo_nascita' => 'Città di Esempio', 'irc' => $i % 5 !== 4,
                    'user_id' => $this->utente('studente'.($indice + 1), $cognome, $nome, Ruolo::Studente)->id]);
                Iscrizione::create(['alunno_id' => $alunno->id, 'classe_id' => $classe->id, 'dal' => $anno->inizio]);
                $genitore = Genitore::create(['cognome' => $cognome, 'nome' => self::NOMI[($indice * 11 + 3) % count(self::NOMI)], 'email' => 'genitore'.($indice + 1).'@example.org', 'user_id' => $this->utente('genitore'.($indice + 1), $cognome, self::NOMI[($indice * 11 + 3) % count(self::NOMI)], Ruolo::Genitore)->id]);
                $genitore->alunni()->attach($alunno->id, ['parentela' => 'genitore']);
                $alunni[] = $alunno;
            }
            $this->attivita($classe, $cattedre, $alunni, $anno);
        }

        // Il genitore 1 ha un secondo figlio in un'altra classe.
        Genitore::first()->alunni()->attach(Alunno::skip(12)->first()->id, ['parentela' => 'genitore']);

        $this->elezioneClasse($classe->newQuery()->orderBy('anno')->first(), $anno);

        // La supplente copre la terza al posto della titolare di inglese.
        $inglese = Cattedra::where('docente_id', $docenti['inglese']->id)->whereHas('classe', fn ($q) => $q->where('anno', 3))->first();
        Sostituzione::create(['cattedra_id' => $inglese->id, 'supplente_id' => $docenti['supplente']->id, 'dal' => "$y-10-01", 'al' => ($y + 1).'-06-30']);

        for ($i = 1; $i <= 3; $i++) {
            DisponibilitaColloquio::create(['docente_id' => $docenti['matematica']->id, 'data' => today()->addWeeks($i)->startOfWeek()->addDays(2), 'inizio' => '15:00', 'fine' => '16:00', 'posti' => 4, 'luogo' => 'Aula ricevimento']);
        }
        $autore = User::firstWhere('username', 'dirigente');
        foreach ([['Assemblea di istituto', 'Si comunica che è convocata l\'assemblea di istituto. Le lezioni si svolgono regolarmente fino alla terza ora.', ['tutti'], false], ['Convocazione del Collegio dei docenti', 'Il Collegio dei docenti è convocato in aula magna alle ore 15:00.', ['docenti'], true]] as $n => [$titolo, $testo, $gruppi, $conferma]) {
            $c = Circolare::create(['anno_scolastico_id' => $anno->id, 'tipo' => 'circolare', 'numero' => $n + 1, 'titolo' => $titolo, 'testo' => $testo, 'autore_id' => $autore->id, 'pubblicata_il' => now()->subDays(3 - $n), 'richiede_conferma' => $conferma]);
            $c->regole()->createMany(array_map(fn ($g) => ['gruppo' => $g], $gruppi));
            app(DestinatariCircolare::class)->aggiorna($c);
        }
        $this->teatro($anno, $docenti, $aule[3]);
        $this->riunioni($anno);
        $this->documenti($anno);
        $this->famiglie($anno, $docenti);
        $this->articolata($anno, $docenti, $aule[4]);
        $this->elezioneIstituto();
        $this->avvisi();
        $this->protocollo();
        $this->accessoAtti();
        $this->scuolaLavoro($anno);
        $this->minisiti();
        $this->erasmus($anno);
        $this->disegnoAule();
        $this->classeVirtuale($docenti);
        $this->magazzino($docenti, $aule[3]);
        $this->inventario($aule[3]);
        $this->mensa($anno);
        $this->command?->info('Demo pronta. Password di tutti gli utenti: '.self::PASSWORD);
        if (! app()->runningUnitTests()) {
            // I test usano nomi fissi (docente.italiano, studente1...); fuori dai test valgono quelli reali.
            app(Credenziali::class)->uniforma([Ruolo::Studente, Ruolo::Genitore, Ruolo::Docente, Ruolo::Vicedirigente]);
            Docente::whereIn('cognome', ['Barone', 'Pace', 'Donati', 'Ferri'])->update(['ore_disposizione' => 3]);
            app(Disposizioni::class)->colloca();
            $this->appEsempio();
        }
        EducazioneCivica::$sospesa = false;
        EducazioneCivica::allineaTutte();
        CodiciInventati::assegna();
    }

    /**
     * 3ª C articolata: otto studenti, metà del liceo scientifico e metà di scienze applicate.
     * Le materie comuni si fanno insieme, le altre in contemporanea; ci sono anche le diverse scelte su religione e il sostegno.
     */
    private function articolata(AnnoScolastico $anno, array $docenti, Aula $palestra): void
    {
        $cdc = ClasseConcorso::pluck('id', 'codice');
        $m = Materia::pluck('id', 'sigla');
        foreach ([['lettere', 'Grassi', 'Elisa', 'A-11'], ['fisica', 'Zanetti', 'Paola', 'A-27'], ['informatica', 'Conte', 'Diego', 'A-41'], ['biologia', 'Lupi', 'Marina', 'A-50'], ['sostegno', 'Fiore', 'Dora', 'ADSS']] as [$u, $c, $n, $codice]) {
            $docenti[$u] = Docente::create(['cognome' => $c, 'nome' => $n, 'email' => "$u@example.org", 'classe_concorso_id' => $cdc[$codice], 'tempo_determinato' => false, 'user_id' => $this->utente("docente.$u", $c, $n, Ruolo::Docente)->id]);
        }
        [$aula, $altra] = [Aula::create(['nome' => 'Aula 4', 'tipo' => 'aula', 'posti' => 24, 'classi_insieme' => 1]), Aula::create(['nome' => 'Aula 5', 'tipo' => 'aula', 'posti' => 16, 'classi_insieme' => 1])];
        $indirizzi = Indirizzo::whereIn('codice', ['LI-SCI', 'LI-SCA'])->get()->keyBy('codice');
        $classe = Classe::create(['aula_id' => $aula->id, 'anno_scolastico_id' => $anno->id, 'anno' => 3, 'sezione' => 'C', 'ordine' => 'secondo_grado', 'indirizzo_id' => $indirizzi['LI-SCI']->id, 'indirizzo' => $indirizzi['LI-SCI']->nome, 'ore_settimanali' => 30,
            'coordinatore_id' => $docenti['lettere']->id, 'segretario_id' => $docenti['biologia']->id]);
        $gruppi = [
            'A' => GruppoClasse::create(['classe_id' => $classe->id, 'nome' => 'Scientifico', 'indirizzo_id' => $indirizzi['LI-SCI']->id, 'ore_settimanali' => 30]),
            'B' => GruppoClasse::create(['classe_id' => $classe->id, 'nome' => 'Scienze applicate', 'indirizzo_id' => $indirizzi['LI-SCA']->id, 'ore_settimanali' => 30]),
        ];
        // Sigla nell'orario => materia, docente, gruppo, ore.
        $cattedre = [];
        foreach (['ITA' => ['ITA', 'lettere', null, 4], 'MAT' => ['MAT', 'fisica', null, 4], 'FIS' => ['FIS', 'fisica', null, 3], 'ING' => ['ING', 'inglese', null, 3], 'STO' => ['STO', 'storia', null, 2], 'ART' => ['ART', 'arte', null, 2], 'MOT' => ['MOT', 'motoria', null, 2],
            'IRC' => ['IRC', 'religione', null, 1], 'ALT' => ['ALT', 'informatica', null, 1], 'LAT' => ['LAT', 'lettere', 'A', 3], 'FIL' => ['FIL', 'storia', 'A', 3], 'SCI' => ['SCI', 'scienze', 'A', 3],
            'FI2' => ['FIL', 'storia', 'B', 2], 'INF' => ['INF', 'informatica', 'B', 2], 'SC2' => ['SCI', 'biologia', 'B', 5]] as $k => [$sigla, $chi, $g, $ore]) {
            $cattedre[$k] = Cattedra::create(['docente_id' => $docenti[$chi]->id, 'classe_id' => $classe->id, 'materia_id' => $m[$sigla], 'gruppo_id' => $g ? $gruppi[$g]->id : null, 'classe_concorso_id' => $docenti[$chi]->classe_concorso_id, 'ore_settimanali' => $ore]);
        }
        $sostegno = Cattedra::create(['docente_id' => $docenti['sostegno']->id, 'classe_id' => $classe->id, 'materia_id' => $m['SOS'], 'tipo' => 'sostegno', 'classe_concorso_id' => $cdc['ADSS'], 'ore_settimanali' => 5]);
        foreach (['IRC+ALT SCI+SC2 ART ING STO STO', 'ART MOT MOT ING FIL+INF FIL+INF', 'ITA ITA SCI+FI2 FIL+SC2 SCI+FI2 ING', 'ITA ITA MAT MAT FIS LAT+SC2', 'MAT MAT FIS FIS LAT+SC2 LAT+SC2'] as $g => $riga) {
            foreach (explode(' ', $riga) as $o => $cella) {
                foreach (explode('+', $cella) as $n => $k) {
                    OrarioLezione::create(['cattedra_id' => $cattedre[$k]->id, 'giorno' => $g + 1, 'ora' => $o + 1, 'aula_id' => $k === 'MOT' ? $palestra->id : ($n ? $altra->id : $aula->id)]);
                }
            }
            OrarioLezione::create(['cattedra_id' => $sostegno->id, 'giorno' => $g + 1, 'ora' => 3, 'aula_id' => $aula->id]);
        }
        $alunni = [];
        foreach (['avvale', 'alternativa', 'avvale', 'avvale', 'avvale', 'uscita', 'avvale', 'libero'] as $i => $religione) {
            $n = 37 + $i;
            [$cognome, $nome] = [self::COGNOMI[($n - 1) % count(self::COGNOMI)], self::NOMI[($n * 7) % count(self::NOMI)]];
            $a = Alunno::create(['cognome' => $cognome, 'nome' => $nome, 'matricola' => 'M'.str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'data_nascita' => ($anno->inizio->year - 16).'-0'.($i + 1).'-15', 'luogo_nascita' => 'Città di Esempio', 'religione' => $religione, 'user_id' => $this->utente("studente$n", $cognome, $nome, Ruolo::Studente)->id]);
            Iscrizione::create(['alunno_id' => $a->id, 'classe_id' => $classe->id, 'dal' => $anno->inizio, 'gruppo_id' => $gruppi[$i < 4 ? 'A' : 'B']->id]);
            $g = Genitore::create(['cognome' => $cognome, 'nome' => 'Paola', 'email' => "genitore$n@example.org", 'user_id' => $this->utente("genitore$n", $cognome, 'Paola', Ruolo::Genitore)->id]);
            $g->alunni()->attach($a->id, ['parentela' => 'madre']);
            $alunni[] = $a;
        }
        $alunni[2]->update(['bes' => 'L104']);
        $sostegno->alunniSeguiti()->attach($alunni[2]->id);

        $ieri = today()->subDay()->min($anno->fine);
        $adesso = ['created_at' => now(), 'updated_at' => now()];
        $orario = OrarioLezione::with('cattedra')->whereRelation('cattedra', 'classe_id', $classe->id)->get()->groupBy('giorno');
        $lezioni = $voti = [];
        for ($g = $anno->inizio->copy(); $g <= $ieri; $g->addDay()) {
            foreach ($g->isWeekend() || Chiusura::sospesa($g) ? [] : $orario[$g->dayOfWeekIso] ?? [] as $o) {
                $lezioni[] = ['classe_id' => $classe->id, 'docente_id' => $o->cattedra->docente_id, 'materia_id' => $o->cattedra->materia_id, 'gruppo_id' => $o->cattedra->gruppo_id, 'data' => $g->format('Y-m-d'), 'ora' => $o->ora, 'tipo' => $o->cattedra->tipo === 'sostegno' ? 'sostegno' : 'ordinaria', 'argomento' => $o->cattedra->tipo === 'sostegno' ? null : 'Lezione ed esercizi sul programma.'] + $adesso;
            }
        }
        foreach ([30, 60] as $n => $giorni) {
            $data = Chiusura::prossimaLezione($anno->inizio->copy()->addDays($giorni), false);
            foreach ($data > $ieri ? [] : $cattedre as $c) {
                foreach ($alunni as $i => $a) {
                    if ($c->load('materia')->riguarda($a)) {
                        $voti[] = ['alunno_id' => $a->id, 'classe_id' => $classe->id, 'materia_id' => $c->materia_id, 'docente_id' => $c->docente_id, 'data' => $data->format('Y-m-d'), 'tipo' => $n ? 'orale' : 'scritto', 'valore' => 5 + ($i + $n + $c->id) % 5, 'peso' => 100] + $adesso;
                    }
                }
            }
        }
        foreach ([Lezione::class => $lezioni, Voto::class => $voti] as $modello => $righe) {
            foreach (array_chunk($righe, 100) as $blocco) {
                $modello::insert($blocco);
            }
        }
        if ($ieri > $anno->inizio) {
            foreach ([5 => 'assenza', 2 => 'ritardo'] as $i => $tipo) {
                EventoPresenza::create(['alunno_id' => $alunni[$i]->id, 'classe_id' => $classe->id, 'data' => Chiusura::prossimaLezione($anno->inizio->copy()->addDays(6), false), 'tipo' => $tipo, 'ora' => $tipo === 'ritardo' ? 2 : null]);
            }
            foreach ([['Schema con parole chiave sulla lezione di arte, poi lettura guidata.', true], ['Ripasso delle formule con la mappa; ha lavorato da solo per venti minuti.', false]] as $i => [$testo, $famiglia]) {
                AttivitaSostegno::create(['alunno_id' => $alunni[2]->id, 'classe_id' => $classe->id, 'docente_id' => $docenti['sostegno']->id, 'data' => $anno->inizio->copy()->addWeeks($i + 1), 'ora' => 3, 'testo' => $testo, 'visibile_famiglia' => $famiglia]);
            }
        }
        $prossima = Chiusura::prossimaLezione(sabato: false);
        foreach (['LAT' => 'Versione a pagina 40', 'INF' => 'Completare il programma'] as $k => $titolo) {
            EventoAgenda::create(['classe_id' => $classe->id, 'gruppo_id' => $cattedre[$k]->gruppo_id, 'materia_id' => $cattedre[$k]->materia_id, 'autore_id' => $docenti[$k === 'LAT' ? 'lettere' : 'informatica']->user_id, 'tipo' => 'compito', 'data' => $prossima, 'titolo' => $titolo]);
        }
    }

    /** Un'app riconosciuta per provare le API, che restano spente finché il dirigente non le accende. */
    private function appEsempio(): void
    {
        Applicazione::create(['nome' => 'App di esempio', 'tipo' => 'app', 'client_id' => 'app-di-esempio', 'segreto' => '', 'ritorni' => ['http://127.0.0.1/accesso'], 'ruoli' => array_column(Ruolo::cases(), 'value'), 'attiva' => true]);
    }

    /** Qualche avviso da leggere e un genitore che ha già confermato l'email e scelto che cosa ricevere. */
    private function avvisi(): void
    {
        $genitore = User::firstWhere('username', 'genitore1');
        $genitore->update(['email' => 'genitore1@example.org', 'email_verificata_il' => now()]);
        PreferenzaNotifiche::create(['user_id' => $genitore->id, 'email' => ['circolare', 'verifica', 'colloquio']]);
        $notifiche = app(Notifiche::class);
        $circolare = Circolare::whereNotNull('pubblicata_il')->latest('id')->first();
        $notifiche->invia($circolare->destinatari()->pluck('users.id'), 'circolare', "{$circolare->protocollo}: {$circolare->titolo}", '', route('circolari.show', $circolare));
        $notifiche->invia([$genitore, User::firstWhere('username', 'studente1')], 'verifica', 'Verifica per il '.today()->addDays(5)->format('d/m/Y'), 'Matematica - Equazioni', route('avvisi.agenda', Classe::first()));
    }

    /** Un consiglio di classe da svolgere, uno già in calendario e un collegio concluso con una delibera. */
    private function riunioni(AnnoScolastico $anno): void
    {
        $servizio = app(Riunioni::class);
        $crea = function (string $tipo, $data, string $inizio, string $fine, ?Classe $classe = null) use ($anno, $servizio) {
            $t = TipoRiunione::firstWhere('nome', $tipo);
            $r = Riunione::create(['anno_scolastico_id' => $anno->id, 'tipo_id' => $t->id, 'titolo' => $tipo.($classe ? ' - '.$classe->nome : ''), 'classe_id' => $classe?->id, 'data' => $data, 'inizio' => $inizio, 'fine' => $fine, 'luogo' => 'Aula magna', 'autore_id' => User::firstWhere('username', 'dirigente')->id]);
            foreach (explode("\n", $t->odg) as $i => $p) {
                $r->punti()->create(['ordine' => $i + 1, 'titolo' => $p]);
            }
            $servizio->componi($r);

            return $r->fresh();
        };
        $classi = Classe::orderBy('anno')->get();
        $servizio->convoca($crea('Consiglio di classe', today(), '15:00', '16:00', $classi[0]));
        $crea('Consiglio di classe', today()->addDays(7), '15:00', '16:00', $classi[1]);
        $c = $crea('Collegio dei docenti', today()->subDays(7), '17:00', '18:30');
        $servizio->convoca($c);
        $c->partecipanti()->where('nome', 'like', 'Manzi%')->update(['ruolo' => 'segretario']);
        $c->partecipanti()->reorder()->update(['presenza' => 'presente']);
        $c->delibere()->create(['numero' => 1, 'punto_id' => $c->punti()->first()->id, 'oggetto' => 'Approvazione del verbale precedente', 'testo' => 'Il Collegio approva il verbale della seduta precedente.', 'favorevoli' => 9, 'contrari' => 0, 'astenuti' => 1]);
        $c->update(['stato' => 'in_corso', 'aperta_alle' => '17:00', 'chiusa_alle' => '18:20']);
        $c->update(['verbale' => $servizio->verbale($c)]);
        $servizio->chiudi($c->fresh());
    }

    /** Documenti dei docenti in stati diversi, osservazioni, un appunto personale e gli incarichi. */
    private function documenti(AnnoScolastico $anno): void
    {
        $utente = fn (string $u) => User::firstWhere('username', $u)->id;
        [$prima, , $quinta] = Classe::orderBy('anno')->get()->all();
        foreach (['piano_lavoro' => $anno->inizio->copy()->addDays(75), 'documento_maggio' => $anno->fine->copy()->setDate($anno->fine->year, 5, 15), 'programma_svolto' => $anno->fine, 'relazione_finale' => $anno->fine] as $tipo => $data) {
            ScadenzaDocumento::create(['anno_scolastico_id' => $anno->id, 'tipo' => $tipo, 'data' => $data]);
        }
        $servizio = app(Documenti::class);
        $cattedre = Cattedra::with(['docente', 'materia', 'classe'])->where('classe_id', $prima->id)->get()->keyBy('materia.sigla');
        $testo = '<h2>Piano di lavoro annuale</h2><h3>Obiettivi</h3><p>Consolidare il metodo di studio e le conoscenze di base.</p><h3>Verifiche</h3><p>Due prove scritte e due orali per periodo.</p>';
        foreach (['ITA' => ['stato' => 'approvato', 'consegnato_il' => now()->subDays(20), 'esaminato_il' => now()->subDays(15), 'esaminato_da' => $utente('dirigente')], 'MAT' => ['stato' => 'consegnato', 'consegnato_il' => now()->subDays(2)], 'SCI' => ['stato' => 'restituito', 'consegnato_il' => now()->subDays(9), 'esaminato_il' => now()->subDays(6), 'esaminato_da' => $utente('dirigente'), 'osservazioni' => 'Aggiungere le attività di laboratorio.']] as $sigla => $dati) {
            $servizio->crea('piano_lavoro', $prima, $cattedre[$sigla], $cattedre[$sigla]->docente->user_id)->update($dati + ['testo' => $testo]);
        }
        $servizio->crea('documento_maggio', $quinta, null, $quinta->coordinatore->user_id);
        $alunni = Alunno::whereHas('iscrizioni', fn ($q) => $q->where('classe_id', $prima->id))->orderBy('id')->limit(2)->get();
        Osservazione::create(['classe_id' => $prima->id, 'alunno_id' => $alunni[0]->id, 'autore_id' => $utente('docente.italiano'), 'data' => today()->subDays(3), 'testo' => 'Interviene con domande pertinenti e aiuta i compagni.', 'visibile_famiglia' => true]);
        Osservazione::create(['classe_id' => $prima->id, 'alunno_id' => $alunni[1]->id, 'autore_id' => $utente('docente.matematica'), 'data' => today()->subDays(2), 'testo' => 'Svolge i compiti in modo discontinuo: sentire la famiglia al colloquio.']);
        Osservazione::create(['classe_id' => $prima->id, 'autore_id' => $utente('docente.italiano'), 'data' => today()->subDay(), 'testo' => 'La classe lavora bene in gruppo.']);
        AppuntoPersonale::create(['classe_id' => $prima->id, 'user_id' => $utente('docente.italiano'), 'data' => today(), 'testo' => 'Portare le fotocopie del racconto.']);
        foreach ([['responsabile_bes', 'docente.motoria'], ['consiglio_istituto', 'docente.scienze'], ['consiglio_istituto', 'genitore1'], ['rsu', 'docente.arte']] as $i) {
            Incarico::create(['anno_scolastico_id' => $anno->id, 'tipo' => $i[0], 'user_id' => $utente($i[1]), 'classe_id' => $i[2] ?? null, 'dal' => $anno->inizio, 'autore_id' => $utente('dirigente')]);
        }
    }

    /** Richieste, un'autorizzazione da firmare e due consultazioni: una anonima già chiusa e una aperta. */
    private function famiglie(AnnoScolastico $anno, array $docenti): void
    {
        $moduli = Modulo::whereNotNull('codice')->get()->keyBy('codice');
        $dirigente = User::firstWhere('username', 'dirigente');
        $invia = function (string $codice, string $autore, ?int $alunno, array $risposte, array $altro = [], ?string $esito = null) use ($moduli, $anno, $dirigente) {
            $u = User::firstWhere('username', $autore);
            $m = $moduli[$codice];
            $r = Richiesta::create($altro + ['anno_scolastico_id' => $anno->id, 'modulo_id' => $m->id, 'autore_id' => $u->id, 'alunno_id' => $alunno, 'classe_id' => $alunno ? Alunno::find($alunno)->classe->id : null, 'titolo' => $m->nome, 'codice' => $codice, 'campi' => $m->campi, 'risposte' => $risposte, 'al' => $altro['dal'] ?? null]);
            $r->passaggi()->create(['stato' => 'inviata', 'user_id' => $u->id]);
            if ($esito) {
                $r->segna($esito, null, $dirigente);
            }
        };
        $oggi = Chiusura::prossimaLezione(today()->subDay(), false);
        $lezione = Chiusura::prossimaLezione($oggi, false);
        $invia('uscita', 'genitore1', 1, ['motivo' => 'Visita dal dentista', 'ritiro' => 'La madre'], ['dal' => $oggi, 'verso' => 'uscita', 'ora' => 4], 'accolta');
        $invia('entrata', 'genitore2', 2, ['motivo' => 'Impegno familiare'], ['dal' => $lezione, 'verso' => 'entrata', 'ora' => 2]);
        $invia('deroga', 'genitore3', 3, ['motivo' => 'Orario dell\'autobus', 'impegno' => true], ['dal' => $anno->inizio, 'al' => $anno->fine, 'verso' => 'uscita', 'ora' => 5], 'accolta');
        $invia('generica', 'studente25', 25, ['oggetto' => 'Copia di un attestato', 'testo' => 'Vorrei una copia dell\'attestato del corso dello scorso anno.']);
        $prima = Classe::orderBy('anno')->first();
        $invia(Modulo::EVACUAZIONE, 'docente.italiano', null, ['allarme' => '10:05', 'arrivo' => '10:09', 'punto' => 'Cortile nord', 'presenti' => 12, 'dispersi' => 0, 'feriti' => 0], ['classe_id' => $prima->id, 'dal' => today()->subDays(7)]);

        $a = Autorizzazione::create(['anno_scolastico_id' => $anno->id, 'autore_id' => $docenti['arte']->user_id, 'tipo' => 'uscita', 'titolo' => 'Museo di scienze naturali', 'dal' => $g = Chiusura::prossimaLezione($lezione, false), 'al' => $g, 'inizio' => '08:30', 'fine' => '13:00', 'luogo' => 'Museo civico', 'costo' => 6.5, 'scadenza' => $lezione, 'testo' => str_replace('indicazioni utili: ', 'indicazioni utili: visita guidata alle sale di geologia. Portare acqua e scarpe comode.', Modello::predefinito('autorizzazione')->testo), 'classi' => [$prima->id], 'singoli' => [13], 'pubblicata_il' => now()]);
        $a->accompagnatori()->attach([$docenti['arte']->id, $docenti['scienze']->id]);
        $a->componi();
        foreach ([2 => true, 3 => true, 4 => false, 5 => true] as $alunno => $esito) {
            $a->risposte()->create(['alunno_id' => $alunno, 'user_id' => User::firstWhere('username', "genitore$alunno")->id, 'come' => 'genitore', 'esito' => $esito]);
        }

        $domanda = fn (string $id, string $tipo, string $testo, array $opzioni = [], bool $obbligatorio = true) => ['id' => $id, 'tipo' => $tipo, 'etichetta' => $testo, 'obbligatorio' => $obbligatorio, 'opzioni' => $opzioni, 'registro' => false, 'fisso' => false];
        $crea = fn (array $dati) => Consultazione::create($dati + ['anno_scolastico_id' => $anno->id, 'autore_id' => $dirigente->id, 'ruoli' => ['genitori'], 'classi' => [], 'soglia' => 5]);
        $c = $crea(['titolo' => 'Servizi della scuola', 'anonima' => true, 'per_classe' => true, 'esiti_pubblici' => true, 'apre' => today()->subDays(10), 'chiude' => today()->addDay(),
            'domande' => [$domanda('servizi', 'multipla', 'Quali servizi usate?', ['Biblioteca', 'Sportello di ascolto', 'Corsi pomeridiani']), $domanda('giudizio', 'scala5', 'Quanto siete soddisfatti?', ['Per niente', 'Molto']), $domanda('idee', 'area', 'Che cosa migliorereste?', [], false)]]);
        $c->pubblica($c->calcolaDestinatari());
        foreach (range(1, 22) as $i) {
            $c->rispondi(User::firstWhere('username', "genitore$i"), array_filter(['servizi' => $i % 3 ? ['Biblioteca'] : ['Biblioteca', 'Corsi pomeridiani'], 'giudizio' => 2 + $i % 4, 'idee' => $i % 4 ? null : 'Più posti nei corsi del pomeriggio.']));
        }
        $c->update(['chiusa_il' => now()]);
        $c->consolida();
        $aperta = $crea(['titolo' => 'Colloqui pomeridiani', 'anonima' => false, 'ruoli' => ['genitori', 'docenti'], 'apre' => today(), 'chiude' => today()->addDays(10), 'domande' => [$domanda('giorno', 'scelta', 'Quale giorno preferite?', ['Martedì', 'Mercoledì', 'Giovedì'])]]);
        $aperta->pubblica($aperta->calcolaDestinatari());
    }

    /** Laboratorio di teatro con studenti di classi diverse in due gruppi e qualche incontro già svolto. */
    private function teatro(AnnoScolastico $anno, array $docenti, Aula $aula): void
    {
        $a = Attivita::create(['anno_scolastico_id' => $anno->id, 'titolo' => 'Laboratorio di teatro', 'categoria' => 'Teatro', 'descrizione' => 'Dalla lettura del testo alla messa in scena.', 'referente_id' => $docenti['arte']->id, 'dal' => $anno->inizio, 'al' => $anno->fine, 'ore_previste' => 30]);
        $a->docenti()->attach($docenti['motoria']);
        $gruppi = [$a->gruppi()->create(['nome' => 'Attori']), $a->gruppi()->create(['nome' => 'Scenografia'])];
        $ids = [1, 2, 3, 13, 14, 15, 25, 26];
        foreach ($ids as $i => $id) {
            $a->alunni()->attach($id, ['gruppo_id' => $gruppi[$i % 2]->id]);
        }
        for ($s = -3; $s <= 2; $s++) {
            $g = today()->startOfWeek()->addWeeks($s)->addDays(2);
            if ($g < $anno->inizio || $g > $anno->fine || Chiusura::sospesa($g)) {
                continue;
            }
            $svolto = $g < today();
            $i = $a->incontri()->create(['data' => $g, 'inizio' => '14:30', 'fine' => '16:30', 'aula_id' => $aula->id, 'argomento' => $svolto ? 'Lettura ed esercizi di voce' : null, 'registrato_il' => $svolto ? $g : null, 'docente_id' => $svolto ? $docenti['arte']->id : null]);
            foreach ($svolto ? $ids : [] as $n => $id) {
                $i->presenze()->create(['alunno_id' => $id, 'minuti' => $n === 7 || ($n + $s) % 6 === 0 ? 0 : 120]);
            }
        }
    }

    private static ?string $hash = null;

    /**
     * Formazione scuola-lavoro: referenti, tre strutture (convenzione attiva, in scadenza e da firmare digitalmente),
     * un percorso in corso, ore degli anni passati per la quinta e la sicurezza per la terza. Il teatro dà ore per presenza.
     */
    private function scuolaLavoro(AnnoScolastico $anno): void
    {
        $servizio = app(ScuolaLavoro::class);
        $convenzioni = app(ConvenzioniFsl::class);
        $chi = fn (string $u) => User::firstWhere('username', $u);
        $y = $anno->inizio->year;
        [$terza, $quinta] = [Classe::firstWhere(['anno' => 3, 'sezione' => 'A']), Classe::firstWhere('anno', 5)];
        Incarico::create(['anno_scolastico_id' => $anno->id, 'tipo' => 'fsl_istituto', 'user_id' => $chi('docente.informatica')->id, 'dal' => $anno->inizio, 'autore_id' => $chi('dirigente')->id]);
        Incarico::create(['anno_scolastico_id' => $anno->id, 'tipo' => 'fsl_classe', 'user_id' => $chi('docente.inglese')->id, 'classe_id' => $quinta->id, 'dal' => $anno->inizio, 'autore_id' => $chi('dirigente')->id]);

        $autore = $chi('docente.informatica');
        $alunni = $quinta->alunniIl()->pluck('id');
        $servizio->aggiungi($alunni, ['tipo' => 'sicurezza', 'titolo' => 'Formazione generale sulla sicurezza', 'dal' => ($y - 2).'-10-05', 'al' => ($y - 2).'-10-12', 'ore' => 4], $autore);
        $servizio->aggiungi($alunni->take(10), ['tipo' => 'struttura', 'titolo' => 'Stage in biblioteca', 'ente' => 'Biblioteca comunale di Esempio', 'dal' => ($y - 1).'-02-02', 'al' => ($y - 1).'-02-13', 'ore' => 40], $autore);
        $servizio->aggiungi($alunni->take(8), ['tipo' => 'interna', 'titolo' => 'Laboratorio di robotica', 'dal' => ($y - 1).'-10-10', 'al' => $y.'-04-20', 'ore' => 30], $autore);
        $servizio->aggiungi($alunni->take(3), ['tipo' => 'struttura', 'titolo' => 'Giornate in laboratorio', 'ente' => 'Dipartimento di fisica', 'dal' => $y.'-06-10', 'al' => $y.'-06-20', 'ore' => 20], $autore);
        $servizio->aggiungi($terza->alunniIl()->pluck('id'), ['tipo' => 'sicurezza', 'titolo' => 'Formazione generale sulla sicurezza', 'dal' => $anno->inizio->format('Y-m-d'), 'al' => $anno->inizio->format('Y-m-d'), 'ore' => 4], $autore);
        Attivita::firstWhere('titolo', 'Laboratorio di teatro')->update(['fsl_modo' => 'presenza']);

        if ($maggio = DocumentoDidattico::firstWhere(['tipo' => 'documento_maggio', 'classe_id' => $quinta->id])) {
            $maggio->update(['testo' => app(Documenti::class)->componi($maggio)]); // ora con le attività della classe
        }

        $struttura = fn (array $d) => Struttura::create($d + ['sede' => 'Città di Esempio', 'email' => 'tirocini@example.org']);
        $officina = $struttura(['nome' => 'Officine Digitali Esempio', 'tipo' => 'impresa', 'settore' => 'Informatica', 'rappresentante' => 'Marco Prova', 'referente' => 'Lucia Prova', 'posti' => 4, 'rischio' => 'basso']);
        $studio = $struttura(['nome' => 'Studio tecnico Esempio', 'tipo' => 'professionista', 'settore' => 'Edilizia e progettazione', 'rappresentante' => 'Anna Prova', 'referente' => 'Anna Prova', 'posti' => 1, 'rischio' => 'medio']);
        $museo = $struttura(['nome' => 'Museo civico di Esempio', 'tipo' => 'pa', 'settore' => 'Beni culturali', 'rappresentante' => 'Il direttore', 'referente' => 'Ufficio didattica', 'posti' => 6, 'rischio' => 'basso']);
        $firmata = function (Struttura $s, Carbon $dal, Carbon $al) use ($convenzioni, $chi) {
            $c = $convenzioni->crea($s, $dal->format('Y-m-d'), $al->format('Y-m-d'), $chi('docente.informatica'));
            $convenzioni->prepara($c);
            $convenzioni->carica($c, 'firmato', $this->copia('convenzione-firmata.pdf', "Copia dimostrativa della convenzione {$c->codice} firmata"), 'carta', 'Segreteria didattica, faldone scuola-lavoro', $chi('segreteria'));

            return $c;
        };
        $attiva = $firmata($officina, $anno->inizio, $anno->fine->copy()->addYear());
        $convenzioni->carica($attiva, 'rischi', $this->copia('valutazione-rischi.pdf', 'Valutazione dei rischi per gli studenti: esempio'), null, null, $chi('segreteria'));
        $convenzioni->dichiaraConforme($attiva->load('documenti')->firmata, 'Segreteria didattica, faldone scuola-lavoro', $chi('segreteria'));
        $firmata($studio, $anno->inizio->copy()->subYear(), today()->addDays(30));
        $convenzioni->prepara($convenzioni->crea($museo, today()->format('Y-m-d'), $anno->fine->copy()->addYear()->format('Y-m-d'), $chi('docente.informatica')));

        // Percorso in corso di uno studente di quinta: tre giornate convalidate e una da convalidare.
        [$p] = $convenzioni->creaPercorsi($attiva, [Alunno::find($alunni[0])], ['titolo' => 'Sviluppo di un sito web', 'tutor_id' => $chi('docente.arte')->docente->id, 'tutor_esterno' => 'Lucia Prova', 'dal' => today()->subDays(14)->max($anno->inizio), 'al' => today()->addDays(30), 'ore_previste' => 40,
            'orario' => 'Pomeriggio, 14:30-17:30', 'attivita' => 'Progettare le pagine, scrivere i testi e controllare che il sito sia accessibile.'], $chi('docente.inglese'));
        $convenzioni->carica($p, 'firmato', $this->copia('patto-firmato.pdf', "Copia dimostrativa del patto {$p->codice} firmato"), 'carta', 'Segreteria didattica, fascicolo dello studente', $chi('docente.inglese'));
        foreach ([10, 8, 3, 1] as $n => $g) {
            $data = today()->subDays($g);
            if ($data >= $p->dal && ! $data->isWeekend()) {
                $giornata = $p->giornate()->create(['data' => $data, 'dalle' => '14:30', 'alle' => '17:30', 'minuti' => 180, 'attivita' => ['Presentazione dell\'azienda', 'Struttura delle pagine', 'Scrittura dei testi', 'Prove su telefono'][$n], 'autore_id' => $chi('studente25')->id]);
                $n < 3 && $servizio->convalida($p, $chi('docente.arte'), $giornata);
            }
        }
    }

    private function copia(string $nome, string $testo): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, Pdf::loadHTML('<p>'.e($testo).'.</p>')->output());
    }

    /** Rubrica, una lettera ricevuta con la risposta, una richiesta della famiglia con il suo esito e un documento ancora da protocollare. */
    private function protocollo(): void
    {
        $p = app(Protocollo::class);
        $segreteria = User::firstWhere('username', 'segreteria');
        foreach ([['pa', 'Ufficio scolastico provinciale', null, 'usp@example.org'], ['pa', 'Comune di Esempio', 'Enti locali', 'comune@example.org'], ['ente', 'Autotrasporti Esempio', 'Fornitori', null]] as [$tipo, $nome, $gruppo, $pec]) {
            Corrispondente::create(['tipo' => $tipo, 'nome' => $nome, 'gruppo' => $gruppo, 'pec' => $pec]);
        }
        $lettera = fn (string $nome, string $testo) => ['nome' => $nome, 'contenuto' => Pdf::loadHTML('<p>'.$testo.'</p>')->output()];
        $arrivo = $p->registra('entrata', 'Rilevazione del numero di classi e studenti', [$lettera('richiesta-dati.pdf', 'Si chiede il numero di classi e di studenti iscritti.')], [
            'corrispondenti' => [['nome' => 'Ufficio scolastico provinciale', 'tipo' => 'pa', 'recapito' => 'usp@example.org']], 'mezzo' => 'pec', 'mittente_protocollo' => '4512', 'mittente_data' => today()->subDay()->format('Y-m-d'),
            'voce' => 'I.7', 'autore' => $segreteria, 'uffici' => ['Didattica'], 'rispondere_entro' => today()->addDays(10)->format('Y-m-d'),
        ]);
        $p->registra('entrata', 'Preventivo per il trasporto al museo', [$lettera('preventivo.pdf', 'Preventivo per un pullman da 50 posti.')], ['corrispondenti' => [['nome' => 'Autotrasporti Esempio']], 'mezzo' => 'email', 'voce' => 'IV.6', 'autore' => $segreteria, 'collegate' => [$arrivo->fresh()]]);
        foreach (Richiesta::whereIn('stato', ['accolta'])->whereNotNull('alunno_id')->with('passaggi')->limit(1)->get() as $r) {
            $p->evento(DocumentiProtocollo::tipoRichiesta($r), $r);
            $p->evento(DocumentiProtocollo::tipoRichiesta($r, true), $r->fresh());
        }
        if ($r = Richiesta::where('stato', 'inviata')->whereNotNull('alunno_id')->first()) {
            $p->proponi(DocumentiProtocollo::tipoRichiesta($r), $r);
        }
    }

    /** Due richieste di accesso di esempio: una di un genitore sugli atti del figlio, una civica già decisa. */
    private function accessoAtti(): void
    {
        $servizio = app(AccessoAtti::class);
        $segreteria = User::firstWhere('username', 'segreteria');
        $genitore = User::firstWhere('username', 'genitore1');
        $servizio->registra([
            'tipo' => 'documentale', 'richiedente' => $genitore->nominativo, 'oggetto' => 'Verifiche scritte di matematica del primo periodo', 'motivazione' => 'Per capire come è stata data la valutazione.',
            'arrivata_il' => today()->subDays(3)->format('Y-m-d'), 'mezzo' => 'email', 'alunno_id' => $genitore->alunniSeguiti()->first()?->id,
        ], [], $segreteria);
        $r = $servizio->registra(['tipo' => 'generalizzato', 'richiedente' => 'Paolo Esempio', 'oggetto' => 'Spese per le uscite didattiche dell\'anno scorso', 'arrivata_il' => today()->subDays(20)->format('Y-m-d'), 'mezzo' => 'pec'], [], $segreteria);
        $r->update(['esito' => 'accolta', 'esito_il' => today()->subDays(2)->format('Y-m-d'), 'deciso_da' => User::firstWhere('username', 'dirigente')->id, 'oggetto_pubblico' => 'Spese per le uscite didattiche']);
        $servizio->annota($r, 'Decisione: Accolta', null, $segreteria);
    }

    /** Voto dei rappresentanti della 1ª A già concluso: due genitori e due studenti eletti, con verbale e nomine protocollati. */
    private function elezioneClasse(Classe $classe, AnnoScolastico $anno): void
    {
        $id = fn (string $u) => User::firstWhere('username', $u)->id;
        [$adesso, $finta] = [now(), Carbon::hasTestNow()];
        if ($adesso->copy()->subDays(40) < $anno->inizio) {
            // A inizio anno non c'è ancora stato il tempo di votare.
            foreach (['genitori' => 'genitore', 'studenti' => 'studente'] as $chi => $u) {
                foreach ([1, 2] as $n) {
                    Incarico::create(['anno_scolastico_id' => $anno->id, 'tipo' => "rappresentante_$chi", 'user_id' => $id($u.$n), 'classe_id' => $classe->id, 'dal' => $anno->inizio, 'autore_id' => $id('dirigente')]);
                }
            }

            return;
        }
        $servizio = app(Elezioni::class);
        $dirigente = User::firstWhere('username', 'dirigente');
        $voto = $adesso->copy()->subDays(10)->setTime(8, 0);
        // Il registro di protocollo comincia oggi: i documenti prendono il numero alla fine, non nei giorni passati.
        app()->instance(Protocollo::class, new class extends Protocollo
        {
            public function __construct() {}

            public function evento(string $tipo, Model $origine, string $fase = '', bool $inCoda = false, ?string $modo = null): ?Registrazione
            {
                return null;
            }
        });
        try {
            Carbon::setTestNow($voto->copy()->subDays(14)->setTime(9, 0));
            $e = $servizio->crea(['tipo' => 'classe', 'titolo' => 'Consigli di classe', 'apre' => $voto, 'chiude' => $voto->copy()->setTime(18, 0), 'regolamento' => 'Regolamento di istituto, art. 12'], ['studenti' => 1, 'genitori' => 1], [$classe->id], $dirigente);
            $e->commissione()->attach([$id('docente.scienze') => ['ruolo' => 'presidente'], $id('docente.arte') => ['ruolo' => 'membro'], $id('segreteria') => ['ruolo' => 'segretario']]);
            $servizio->indici($e, $dirigente);
            Carbon::setTestNow($voto->copy()->addHour());
            $servizio->apri($e->fresh());
            foreach ($e->collegi()->get() as $c) {
                $u = $c->componente === 'studenti' ? 'studente' : 'genitore';
                $elettori = $c->elettori()->whereIn('user_id', User::whereIn('username', array_map(fn ($n) => $u.$n, range(1, 9)))->select('id'))->get()->keyBy('user_id');
                foreach ([1 => 2, 2 => 1, 3 => 1, 4 => 1, 5 => 2, 6 => 2, 7 => 1, 8 => 3] as $chi => $per) {
                    $servizio->vota($elettori[$id($u.$chi)]->setRelation('collegio', $c), ['preferenze' => [$c->candidati()->firstWhere('elettore_id', $elettori[$id($u.$per)]->id)->id]]);
                }
                $servizio->vota($elettori[$id($u.'9')]->setRelation('collegio', $c), ['bianca' => 1]);
            }
            Carbon::setTestNow($voto->copy()->setTime(18, 30));
            $servizio->scrutina($e->fresh(), User::firstWhere('username', 'docente.scienze'));
            Carbon::setTestNow($voto->copy()->addDay()->setTime(10, 0));
            $servizio->proclama($e->fresh(), $dirigente);
        } finally {
            Carbon::setTestNow($finta ? $adesso : null);
            app()->forgetInstance(Protocollo::class);
        }
        foreach (['manifesto_elezione', 'verbale_elezione', 'eletti_elezione'] as $tipo) {
            app(Protocollo::class)->evento($tipo, $e->fresh());
        }
        Nomina::all()->each(fn ($n) => app(Protocollo::class)->evento('nomina_elezione', $n));
        Avviso::where('evento', 'elezione')->update(['letto_il' => $voto->copy()->addDays(2)]);
    }

    /** Consiglio di istituto indetto, nei giorni in cui si presentano le liste. */
    private function elezioneIstituto(): void
    {
        $servizio = app(Elezioni::class);
        $dirigente = User::firstWhere('username', 'dirigente');
        $apre = today()->addDays(17)->setTime(8, 0);
        $e = $servizio->crea(['tipo' => 'istituto', 'titolo' => 'Consiglio di istituto', 'apre' => $apre, 'chiude' => $apre->copy()->addDay()->setTime(13, 30), 'liste_dal' => $apre->copy()->subDays(20)->setTime(9, 0), 'liste_fino' => $apre->copy()->subDays(10)->setTime(12, 0), 'regolamento' => 'Regolamento di istituto, art. 12'], Elezioni::postiPrevisti('istituto'), null, $dirigente);
        $servizio->indici($e, $dirigente);
        foreach ([['genitori', 'Scuola e famiglia insieme', 'ammessa', [3, 4, 5, 6]], ['genitori', 'Una scuola aperta', 'presentata', [7, 8, 9]], ['studenti', 'Idee in corso', 'raccolta', [3, 4, 5]]] as [$componente, $motto, $stato, $chi]) {
            $c = $e->collegi()->firstWhere('componente', $componente);
            $u = $componente === 'studenti' ? 'studente' : 'genitore';
            $elettori = $c->elettori()->whereIn('user_id', User::whereIn('username', array_map(fn ($n) => $u.$n, $chi))->select('id'))->get();
            $l = $c->liste()->create(['motto' => $motto, 'stato' => $stato, 'numero' => $stato === 'raccolta' ? null : (int) $c->liste()->max('numero') + 1, 'firme_carta' => $stato === 'raccolta' ? 0 : 6, 'presentata_il' => $stato === 'raccolta' ? null : now(), 'autore_id' => $elettori->first()->user_id]);
            foreach ($elettori->values() as $i => $x) {
                $l->candidati()->create(['collegio_id' => $c->id, 'elettore_id' => $x->id, 'ordine' => $i + 1, 'stato' => $stato === 'ammessa' ? 'ammessa' : 'accettata']);
            }
        }
    }

    /** Due minisiti: uno in linea con una studentessa redattrice e una sua proposta, l'altro ancora in bozza. */
    /** Pianta inventata di due piani, con una palestra e un'aula magna dalla parete curva; tre aule sono visibili agli esterni. */
    private function disegnoAule(): void
    {
        $r = fn ($x, $y, $l, $a) => [[$x, $y], [$x + $l, $y], [$x + $l, $y + $a], [$x, $y + $a]];
        $porta = fn ($x, $y, $l = 1.2) => [['x' => $x, 'y' => $y, 'l' => $l, 'esodo' => true]];
        foreach ([['Aula magna', 90], ['Biblioteca', 30]] as [$n, $posti]) {
            Aula::create(['nome' => $n, 'tipo' => 'altro', 'posti' => $posti, 'classi_insieme' => 1]);
        }
        $aule = Aula::pluck('id', 'nome');
        Aula::whereIn('nome', ['Aula magna', 'Biblioteca', 'Palestra'])->update(['pubblica' => true]);
        $e = Edificio::create(['nome' => 'Sede centrale']);
        $magna = [[0, 11], [12, 11], [12, 20], ...array_map(fn ($i) => [round(6 + 6 * cos(deg2rad($i * 15)), 2), round(20 + 3 * sin(deg2rad($i * 15)), 2)], range(1, 11)), [0, 20]];
        foreach ([
            ['Piano terra', 0, [
                ['perimetro', null, [[0, 0], [42, 0], [42, 3], [62, 3], [62, 20], ...array_slice($magna, 2)]], ['corridoio', null, $r(0, 8, 42, 3)],
                ['aula', 'Aula 1', $r(0, 0, 8.5, 8), $porta(6, 8)], ['aula', 'Aula 2', $r(8.5, 0, 8.5, 8), $porta(14.5, 8)], ['scala', null, $r(17, 0, 4, 8)], ['ascensore', null, $r(21, 5, 2, 3)], ['tecnico', 'Quadri elettrici', $r(21, 0, 2, 5)], ['servizi', null, $r(23, 0, 6, 8)], ['laboratorio', 'Laboratorio di scienze', $r(29, 0, 13, 8), $porta(35, 8)],
                ['altro', 'Aula magna', $magna, $porta(6, 11, 1.8)], ['ufficio', 'Segreteria', $r(12, 11, 9, 9), $porta(16, 11)], ['ufficio', 'Presidenza', $r(21, 11, 6, 9), $porta(24, 11)], ['altro', 'Biblioteca', $r(27, 11, 15, 9), $porta(34, 11)], ['palestra', 'Palestra', $r(42, 3, 20, 17), $porta(42, 9.5, 1.8)],
            ]],
            ['Primo piano', 1, [
                ['perimetro', null, $r(0, 0, 42, 20)], ['corridoio', null, $r(0, 8, 42, 3)],
                ['aula', 'Aula 3', $r(0, 0, 8.5, 8), $porta(6, 8)], ['aula', 'Aula 4', $r(8.5, 0, 8.5, 8), $porta(14.5, 8)], ['scala', null, $r(17, 0, 4, 8)], ['ascensore', null, $r(21, 5, 2, 3)], ['servizi', null, $r(23, 0, 6, 8)], ['aula', 'Aula 5', $r(29, 0, 6.5, 8), $porta(32, 8)],
                ['ufficio', 'Sala docenti', $r(0, 11, 14, 9), $porta(7, 11)], ['tecnico', 'Archivio', $r(14, 11, 7, 9), $porta(17, 11)],
            ]],
        ] as [$nome, $livello, $spazi]) {
            $p = $e->piani()->create(['nome' => $nome, 'livello' => $livello]);
            foreach ($spazi as $i => $s) {
                $p->spazi()->create(['tipo' => $s[0], 'nome' => isset($aule[$s[1]]) ? null : $s[1], 'aula_id' => $aule[$s[1]] ?? null, 'punti' => $s[2], 'porte' => $s[3] ?? [], 'ordine' => $i]);
            }
        }
        Regola::create(['tipo' => 'dentro', 'parametri' => ['chi' => ['a1'], 'dove' => ['p'.$e->piani()->where('livello', 0)->value('id')]], 'peso' => 3]);
    }

    /** Un progetto di mobilità con un gruppo in preparazione e uno eTwinning. Nomi e codici sono inventati. */
    private function erasmus(AnnoScolastico $anno): void
    {
        $chi = fn (string $u) => User::firstWhere('username', $u)->id;
        Incarico::create(['anno_scolastico_id' => $anno->id, 'tipo' => 'erasmus', 'user_id' => $chi('docente.inglese'), 'dal' => $anno->inizio, 'autore_id' => $chi('dirigente')]);
        $p = Progetto::create(['tipo' => 'ka122', 'titolo' => 'Una scuola aperta all\'Europa', 'codice' => '2026-1-IT02-KA122-SCH-000000000', 'cup' => 'A00B26000000000', 'stato' => 'attivo', 'inizio' => $anno->inizio, 'fine' => $anno->fine->copy()->addMonths(6), 'contributo' => 30000,
            'descrizione' => 'Progetto dimostrativo: nomi e codici sono inventati.', 'obiettivi' => 'Migliorare le lingue e conoscere altri sistemi scolastici.', 'referente_id' => $chi('docente.inglese'), 'minisito_id' => Minisito::where('slug', 'erasmus')->value('id'), 'autore_id' => $chi('dirigente')]);
        foreach (app(Regole::class)->scadenze($p) as $i => $s) {
            $p->scadenze()->create(['titolo' => $s[0], 'nota' => $s[1], 'ordine' => $i + 1, 'fatta_il' => $i < 4 ? $anno->inizio : null]);
        }
        $p->persone()->attach($chi('vicedirigente'), ['ruolo' => 'commissione']);
        $o = $p->partner()->create(['nome' => 'Escola de Exemplo', 'ruolo' => 'ospitante', 'paese' => 'PT', 'citta' => 'Lisbona', 'oid' => 'E00000000', 'referente' => 'Maria Silva', 'email' => 'escola@example.org']);
        $dal = Carbon::parse($anno->fine)->subWeeks(8)->startOfWeek();
        $m = $p->mobilita()->create(['partner_id' => $o->id, 'tipo' => 'gruppo', 'titolo' => 'Una settimana a Lisbona', 'paese' => 'PT', 'citta' => 'Lisbona', 'dal' => $dal, 'al' => $dal->copy()->addDays(4), 'partenza' => $dal->copy()->subDay(), 'rientro' => $dal->copy()->addDays(5), 'distanza' => 'c', 'obiettivi' => 'Lezioni con la classe ospitante, laboratorio di scienze e diario di bordo in inglese.']);
        foreach (Alunno::orderBy('id')->limit(3)->pluck('id') as $id) {
            $m->partecipanti()->create(['alunno_id' => $id, 'ore_fsl' => null]);
        }
        $m->partecipanti()->create(['user_id' => $chi('docente.inglese'), 'ruolo' => 'accompagnatore']);
        $e = Progetto::create(['tipo' => 'etwinning', 'titolo' => 'Lettere dal futuro', 'stato' => 'attivo', 'inizio' => $anno->inizio, 'fine' => $anno->fine, 'referente_id' => $chi('docente.inglese'), 'autore_id' => $chi('docente.inglese')]);
        $e->partner()->create(['nome' => 'Escuela de Ejemplo', 'ruolo' => 'partner', 'paese' => 'ES', 'citta' => 'Siviglia']);
        DocenteEtwinning::create(['user_id' => $chi('docente.inglese'), 'dal' => $anno->inizio->copy()->subYears(3)]);
    }

    private function minisiti(): void
    {
        $chi = fn (string $u) => User::firstWhere('username', $u);
        $autore = ['autore_id' => $chi('vicedirigente')->id];
        $e = Minisito::create($autore + [
            'nome' => 'Erasmus (esempio)', 'slug' => 'erasmus', 'descrizione' => 'Minisito dimostrativo: i testi sono inventati.', 'stato' => 'pubblicato',
            'colori' => ['principale' => '#0050a0', 'testata' => '#003399', 'piede' => '#17324d'],
            'testata' => ['sopra' => 'Testo dimostrativo', 'motto' => 'Mobilità e scambi della scuola di esempio', 'pulsanti' => [['nome' => 'Notizie', 'apre' => 'notizie']]],
            'piede' => ['testo' => '<p>Testo dimostrativo del piè di pagina, da sostituire.</p>', 'colonne' => [['titolo' => 'Collegamenti', 'voci' => [['nome' => 'Programma Erasmus+', 'apre' => 'url', 'url' => 'https://erasmus-plus.ec.europa.eu/it']]]]],
        ]);
        $e->contenuti()->where('tipo', 'home')->first()->update(['testo' => '<h2>Benvenuti</h2><p>Questo è un testo di esempio: qui la scuola presenta il progetto, i partner e le mobilità.</p>']);
        $e->contenuti()->create($autore + ['tipo' => 'pagina', 'titolo' => 'Il progetto', 'sommario' => 'Pagina di esempio.', 'testo' => '<p>Descrizione dimostrativa del progetto.</p>', 'stato' => 'pubblicato']);
        $e->contenuti()->create($autore + ['tipo' => 'notizia', 'titolo' => 'Notizia di esempio: riunione con i partner', 'testo' => '<p>Racconto dimostrativo di un incontro in videoconferenza.</p>', 'stato' => 'pubblicato']);
        $e->contenuti()->create(['autore_id' => $chi('studente1')->id, 'tipo' => 'notizia', 'titolo' => 'Diario di viaggio (esempio)', 'testo' => '<p>Bozza dimostrativa preparata da uno studente, in attesa di approvazione.</p>', 'stato' => 'da_approvare']);
        foreach (['docente.inglese' => 'amministratore', 'studente1' => 'redattore'] as $u => $ruolo) {
            $e->persone()->create($autore + ['user_id' => $chi($u)->id, 'ruolo' => $ruolo]);
        }
        $b = Minisito::create($autore + ['nome' => 'Biblioteca (esempio)', 'slug' => 'biblioteca', 'descrizione' => 'Minisito dimostrativo, ancora in bozza.', 'colori' => ['principale' => '#00703c', 'testata' => '#0b4f36', 'piede' => '#17324d']]);
        $b->contenuti()->create($autore + ['tipo' => 'pagina', 'titolo' => 'Orari e prestito', 'testo' => '<p>Orari dimostrativi: da sostituire con quelli veri.</p>', 'stato' => 'pubblicato']);
        $b->persone()->create($autore + ['user_id' => $chi('docente.italiano')->id, 'ruolo' => 'amministratore']);
    }

    /** Un po' di cancelleria, una richiesta in attesa e alcuni beni, in parte affidati a chi segue il laboratorio. */
    private function magazzino(array $docenti, Aula $laboratorio): void
    {
        $m = app(Magazzino::class);
        $segreteria = User::firstWhere('username', 'segreteria');
        $articoli = [];
        foreach ([['Penne blu', 'Cancelleria', 'pezzi', 50, 120, 'Armadio A'], ['Gessi bianchi', 'Aula', 'scatole', 10, 24, 'Armadio A'], ['Carta A4', 'Carta', 'risme', 20, 12, 'Deposito'], ['Pennarelli per lavagna', 'Aula', 'pezzi', 15, 40, 'Armadio B'], ['Toner per stampante', 'Uffici', 'pezzi', 2, 3, 'Segreteria']] as $i => [$nome, $categoria, $unita, $minima, $n, $posto]) {
            $a = $articoli[] = Articolo::create(['nome' => $nome, 'categoria' => $categoria, 'unita' => $unita, 'scorta_minima' => $minima, 'posto' => $posto, 'richiedibile' => $categoria !== 'Uffici', 'codice_barre' => $i === 0 ? '2000000000015' : null]);
            $m->muovi($a, 'carico', $n, ['fornitore' => 'Cartoleria Esempio', 'documento' => 'Bolla '.(101 + $i), 'motivo' => 'Prima fornitura'], $segreteria);
        }
        $m->muovi($articoli[1], 'scarico', -4, ['motivo' => 'Aule del primo piano'], $segreteria);
        $u = $docenti['matematica']->user;
        $r = RichiestaMateriale::create(['autore_id' => $u->id, 'richiedente' => $u->nominativo, 'destinazione' => 'Aula 1', 'note' => 'Per la verifica di venerdì.']);
        $r->righe()->createMany([['articolo_id' => $articoli[1]->id, 'chiesti' => 2], ['articolo_id' => $articoli[3]->id, 'chiesti' => 4]]);
        $microscopi = $m->registraBeni(['nome' => 'Microscopio didattico', 'categoria' => 'Laboratorio', 'aula_id' => $laboratorio->id, 'stato' => 'buono', 'valore' => 145, 'fornitore' => 'Forniture Esempio'], 3);
        $m->registraBeni(['nome' => 'Cassa altoparlante portatile', 'categoria' => 'Audio e video', 'posto' => 'Segreteria', 'stato' => 'nuovo', 'valore' => 89.9]);
        $m->affida($microscopi->slice(1), $docenti['scienze']->user, ['aula_id' => $laboratorio->id, 'luogo' => $laboratorio->nome, 'dal' => today()], $segreteria);
        Avviso::where('evento', Magazzino::EVENTO)->delete(); // la demo parte senza avvisi in sospeso
    }

    /** Il DSGA, pochi beni inventariati in tre categorie, uno di un ente e una bozza di discarico. */
    /** Pochi esempi di mensa. Il modulo nella demo resta spento: si accende da Impostazioni > Moduli del registro. */
    private function mensa(AnnoScolastico $anno): void
    {
        $segreteria = User::firstWhere('username', 'segreteria')->id;
        $classe = Classe::where('anno_scolastico_id', $anno->id)->orderBy('id')->first();
        $alunni = $classe->alunni()->orderBy('cognome')->orderBy('nome')->take(6)->get();
        $turno = Turno::create(['nome' => 'Primo turno', 'ora' => '13:00']);
        $turno->classi()->attach($classe->id);
        foreach ($alunni as $n => $a) {
            IscrizioneMensa::create(['alunno_id' => $a->id, 'anno_scolastico_id' => $anno->id, 'giorni' => $n % 2 ? [2, 4] : [1, 2, 3, 4, 5], 'dal' => $anno->inizio, 'da_casa' => $n === 5, 'autore_id' => $segreteria]);
        }
        $pdf = $this->copia('certificato-di-esempio.pdf', 'Certificato dimostrativo: non è un documento vero')->getContent();
        Dieta::create(['alunno_id' => $alunni[0]->id, 'tipo' => 'sanitaria', 'indicazione' => 'senza glutine', 'stato' => 'approvata', 'scadenza' => $anno->fine, 'percorso' => app(ArchivioProtocollo::class)->scrivi($pdf),
            'nome_file' => 'certificato-di-esempio.pdf', 'mime' => 'application/pdf', 'dimensione' => strlen($pdf), 'sha256' => hash('sha256', $pdf), 'deciso_da' => $segreteria, 'deciso_il' => now()]);
        Dieta::create(['alunno_id' => $alunni[2]->id, 'tipo' => 'vegetariana', 'indicazione' => 'senza carne né pesce', 'stato' => 'richiesta']);
        foreach ([1 => ['Pasta al pomodoro, frittata, carote, frutta', ['glutine', 'uova']], 2 => ['Riso alle zucchine, pollo al forno, insalata, pane', ['glutine']], 3 => ['Minestra di legumi, formaggio, verdure, frutta', ['latte', 'sedano']],
            4 => ['Gnocchi al pesto, merluzzo, fagiolini, pane', ['glutine', 'pesce', 'frutta_guscio', 'latte']], 5 => ['Pizza margherita, finocchi, yogurt', ['glutine', 'latte']]] as $giorno => [$piatti, $allergeni]) {
            Piatto::create(['settimana' => 1, 'giorno' => $giorno, 'piatti' => $piatti, 'allergeni' => $allergeni]);
        }
    }

    private function inventario(?Aula $aula): void
    {
        $this->utente('dsga', 'Contabile', 'Ada', Ruolo::Dsga);
        $inventario = app(Inventario::class);
        $oggi = today()->format('Y-m-d');
        $iscrivi = fn (string $categoria, array $bene, int $quanti = 1, array $ente = []) => $inventario->iscrivi($inventario->registro($categoria, $ente, $oggi), $bene + ['provenienza' => $ente ? 'concessione' : 'acquisto', 'aula_id' => $aula?->id], $oggi, $quanti);
        $computer = $iscrivi('mobili', ['nome' => 'Computer da laboratorio', 'categoria' => 'Informatica', 'valore' => 650, 'titolo_provenienza' => 'Fattura 45', 'acquistato_il' => today()->subYears(3)->format('Y-m-d')], 2);
        $iscrivi('libri', ['nome' => 'Enciclopedia delle scienze, 12 volumi', 'categoria' => 'Biblioteca', 'valore' => 480, 'titolo_provenienza' => 'Fattura 7', 'dettagli' => ['editore' => 'Editore Esempio, 2020']]);
        $iscrivi('storici', ['nome' => 'Stampa antica incorniciata', 'categoria' => 'Arte', 'valore' => 900, 'provenienza' => 'dono', 'titolo_provenienza' => 'Atto di donazione 2', 'dettagli' => ['perizia' => 'Stima del perito, esempio']]);
        $iscrivi('mobili', ['nome' => 'Lavagna interattiva', 'categoria' => 'Informatica', 'valore' => 1200], 1, ['concedente' => 'Provincia di Esempio', 'titolo_concessione' => 'Verbale di comodato n. 3', 'disposizioni' => 'Da restituire a richiesta.']);
        $inventario->preparaDiscarico(collect([$computer->last()]), 'inservibile', ['motivazione' => 'Non si accende più e la riparazione non conviene.']);
    }

    /** Un corso con annuncio, lezione, compito da correggere e quiz. Senza avvisi: li manderebbe a tutta la classe. */
    private function classeVirtuale(array $docenti): void
    {
        $servizio = app(ClasseVirtuale::class);
        $corso = $servizio->perCattedra(Cattedra::where('docente_id', $docenti['italiano']->id)->whereRelation('classe', 'anno', 1)->whereNull('gruppo_id')->orderBy('id')->first());
        $autore = $docenti['italiano']->user_id;
        $alunni = $corso->alunni();
        $annuncio = $corso->annunci()->create(['autore_id' => $autore, 'testo' => '<p>Benvenuti! Qui trovate lezioni, compiti e quiz del nostro corso.</p>']);
        $annuncio->messaggi()->create(['autore_id' => $alunni[0]->user_id, 'testo' => 'Grazie professoressa!']);
        $argomento = $corso->argomenti()->create(['titolo' => 'Il testo narrativo', 'ordine' => 1]);
        $livelli = Griglia::LIVELLI;
        $criteri = [['nome' => 'Contenuto', 'descrizione' => 'Il testo rispetta la traccia ed è completo'], ['nome' => 'Lingua', 'descrizione' => 'Ortografia, sintassi e lessico']];
        Griglia::create(['user_id' => $autore, 'nome' => 'Testo scritto', 'dati' => ['livelli' => $livelli, 'criteri' => $criteri]]);
        $comuni = ['autore_id' => $autore, 'argomento_id' => $argomento->id, 'pubblicato_il' => now()->subDays(2), 'annunciato_il' => now()->subDays(2)];
        $corso->elementi()->create($comuni + ['tipo' => 'materiale', 'titolo' => 'Gli elementi del racconto', 'ordine' => 1, 'testo' => '<p>Narratore, personaggi, tempo e luogo: leggete la scheda prima della prossima lezione.</p>']);
        $compito = $corso->elementi()->create($comuni + ['tipo' => 'compito', 'titolo' => 'Scrivi un breve racconto', 'ordine' => 2, 'testo' => '<p>Una pagina, con un inizio, uno sviluppo e una conclusione.</p>', 'scadenza' => now()->addDays(5)->setTime(20, 0), 'agenda' => 'compito', 'griglia' => ['nome' => 'Testo scritto', 'livelli' => $livelli, 'criteri' => $criteri]]);
        $servizio->pubblica($compito);
        foreach ([1, 2] as $i) {
            $compito->consegne()->create(['alunno_id' => $alunni[$i]->id, 'stato' => 'consegnata', 'invii' => 1, 'consegnata_il' => now()->subHours(20 - $i), 'testo' => '<p>Era una mattina di nebbia quando la nave lasciò il porto...</p>']);
        }
        $quiz = $corso->elementi()->create($comuni + ['tipo' => 'quiz', 'titolo' => 'Verifica veloce: il narratore', 'ordine' => 3, 'scadenza' => now()->addDays(8)->setTime(23, 59), 'quiz' => ['durata' => 15, 'tentativi' => 2, 'casuale' => true, 'risultati' => 'subito', 'corrette' => true]]);
        foreach ([
            ['scelta', '<p>Chi racconta i fatti in un testo narrativo?</p>', ['opzioni' => [['id' => 'a1', 'testo' => 'Il narratore'], ['id' => 'b2', 'testo' => 'L\'editore'], ['id' => 'c3', 'testo' => 'Il lettore']], 'giuste' => ['a1']]],
            ['vf', '<p>Il narratore è sempre uno dei personaggi.</p>', ['giusta' => 'f']],
            ['aperta', '<p>Che differenza c\'è fra autore e narratore?</p>', []],
        ] as $n => [$tipo, $testo, $dati]) {
            $domanda = ['tipo' => $tipo, 'testo' => $testo, 'dati' => $dati, 'punti' => $tipo === 'aperta' ? 2 : 1, 'user_id' => $autore, 'materia_id' => $corso->materia_id];
            $quiz->domande()->create($domanda + ['ordine' => $n + 1]);
        }
        $correzione = app(CorrezioneQuiz::class);
        $t = $correzione->inizia($quiz, $alunni[1]);
        $r = $quiz->domande()->pluck('id');
        $correzione->salva($t, [$r[0] => 'a1', $r[1] => 'v', $r[2] => 'L\'autore scrive il testo, il narratore è la voce che racconta.']);
        $correzione->chiudi($t);
    }

    private function utente(string $username, string $cognome, string $nome, Ruolo $ruolo): User
    {
        self::$hash ??= bcrypt(self::PASSWORD);

        return User::create(['username' => $username, 'cognome' => $cognome, 'nome' => $nome, 'ruolo' => $ruolo, 'password' => self::$hash, 'cambio_password' => false]);
    }

    private function attivita(Classe $classe, array $cattedre, array $alunni, AnnoScolastico $anno): void
    {
        $ieri = today()->subDay()->min(Carbon::parse($anno->fine));
        $adesso = now();
        $orario = OrarioLezione::with('cattedra')->whereHas('cattedra', fn ($q) => $q->where('classe_id', $classe->id))->get()->groupBy('giorno');
        $lezioni = $eventi = $voti = [];
        for ($g = $anno->inizio->copy(); $g <= $ieri; $g->addDay()) {
            if ($g->isWeekend() || Chiusura::sospesa($g)) {
                continue;
            }
            foreach ($orario[$g->dayOfWeekIso] ?? [] as $o) {
                $lezioni[] = ['classe_id' => $classe->id, 'docente_id' => $o->cattedra->docente_id, 'materia_id' => $o->cattedra->materia_id, 'data' => $g->format('Y-m-d'), 'ora' => $o->ora, 'tipo' => 'ordinaria', 'argomento' => 'Lezione ed esercizi sul programma.', 'created_at' => $adesso, 'updated_at' => $adesso];
            }
            foreach ($alunni as $a) {
                $caso = mt_rand(1, 100);
                if ($caso <= 7) {
                    $giustificata = $g->diffInDays($ieri) > 5;
                    $eventi[] = ['alunno_id' => $a->id, 'classe_id' => $classe->id, 'data' => $g->format('Y-m-d'), 'tipo' => $caso <= 5 ? 'assenza' : 'ritardo', 'ora' => $caso <= 5 ? null : 2, 'motivazione' => $giustificata ? 'Motivi di salute' : null, 'giustificata_il' => $giustificata ? $adesso : null, 'created_at' => $adesso, 'updated_at' => $adesso];
                }
            }
        }
        foreach (array_keys($cattedre) as $sigla) {
            foreach ([25, 55, 80] as $n => $giorni) {
                $data = Chiusura::prossimaLezione($anno->inizio->copy()->addDays($giorni - 1), false);
                if ($data > $ieri) {
                    continue;
                }
                foreach ($alunni as $i => $a) {
                    if ($sigla === 'IRC' && ! $a->irc) {
                        continue;
                    }
                    $base = 5 + ($i % 5) * 0.8;
                    $voti[] = ['alunno_id' => $a->id, 'classe_id' => $classe->id, 'materia_id' => $cattedre[$sigla]->materia_id, 'docente_id' => $cattedre[$sigla]->docente_id, 'data' => $data->format('Y-m-d'), 'tipo' => $sigla === 'MOT' ? 'pratico' : ($n % 2 ? 'orale' : 'scritto'), 'valore' => max(3, min(10, round(($base + mt_rand(-4, 6) / 4) * 4) / 4)), 'peso' => 100, 'descrizione' => $n % 2 ? 'Interrogazione' : 'Verifica scritta', 'created_at' => $adesso, 'updated_at' => $adesso];
                }
            }
        }
        foreach ([Lezione::class => $lezioni, EventoPresenza::class => $eventi, Voto::class => $voti] as $modello => $righe) {
            foreach (array_chunk($righe, 100) as $blocco) {
                $modello::insert($blocco);
            }
        }
        $primo = Chiusura::prossimaLezione(sabato: false);
        $secondo = Chiusura::prossimaLezione($primo, false);
        $docente = fn ($s) => Docente::find($cattedre[$s]->docente_id)->user_id;
        EventoAgenda::create(['classe_id' => $classe->id, 'autore_id' => $docente('MAT'), 'materia_id' => $cattedre['MAT']->materia_id, 'tipo' => 'compito', 'data' => $primo, 'titolo' => 'Esercizi pag. 120', 'descrizione' => 'Numeri da 1 a 15.']);
        EventoAgenda::create(['classe_id' => $classe->id, 'autore_id' => $docente('ITA'), 'materia_id' => $cattedre['ITA']->materia_id, 'tipo' => 'verifica', 'data' => Chiusura::prossimaLezione($secondo, false), 'titolo' => 'Tema in classe']);
        EventoAgenda::create(['classe_id' => $classe->id, 'autore_id' => $docente('SCI'), 'tipo' => 'comunicazione', 'data' => $secondo, 'titolo' => 'Uscita al museo', 'descrizione' => 'Portare l\'autorizzazione firmata.']);
    }
}
