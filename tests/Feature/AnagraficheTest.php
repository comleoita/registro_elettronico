<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Docente;
use App\Models\Genitore;
use App\Models\Materia;
use App\Models\User;
use App\Support\CodiceFiscale;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AnagraficheTest extends TestCase
{
    /** Le anteprime hanno il nome dell'utente: senza disco finto due gruppi eseguiti insieme se le tolgono a vicenda. */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function cf(string $primi15): string
    {
        return $primi15.CodiceFiscale::controllo($primi15);
    }

    public function test_importa_studenti_da_csv(): void
    {
        $this->come('segreteria');
        $uno = $this->cf('RSSMRA10A01H501');
        $csv = "Cognome;Nome;CF;Data di nascita;Classe;Cognome genitore;Nome genitore;CF genitore;Email genitore;Hobby\n"
            ."Dell'Orò;Mària;$uno;01/01/2010;1A;Dell'Orò;Ada;{$this->cf('DLLDAA80A41H501')};ada@example.org;Scacchi\nSenza;Classe;;32/01/2010;9Z;;;;;\n;Vuoto;;;;;;;;\n";
        $file = UploadedFile::fake()->createWithContent('alunni.csv', mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'));
        $this->post('/importazione/alunni', ['file' => $file])->assertOk()->assertSee('Classe 9Z inesistente')->assertSee('hobby')->assertSee('Cognome mancante');
        $this->assertDatabaseMissing('alunni', ['codice_fiscale' => $uno]);
        $this->post('/importazione/alunni/conferma')->assertSessionHas('ok', 'Importazione completata: 1 creati, 0 aggiornati, 2 scartati.');
        $a = Alunno::firstWhere('codice_fiscale', $uno);
        $this->assertSame("Dell'Orò", $a->cognome);
        $this->assertSame('1ª A', $a->classe->nome);
        $this->assertSame('ada@example.org', $a->genitori[0]->email);

        // Ripetere l'importazione aggiorna senza duplicare.
        $this->post('/importazione/alunni', ['file' => UploadedFile::fake()->createWithContent('a.csv', $csv)]);
        $this->post('/importazione/alunni/conferma')->assertSessionHas('ok', 'Importazione completata: 0 creati, 1 aggiornati, 2 scartati.');
        $this->assertSame(1, Genitore::where('email', 'ada@example.org')->count());
        $this->post('/importazione/alunni/conferma')->assertSessionHasErrors();
    }

    public function test_importa_docenti_da_excel(): void
    {
        $f = new Spreadsheet;
        $f->getActiveSheet()->fromArray([['Cognome', 'Nome', 'Codice fiscale', 'Classe di concorso', 'Contratto', 'Dal', 'Al', 'Ore'], ['Nuovo', 'Docente', $this->cf('NVUDNT80A01H501'), 'A026', 'Tempo determinato', 46300, '30/06/2027', 18], ['Altro', 'Docente', $this->cf('LTRDNT80A01H501'), 'Z-99', 'Tempo indeterminato', '', '', '']]);
        $p = tempnam(sys_get_temp_dir(), 'imp');
        (new Xlsx($f))->save($p);
        $this->come('segreteria');
        $this->post('/importazione/docenti', ['file' => new UploadedFile($p, 'docenti.xlsx', null, null, true)])->assertOk()->assertSee('Z-99 inesistente');
        $this->post('/importazione/docenti/conferma')->assertSessionHasNoErrors();
        $d = Docente::firstWhere('cognome', 'Nuovo');
        $this->assertTrue($d->tempo_determinato);
        $this->assertSame('A-26', $d->classeConcorso->codice);
        $this->assertSame('2026-10-05', $d->contratti[0]->dal->format('Y-m-d'));
        unlink($p);
    }

    public function test_esportazioni(): void
    {
        Alunno::find(1)->update(['indirizzo' => '=HYPERLINK("http://x")']);
        $this->come('segreteria');
        foreach (['studenti', 'docenti', 'genitori', 'cattedre'] as $e) {
            $this->get("/$e/esporta/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('PK', $this->get("/$e/esporta/xlsx")->assertOk()->streamedContent());
            $this->assertStringStartsWith("\xEF\xBB\xBF", $this->get("/$e/esporta/csv")->assertOk()->streamedContent());
        }
        $csv = $this->get('/studenti/esporta/csv?classe=1')->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(13, substr_count($csv, "\n"));
        $p = tempnam(sys_get_temp_dir(), 'exp');
        file_put_contents($p, $this->get('/studenti/esporta/xlsx?classe=1')->streamedContent());
        $this->assertSame('Cognome', IOFactory::load($p)->getActiveSheet()->getCell('A1')->getValue());
        unlink($p);
    }

    public function test_contratti_e_credenziali(): void
    {
        $this->come('segreteria');
        $d = Docente::firstWhere('cognome', 'Rizzi');
        $this->post("/docenti/{$d->id}/contratti", ['tipo' => 'breve', 'dal' => '2026-12-01', 'al' => '2026-12-20', 'ore_settimanali' => 18])->assertSessionHasErrors();
        $this->post("/docenti/{$d->id}/contratti", ['tipo' => 'breve', 'dal' => '2026-12-01', 'al' => '2026-12-20', 'ore_settimanali' => 6])->assertSessionHasNoErrors();
        $a = Alunno::create(['cognome' => 'Nuovo', 'nome' => 'Studente', 'codice_fiscale' => $this->cf('NVUSDN10A01H501')]);
        $this->post("/utenti/crea/alunno/{$a->id}")->assertSessionHas('credenziali');
        $this->assertSame('studente.nuovo', $a->fresh()->user->username);
        $this->post("/studenti/{$a->id}/iscrizione", ['classe_id' => 1]);
        $this->post("/studenti/{$a->id}/iscrizione", ['classe_id' => 2]);
        $this->assertSame([1 => '2026-12-09', 2 => null], $a->iscrizioni()->get()->mapWithKeys(fn ($i) => [$i->classe_id => $i->al?->format('Y-m-d')])->all());
        $n = User::count();
        Alunno::create(['cognome' => 'Terzo', 'nome' => 'Nuovo', 'codice_fiscale' => $this->cf('TRZNVU10A01H501')])->iscrizioni()->create(['classe_id' => 1, 'dal' => '2026-09-14']);
        $this->post('/utenti/lettere/stampa', ['chi' => 'studenti', 'classi' => [1]])->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame($n + 1, User::count());
    }

    public function test_cattedre_e_impostazioni(): void
    {
        $this->come('dirigente');
        $d = Docente::firstWhere('cognome', 'Donati');
        $this->post('/cattedre', ['docente_id' => $d->id, 'classi' => [1, 2], 'materia_id' => Materia::firstWhere('sigla', 'MAT')->id, 'tipo' => 'titolare', 'ore_settimanali' => 2])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Attenzione', session('ok'));
        $this->put('/impostazioni/istituto', ['istituto_nome' => 'Liceo Prova'])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Liceo Prova');
        $this->post('/impostazioni/anni', ['nome' => '2027/2028', 'inizio' => '2027-09-13', 'fine' => '2028-06-08', 'suddivisione' => 'trimestre', 'fine_primo' => '2027-12-22'])->assertSessionHasNoErrors();
        $this->assertSame(['Trimestre', 'Pentamestre'], AnnoScolastico::firstWhere('nome', '2027/2028')->periodi->pluck('nome')->all());
        $this->post('/impostazioni/materie', ['nome' => 'Robotica', 'sigla' => 'ROB', 'ordine' => 99, 'tipo' => 'ordinaria', 'fa_media' => 1])->assertSessionHasNoErrors();
        $this->put('/impostazioni/ore', ['ore' => [['inizio' => '08:00', 'fine' => '09:00']]])->assertSessionHasErrors();
    }
}
