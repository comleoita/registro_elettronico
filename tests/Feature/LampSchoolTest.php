<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\EventoPresenza;
use App\Models\Genitore;
use App\Models\ImportazioneLamp;
use App\Models\Lezione;
use App\Models\Nota;
use App\Models\Plesso;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Models\Voto;
use App\Services\Lamp\LettoreSql;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LampSchoolTest extends TestCase
{
    /** Un istituto comprensivo inventato, scritto nei tre modi in cui i programmi esportano i dati. */
    private function sql(int $anno, string $prefisso = ''): string
    {
        $dopo = $anno + 1;
        $t = $prefisso.'tbl_';

        return <<<SQL
        -- Copia di prova
        /*!40101 SET NAMES utf8 */;
        DROP TABLE IF EXISTS `{$t}parametri`;
        CREATE TABLE `{$t}parametri` (
          `idparametro` int(11) NOT NULL, `gruppo` varchar(255), `parametro` varchar(255), `valore` varchar(255), `descrizione` varchar(512) DEFAULT 'a, b (c);', `valoriammessi` varchar(255),
          PRIMARY KEY (`idparametro`), KEY `x` (`parametro`)
        ) ENGINE=InnoDB;
        INSERT INTO `{$t}parametri` VALUES (1,'tempo','annoscol','$anno','',''),(2,'scuola','livello_scuola','3','',''),(3,'scuola','plesso_specializzazione','Plesso','',''),(4,'scuola','numeroperiodi','2','',''),
          (5,'tempo','datainiziolezioni','$anno-09-12','',''),(6,'tempo','fineprimo','$dopo-01-31','',''),(7,'tempo','datafinelezioni','$dopo-06-08','',''),(8,'scuola','nome_scuola','I.C. "Prova" d\\'esempio','',''),(9,'voti','giudcomp09','Molto corretto','','');
        CREATE TABLE IF NOT EXISTS {$t}comuni ( idcomune int(11), denominazione varchar(30) DEFAULT '', codiceistat int(11) );
        INSERT INTO {$t}comuni VALUES("7","Rovato","1"),("0","","");
        INSERT INTO {$t}classi (idclasse, anno, sezione, specializzazione, oresett, idcoordinatore) VALUES (1, 1, 'A', 'Rodari', 27, 10), (2, 1, 'A', 'Collodi', 27, 0), (3, 7, 'B', 'Verdi', 30, 11);
        INSERT INTO {$t}materie (idmateria, denominazione, sigla, media) VALUES (-1, 'Comportamento', 'COMPO', 1), (0, 'Supplenza', 'SUPP', 1), (1, 'Matematica', 'MAT', 1), (2, 'Religione Cattolica', 'REL', 0), (3, 'Laboratorio di teatro', 'TEA', 1);
        INSERT INTO {$t}utenti (idutente, userid, password, tipo) VALUES (100, 'preside', 'x', 'P'), (101, 'doc1', 'x', 'D');
        INSERT INTO {$t}docenti (iddocente, cognome, nome, datanascita, telcel, email, idutente) VALUES (9, 'Capo', 'Ada', NULL, NULL, NULL, 100), (10, 'D''Amico', 'Nicolò', '1980-05-01', '333', 'nicolo@example.org', 101), (11, 'Zeta', 'Bruna', '0000-00-00', '', '', 0);
        INSERT INTO {$t}alunni (idalunno, cognome, nome, datanascita, sesso, codfiscale, certificato, idcomnasc, idclasse, idtutore, autuscita) VALUES
          (1, 'Provetti', 'Ugo', '2015-03-04', 'M', 'PRVGUO15C04H598Q', 0, 7, 1, 1, 'Esce alle 12:30'), (2, 'Provetti', 'Lia', '2012-03-04', 'F', '', 1, 7, 3, 2, NULL), (3, 'Senza', 'Classe', NULL, 'M', '', 0, 0, 0, 0, NULL);
        INSERT INTO {$t}tutori (idtutore, cognome, nome, telcel, email, tipo, idalunno) VALUES (1, 'Provetti', 'Gino', '334', 'gino@example.org', 'P', 1), (2, 'Provetti', 'Gino', '334', 'gino@example.org', 'P', 2);
        INSERT INTO {$t}cambiamenticlasse (idcambiamentoclasse, idalunno, idclasse, datafine) VALUES (1, 1, 2, '$anno-10-15');
        INSERT INTO {$t}cattnosupp (idcattedra, iddocente, idmateria, idclasse, idalunno) VALUES (1, 10, 1, 1, 0), (2, 11, 1, 3, 0), (3, 11, 1, 3, 2);
        INSERT INTO {$t}lezioni (idlezione, idclasse, datalezione, iddocente, idmateria, numeroore, orainizio, argomenti, attivita) VALUES (1, 1, '$anno-11-03', 10, 1, 2, 1, 'Numeri; fino a 20 (ripasso)\\r\\n-- fine', ''), (2, 1, '$anno-11-04', 11, 0, 1, 3, '', ''), (3, 1, '$anno-12-20', 10, 1, 1, 1, 'Dopo la data', '');
        INSERT INTO {$t}firme (idfirma, idlezione, iddocente) VALUES (1, 1, 10), (2, 1, 11);
        INSERT INTO {$t}valutazioniintermedie (idvalint, idalunno, idmateria, iddocente, idclasse, tipo, data, voto, giudizio) VALUES (1, 1, 1, 10, 1, 'O', '$anno-11-03', 7.50, 'Bene'), (2, 1, 1, 10, 1, 'O', '$anno-11-03', 99.00, 'Solo giudizio'), (3, 2, 3, 11, 3, 'S', '$anno-11-05', 5.00, NULL), (4, 2, 3, 11, 3, 'S', '$anno-11-05', 99.00, NULL);
        INSERT INTO {$t}assenze (idassenza, idalunno, data, giustifica, datagiustifica) VALUES (1, 1, '$anno-10-01', 1, '$anno-10-02'), (2, 1, '$anno-11-10', 0, NULL);
        INSERT INTO {$t}ritardi (idritardo, idalunno, data, oraentrata, numeroore, giustifica) VALUES (1, 2, '$anno-11-10', '09:10:00', 1, 0);
        INSERT INTO {$t}usciteanticipate (iduscita, idalunno, data, orauscita, numeroore, giustifica) VALUES (1, 2, '$anno-11-11', '00:00:00', 2, 0);
        INSERT INTO {$t}notealunno (idnotaalunno, idclasse, data, iddocente, testo, provvedimenti) VALUES (1, 3, '$anno-11-12', 11, 'Disturba', '');
        INSERT INTO {$t}noteindalu (idnoteindalu, idnotaalunno, idalunno) VALUES (1, 1, 2);
        INSERT INTO {$t}scrutini (idscrutinio, idclasse, periodo, datascrutinio, stato) VALUES (1, 3, '1', '$anno-11-30', 'C');
        INSERT INTO {$t}valutazionifinali (idvalfin, idalunno, idmateria, votoscritto, votoorale, votounico, assenze, periodo) VALUES (1, 2, 1, '6', '7', '99', 4, '1'), (2, 2, 3, NULL, NULL, '11', 0, '1'), (3, 2, -1, NULL, NULL, '29', 0, '1');
        INSERT INTO {$t}tipiesiti (idtipoesito, descrizione, passaggio) VALUES (1, 'ammesso|alla classe successiva', 0), (2, 'non ammesso|alla classe successiva', 1), (5, 'giudizio sospeso', 2);
        SQL;
    }

    private function carica(string $sql, array $altro = [])
    {
        return $this->post('/impostazioni/lampschool/file', $altro + ['file' => UploadedFile::fake()->createWithContent('copia.sql', $sql)]);
    }

    public function test_importa_un_anno_e_cancella_solo_fino_alla_data(): void
    {
        $anno = anno_corrente();
        $y = $anno->inizio->year;
        $this->travelTo("$y-12-28 10:00");
        $vecchi = Voto::count();
        $dopo = Voto::where('data', '>', "$y-12-01")->count();
        $lezioniDopo = Lezione::where('data', '>', "$y-12-01")->count();
        $this->come('dirigente');
        $this->carica($this->sql($y))->assertSessionHasNoErrors()->assertRedirect();
        $i = ImportazioneLamp::sole();
        $this->get("/impostazioni/lampschool/{$i->id}")->assertOk()->assertSee('Laboratorio di teatro')->assertSee('Fino a quale data');
        $this->assertSame($vecchi, Voto::count());
        $this->post("/impostazioni/lampschool/{$i->id}/avvia")->assertStatus(409);
        $this->put("/impostazioni/lampschool/{$i->id}", ['fino' => ($y + 1).'-12-01'])->assertSessionHasErrors('fino');
        $this->put("/impostazioni/lampschool/{$i->id}", ['fino' => "$y-12-01", 'materie' => [3 => ''], 'indirizzi' => ['']])->assertSessionHasNoErrors()->assertRedirect("/impostazioni/lampschool/{$i->id}/conferma");
        $this->get("/impostazioni/lampschool/{$i->id}/conferma")->assertOk()->assertSee('Che cosa si cancella');
        $this->post("/impostazioni/lampschool/{$i->id}/avvia", ['capito' => 1, 'copia_fatta' => 1, 'data' => "$y-12-02"])->assertSessionHasErrors('data');
        $this->post("/impostazioni/lampschool/{$i->id}/avvia", ['data' => "$y-12-01"])->assertSessionHasErrors('capito');
        $this->post("/impostazioni/lampschool/{$i->id}/avvia", ['capito' => 1, 'copia_fatta' => 1, 'data' => "$y-12-01"])->assertSessionHasNoErrors();
        $this->postJson("/impostazioni/lampschool/{$i->id}/avanza")->assertOk()->assertJson(['inCorso' => false]);
        $i->refresh();
        $this->assertSame('finita', $i->stato, (string) $i->messaggio);
        $this->assertFileDoesNotExist($i->percorso());
        $this->get("/impostazioni/lampschool/{$i->id}")->assertOk()->assertSee('Importazione finita');

        // Classi nei plessi: le medie partono dalla sesta.
        $rodari = Classe::where(['ordine' => 'primaria', 'sede' => 'Rodari'])->sole();
        $media = Classe::where(['ordine' => 'primo_grado', 'anno' => 2, 'sezione' => 'B'])->sole();
        $this->assertTrue(Plesso::where('nome', 'Collodi')->exists());
        $this->assertSame(27, $rodari->ore_settimanali);

        // Persone: i fratelli hanno un solo genitore, il dirigente non diventa un docente.
        $ugo = Alunno::where('cognome', 'Provetti')->where('nome', 'Ugo')->sole();
        $lia = Alunno::where('cognome', 'Provetti')->where('nome', 'Lia')->sole();
        $this->assertSame('Rovato', $ugo->luogo_nascita);
        $this->assertStringContainsString('12:30', $ugo->note_riservate);
        $this->assertCount(2, Genitore::where('nome', 'Gino')->where('cognome', 'Provetti')->sole()->alunni);
        $this->assertFalse(Docente::where('cognome', 'Capo')->exists());
        $this->assertNotNull(Docente::where('cognome', "D'Amico")->sole()->user_id);
        $this->assertSame(["$y-10-15", null], $ugo->iscrizioni()->orderBy('dal')->get()->map(fn ($x) => $x->al ? substr((string) $x->al, 0, 10) : null)->all());

        // Lezioni: due ore per due firme, più la supplenza; quella dopo la data resta fuori.
        $this->assertSame(5, Lezione::where('classe_id', $rodari->id)->count());
        $this->assertSame("Numeri; fino a 20 (ripasso)\r\n-- fine", Lezione::where('classe_id', $rodari->id)->where('ora', 2)->first()->argomento);
        $this->assertSame(1, Lezione::where(['classe_id' => $rodari->id, 'tipo' => 'supplenza'])->count());
        $this->assertSame([7.5, null], Voto::where('alunno_id', $ugo->id)->orderBy('id')->get()->map(fn ($v) => $v->valore === null ? null : (float) $v->valore)->all());
        $this->assertSame([1, 2], Voto::where('alunno_id', $ugo->id)->orderBy('id')->pluck('colonna')->map(fn ($c) => (int) $c)->all());
        $this->assertSame(1, Voto::where('alunno_id', $lia->id)->count());

        $this->assertSame('Collodi', EventoPresenza::where('alunno_id', $ugo->id)->orderBy('data')->first()->classe->sede);
        $this->assertSame(1, EventoPresenza::where('alunno_id', $ugo->id)->whereNotNull('giustificata_il')->count());
        $this->assertSame(2, (int) EventoPresenza::where(['alunno_id' => $lia->id, 'tipo' => 'ritardo'])->sole()->ora);
        $this->assertSame('Disturba', Nota::where('alunno_id', $lia->id)->sole()->testo);

        $s = Scrutinio::where('classe_id', $media->id)->sole();
        $this->assertTrue($s->chiuso());
        $this->assertSame([7, null], ScrutinioVoto::where('scrutinio_id', $s->id)->orderBy('id')->pluck('definitivo')->all());
        $this->assertSame('Molto corretto', ScrutinioEsito::where('scrutinio_id', $s->id)->sole()->giudizio_comportamento);

        // Nel registro resta ciò che viene dopo la data.
        $mie = Classe::whereIn('sede', ['Rodari', 'Collodi', 'Verdi'])->pluck('id');
        $this->assertSame($dopo, Voto::whereNotIn('classe_id', $mie)->count());
        $this->assertSame($lezioniDopo, Lezione::whereNotIn('classe_id', $mie)->count());
        foreach (["/registro/{$rodari->id}?data=$y-11-03", '/classi', route('alunni.index')] as $u) {
            $this->assertSame(200, $this->get($u)->status(), $u);
        }

        // Una seconda importazione dello stesso file non raddoppia nulla.
        $prima = [Alunno::count(), Docente::count(), Genitore::count(), Classe::count(), Lezione::count(), Voto::count()];
        $this->carica($this->sql($y));
        $j = ImportazioneLamp::latest('id')->first();
        $this->assertNotNull($j->analisi['alunni'][2]['uguale']);
        $zeta = Docente::firstWhere('cognome', 'Zeta')->id;
        $teatro = DB::table('materie')->where('nome', 'Laboratorio di teatro')->value('id');
        $this->assertSame($teatro, $j->analisi['materie'][3]['uguale']);
        $this->put("/impostazioni/lampschool/{$j->id}", ['fino' => "$y-12-01", 'docenti' => [11 => $zeta]])->assertSessionHasNoErrors();
        $this->post("/impostazioni/lampschool/{$j->id}/avvia", ['capito' => 1, 'copia_fatta' => 1, 'data' => "$y-12-01"]);
        $this->artisan('registro:importa-lampschool')->assertSuccessful();
        $this->assertSame('finita', $j->refresh()->stato, (string) $j->messaggio);
        $this->assertSame($prima, [Alunno::count(), Docente::count(), Genitore::count(), Classe::count(), Lezione::count(), Voto::count()]);
    }

    public function test_un_anno_passato_non_tocca_quello_in_corso(): void
    {
        $corrente = anno_corrente();
        $y = $corrente->inizio->year - 1;
        $voti = Voto::count();
        $this->come('dirigente');
        $this->carica($this->sql($y, 'ic1_'))->assertSessionHasNoErrors();
        $i = ImportazioneLamp::sole();
        $this->put("/impostazioni/lampschool/{$i->id}", ['fino' => ($y + 1).'-08-31'])->assertSessionHasNoErrors();
        $this->post("/impostazioni/lampschool/{$i->id}/avvia", ['capito' => 1, 'copia_fatta' => 1, 'data' => ($y + 1).'-08-31'])->assertSessionHasNoErrors();
        $this->postJson("/impostazioni/lampschool/{$i->id}/avanza")->assertOk();
        $this->assertSame('finita', $i->refresh()->stato, (string) $i->messaggio);
        $this->assertSame($corrente->id, AnnoScolastico::where('corrente', true)->sole()->id);
        $vecchio = AnnoScolastico::with('periodi')->firstWhere('nome', "$y/".($y + 1));
        $this->assertCount(2, $vecchio->periodi);
        $this->assertSame($voti + 3, Voto::count());
    }

    public function test_solo_la_dirigenza_e_solo_file_di_lampschool(): void
    {
        $this->come('segreteria');
        $this->get('/impostazioni/lampschool')->assertForbidden();
        $this->carica($this->sql(2024))->assertForbidden();
        $this->come('dirigente');
        $this->get('/impostazioni/lampschool')->assertOk();
        $this->carica("CREATE TABLE altro (id int);\nINSERT INTO altro VALUES (1);")->assertSessionHasErrors('prefisso');
        $this->carica($this->sql(2024, 'a_').$this->sql(2023, 'b_'))->assertSessionHasErrors('prefisso');
        $this->assertSame(0, ImportazioneLamp::count());
        $this->carica($this->sql(2024, 'a_').$this->sql(2023, 'b_'), ['prefisso' => 'b_'])->assertSessionHasNoErrors();
        $this->assertSame('2023/2024', ImportazioneLamp::sole()->nome_anno);
        $this->post('/impostazioni/lampschool/database', ['host' => 'localhost;charset=x', 'porta' => 3306, 'database' => 'a', 'utente' => 'b'])->assertSessionHasErrors('host');
        ImportazioneLamp::sole()->delete();
    }

    public function test_il_lettore_regge_testi_a_cavallo_dei_blocchi(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sql');
        $lungo = str_repeat("a'';\\\\ -- /* ", 60000);
        $letto = str_repeat("a';\\ -- /* ", 60000);
        file_put_contents($file, gzencode("INSERT INTO x (a, b) VALUES (1, '$lungo'), (-2.5, NULL), (3, _binary 'z');\n# nota ; '\nINSERT INTO `d`.`y` (`a`) VALUES (4)"));
        $righe = [];
        (new LettoreSql($file))->leggi(fn ($t) => true, function ($t, $r) use (&$righe) {
            $righe[] = [$t, $r];
        });
        unlink($file);
        $this->assertSame([['x', ['a' => '1', 'b' => $letto]], ['x', ['a' => '-2.5', 'b' => null]], ['x', ['a' => '3', 'b' => 'z']], ['y', ['a' => '4']]], $righe);
    }
}
