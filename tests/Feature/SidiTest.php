<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Impostazione;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Models\Sidi\Codice;
use App\Models\Sidi\Invio;
use App\Services\GestoreScrutinio;
use App\Services\Sidi\Codici;
use App\Services\Sidi\Flusso;
use App\Support\CodiceFiscale;
use App\Support\Comuni;
use App\Support\ModuliRegistro;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;
use ZipArchive;

class SidiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    /** Scrive tutti i codici con valori inventati e completa le schede della classe. */
    private function pronti(Classe $classe): string
    {
        Impostazione::scrivi('istituto_codice', 'XXIS000001');
        Impostazione::scrivi('istituto_comune', 'Roma');
        Impostazione::scrivi('istituto_provincia', 'RM');
        foreach (['sidi_fornitore' => 'FAAA', 'sidi_versione_frequenze' => '20160930', 'sidi_versione_scrutini' => '20170101', 'sidi_versione_esiti' => '20160701', 'sidi_file_scrutini' => '001TB_PROVA.TXT'] as $k => $v) {
            Impostazione::scrivi($k, $v);
        }
        foreach ($classe->alunni as $n => $a) {
            $cf = CodiceFiscale::calcola($a->cognome, $a->nome, $n % 2 ? 'F' : 'M', '2010-02-'.str_pad((string) ($n % 27 + 1), 2, '0', STR_PAD_LEFT), $n ? 'H501' : 'Z110');
            $a->update(['codice_fiscale' => $cf, 'sesso' => $n % 2 ? 'F' : 'M', 'data_nascita' => CodiceFiscale::dati($cf)['data_nascita'], 'luogo_nascita' => $n ? 'Roma' : 'Francia', 'provincia_nascita' => $n ? 'RM' : 'EE', 'cittadinanza' => 'Italiana', 'comune' => 'Tivoli', 'provincia' => 'RM', 'indirizzo' => 'Via Città 1|B', 'cap' => '00019', 'codice_sidi' => (string) (900000 + $a->id)]);
        }
        $c = app(Codici::class);
        $n = 0;
        foreach (array_diff_key($c->voci(), ['scuola' => 1]) as $tipo => $righe) {
            $valori[$tipo] = array_map(function () use ($tipo, &$n) {
                $n++;

                return $tipo === 'prenotazione' ? '99992' : strtoupper(substr($tipo, 0, 1)).$n;
            }, $righe);
        }
        $c->salva($valori);

        return $c->scuola($classe);
    }

    /** @return array<string, string> file dell'archivio */
    private function apri(string $dati): array
    {
        $f = tempnam(sys_get_temp_dir(), 'prova');
        file_put_contents($f, $dati);
        $z = new ZipArchive;
        $z->open($f);
        for ($i = 0; $i < $z->numFiles; $i++) {
            $trovati[$z->getNameIndex($i)] = $z->getFromIndex($i);
        }
        $z->close();
        unlink($f);

        return $trovati;
    }

    private function scrutinio(Classe $classe): Scrutinio
    {
        EventoPresenza::query()->delete();
        $s = app(GestoreScrutinio::class)->apri($classe, anno_corrente()->periodi->firstWhere('finale', true));
        foreach (app(GestoreScrutinio::class)->alunni($s) as $a) {
            foreach ($classe->materiePer($a) as $m) {
                ScrutinioVoto::create(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'materia_id' => $m->id, 'definitivo' => 6, 'ore_assenza' => 3]);
            }
            ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'comportamento' => 9, 'esito' => 'ammesso', 'credito' => 9]);
        }
        $s->update(['stato' => 'chiuso', 'chiuso_il' => now()]);

        return $s;
    }

    public function test_file_delle_frequenze(): void
    {
        $classe = Classe::firstWhere('anno', 1);
        $scuola = $this->pronti($classe);
        $uscito = $classe->alunni[1];
        $uscito->iscrizioni()->where('classe_id', $classe->id)->update(['al' => '2026-11-30', 'motivo_uscita' => 'Trasferimento ad altra scuola']);
        $lascia = $classe->alunni[2];
        $lascia->iscrizioni()->where('classe_id', $classe->id)->update(['al' => '2026-11-30', 'motivo_uscita' => 'Ritiro dalle lezioni']);
        $this->come('segreteria');
        $this->get("/sidi/file/frequenze?scelta=1&scuola=$scuola&classi[]={$classe->id}")->assertOk()->assertDontSee('Prima di preparare');
        $r = $this->post('/sidi/file/frequenze', ['scelta' => 1, 'scuola' => $scuola, 'classi' => [$classe->id]])->assertOk();
        $this->assertStringContainsString("NUOVOAVVIOSCUOLA_{$scuola}_202612101000.zip", $r->headers->get('Content-Disposition'));
        $file = $this->apri($r->getContent());
        $prefisso = "{$scuola}99992".'0001202600NFFAAA20160930202612101000';
        $this->assertSame(["##$prefisso.dat", "{$prefisso}001TB_USR_USER.TXT", "{$prefisso}002TB_ALU_ALUNNI.TXT", "{$prefisso}003TB_ALU_SIT.TXT"], array_keys($file));
        $this->assertSame(51, strlen($prefisso));
        $this->assertSame('', $file["##$prefisso.dat"]);
        $righe = fn (string $n) => array_map(fn ($x) => explode('|', $x), explode("\r\n", rtrim($file[$prefisso.$n])));
        // Il separatore chiude anche l'ultimo campo: dopo l'ultima barra non c'è niente.
        $this->assertCount(27, $righe('001TB_USR_USER.TXT')[0]);
        $this->assertSame('H501', $righe('001TB_USR_USER.TXT')[0][4]);
        $alunni = $righe('002TB_ALU_ALUNNI.TXT');
        $this->assertCount($classe->alunni()->count(), $alunni);
        foreach ($alunni as $x) {
            $this->assertCount(42, $x);
            $this->assertSame('L182', $x[16]);
            $this->assertSame("Via Citta' 1 B", $x[24]);
        }
        $estero = collect($alunni)->firstWhere(11, $classe->alunni[0]->fresh()->codice_fiscale);
        $this->assertSame('', $estero[14]);
        $this->assertSame(app(Codici::class)->stato('Francia'), $estero[35]);
        $curricoli = collect($righe('003TB_ALU_SIT.TXT'))->keyBy(10);
        $this->assertCount(70, $curricoli->first());
        $this->assertSame(['0', '1', '2026-11-30'], [$curricoli["99992{$uscito->id}"][29], $curricoli["99992{$uscito->id}"][37], $curricoli["99992{$uscito->id}"][1]]);
        $this->assertSame('4', $curricoli["99992{$lascia->id}"][37]);
        $this->assertSame('1', $curricoli["99992{$classe->alunni[3]->id}"][29]);
        $this->assertSame(1, preg_match('/^[\x20-\x7e\r\n]*$/', implode('', $file)));
        $i = Invio::first();
        $this->assertSame(hash('sha256', $r->getContent()), $i->impronta);
        $this->put("/sidi/invii/{$i->id}", ['stato' => 'errori', 'nota' => 'Due scarti'])->assertSessionHasNoErrors();
        $this->get('/sidi')->assertSee('Due scarti')->assertSee('Accettato con errori');
        $this->delete("/sidi/invii/{$i->id}")->assertForbidden();
    }

    public function test_senza_codici_il_file_non_si_prepara_ma_le_righe_si_vedono(): void
    {
        $classe = Classe::firstWhere('anno', 1);
        $this->come('segreteria');
        $this->get('/sidi/file/frequenze')->assertOk()->assertSee('Manca: codice del fornitore')->assertSee('Studenti esclusi');
        $this->post('/sidi/file/frequenze', ['scelta' => 1, 'classi' => [$classe->id]])->assertSessionHasErrors();
        $this->assertSame(0, Invio::count());
        $scuola = $this->pronti($classe);
        Impostazione::scrivi('sidi_fornitore', '');
        $this->post('/sidi/file/frequenze', ['scelta' => 1, 'scuola' => $scuola, 'classi' => [$classe->id]])->assertSessionHasErrors();
        $r = $this->post('/sidi/file/frequenze', ['scelta' => 1, 'scuola' => $scuola, 'classi' => [$classe->id], 'righe' => '002TB_ALU_ALUNNI.TXT'])->assertOk();
        $this->assertStringContainsString('.xlsx', $r->headers->get('Content-Disposition'));
        $this->get('/sidi/file/altro')->assertNotFound();
        // Uno studente con un dato mancante resta fuori, gli altri no.
        $a = $classe->alunni->first();
        $a->update(['comune' => 'Paese Che Non Esiste']);
        $this->get("/sidi/file/frequenze?scelta=1&scuola=$scuola&classi[]={$classe->id}")->assertSee('comune di residenza non riconosciuto (Paese Che Non Esiste)')->assertSee('1</strong> escluso', false);
    }

    public function test_file_degli_scrutini_e_degli_esiti(): void
    {
        $classe = Classe::where('anno', 1)->first();
        $scuola = $this->pronti($classe);
        $s = $this->scrutinio($classe);
        [$sospeso, $fermo, $assente, $incoerente, $estero] = $classe->alunni->all();
        $primo = fn ($a) => ScrutinioVoto::firstWhere(['alunno_id' => $a->id, 'materia_id' => $classe->materiePer($a)->first(fn ($m) => ! $m->aGiudizio())->id]);
        $e = fn ($a) => ScrutinioEsito::firstWhere('alunno_id', $a->id);
        $primo($sospeso)->update(['definitivo' => 4]);
        $e($sospeso)->update(['esito' => 'sospeso']);
        $primo($fermo)->update(['definitivo' => null, 'non_classificato' => true]);
        $e($fermo)->update(['esito' => 'non_ammesso']);
        $e($assente)->update(['esito' => 'non_validato']);
        $primo($incoerente)->update(['definitivo' => 5]);
        $e($estero)->update(['esito' => 'estero']);
        $this->come('segreteria');
        $dati = ['scelta' => 1, 'scuola' => $scuola, 'classi' => [$classe->id]];
        $this->get('/sidi/file/scrutini?'.http_build_query($dati))->assertOk()->assertSee('ammesso con un voto sotto il sei')->assertSee('si inserisce a mano sul SIDI', false);
        $file = $this->apri($this->post('/sidi/file/scrutini', $dati)->assertOk()->getContent());
        $this->assertStringContainsString('00VAFAAA20170101', array_key_last($file));
        $this->assertStringEndsWith('001TB_PROVA.TXT', array_key_last($file));
        $righe = collect(explode("\r\n", rtrim(end($file))))->map(fn ($x) => explode('|', $x));
        $righe->each(fn ($x) => $this->assertCount(15, $x));
        $sue = fn ($a) => $righe->where(3, (string) $a->codice_sidi)->values();
        $this->assertCount($classe->materiePer($sospeso)->count() + 1, $sue($sospeso));
        $this->assertSame(['46'], $sue($sospeso)->pluck(7)->unique()->all());
        $this->assertTrue($sue($sospeso)->pluck(11)->contains('QUATTRO'));
        $this->assertTrue($sue($sospeso)->pluck(11)->contains('SEX'));
        $this->assertTrue($sue($fermo)->pluck(11)->contains('NON CLASSIFICATO'));
        $this->assertCount(1, $sue($assente));
        $this->assertSame(['2', '27', '', ''], [$sue($assente)[0][6], $sue($assente)[0][7], $sue($assente)[0][8], $sue($assente)[0][11]]);
        $this->assertCount(0, $sue($incoerente));
        $this->assertCount(0, $sue($estero));
        $this->assertSame('5', $righe[0][2]);
        // Dopo il recupero di settembre l'esito di integrazione compare e i voti possono essere tutti sufficienti.
        $primo($sospeso)->update(['definitivo' => 6]);
        $e($sospeso)->update(['esito_integrativo' => 'ammesso']);
        $file = $this->apri($this->post('/sidi/file/esiti', $dati)->assertOk()->getContent());
        $this->assertStringEndsWith('001TB_ALU_ESI_FIN.TXT', array_key_last($file));
        $this->assertStringContainsString("$scuola|2026|{$sospeso->codice_sidi}|1|0|46|22|\r\n", end($file));
        $this->assertStringContainsString("$scuola|2026|{$assente->codice_sidi}|1|2|27||\r\n", end($file));
        // Senza il nome del file, che il Ministero non pubblica, l'archivio non si crea.
        Impostazione::scrivi('sidi_file_scrutini', '');
        $this->post('/sidi/file/scrutini', $dati)->assertSessionHasErrors();
        $s->update(['stato' => 'aperto']);
        $this->get('/sidi/file/scrutini?'.http_build_query($dati))->assertSee('lo scrutinio finale non è chiuso');
        $this->assertNotContains(5, Flusso::crea('scrutini')->ammesse(Classe::correnti()->get())->pluck('anno')->all());
    }

    private function csv(array $righe, string $nome = 'Dati_Alunni.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, implode("\n", array_map(fn ($r) => implode(';', $r), $righe)));
    }

    public function test_confronto_con_un_elenco(): void
    {
        [$a, $b, $c] = Alunno::whereHas('iscrizioneCorrente', fn ($q) => $q->whereNull('al'))->orderBy('id')->take(3)->get()->all();
        $a->update(['cap' => null, 'comune' => 'Rovato']);
        $c->update(['codice_sidi' => '555']);
        $nuovo = $this->fiscale('PROVA', 'NUOVO');
        $genitore = $this->fiscale('PROVA', 'MADRE', '1980-01-01', 'F');
        $this->come('segreteria');
        $this->get('/sidi/elenco/confronto')->assertRedirect('/sidi/elenco');
        $this->post('/sidi/elenco', ['file' => $this->csv([
            ['Esportazione alunni'],
            ['Codice Alunno', 'Cognome', 'Nome', 'Codice Fiscale', 'Data Nascita', 'CAP', 'Comune Residenza', 'Colonna strana', 'Cognome Genitore 1', 'Nome Genitore 1', 'CF Genitore 1'],
            ['101', strtoupper($a->cognome), strtoupper($a->nome), $a->codice_fiscale, $a->data_nascita->format('d/m/Y'), '00019', 'TIVOLI', 'x', 'PROVA', 'MADRE', $genitore],
            ['102', $b->cognome, $b->nome, '', $b->data_nascita->format('d/m/Y'), '', '', '', '', '', ''],
            ['777', $c->cognome, $c->nome, $c->codice_fiscale, $c->data_nascita->format('d/m/Y'), '', '', '', '', '', ''],
            ['104', 'PROVA', 'NUOVO', $nuovo, '01/01/2010', '00019', 'TIVOLI', '', 'PROVA', 'MADRE', $genitore],
            ['105', 'SENZA', 'CODICE', '', '01/01/2010', '', '', '', '', '', ''],
        ])])->assertRedirect('/sidi/elenco/colonne');
        $this->assertStringNotContainsString($nuovo, Storage::get(Storage::files('sidi')[0]));
        $this->get('/sidi/elenco/colonne')->assertOk()->assertSee('Colonna strana');
        $colonne = ['codice_sidi', 'cognome', 'nome', 'codice_fiscale', 'data_nascita', 'cap', 'comune', '', 'gen1_cognome', 'gen1_nome', 'gen1_cf'];
        $this->post('/sidi/elenco/colonne', ['colonne' => ['cognome', 'cognome', 'nome']])->assertSessionHasErrors();
        $this->post('/sidi/elenco/colonne', ['colonne' => $colonne])->assertRedirect('/sidi/elenco/confronto');
        $this->get('/sidi/elenco/confronto')->assertOk()->assertSee('ha un altro codice SIDI (555)')->assertSee('manca il codice fiscale')->assertSee('Mancano nell');
        $this->get('/sidi/elenco/differenze/csv')->assertOk();
        $this->post('/sidi/elenco/applica', ['collega' => 1, 'completa' => 1, 'genitori' => 1, 'nuovi' => [3, 4]])->assertRedirect('/sidi')->assertSessionHasNoErrors();
        $a->refresh();
        // I dati vuoti si riempiono, quelli diversi restano finché non lo chiede la segreteria.
        $this->assertSame(['101', '00019', 'Rovato'], [$a->codice_sidi, $a->cap, $a->comune]);
        $this->assertTrue($a->genitori()->where('codice_fiscale', $genitore)->exists());
        $this->assertSame('102', $b->fresh()->codice_sidi);
        $this->assertSame('555', $c->fresh()->codice_sidi);
        $n = Alunno::firstWhere('codice_fiscale', $nuovo);
        $this->assertSame(['Prova', 'Nuovo', '104', 'Tivoli'], [$n->cognome, $n->nome, $n->codice_sidi, $n->comune]);
        $this->assertSame(0, Alunno::where('cognome', 'Senza')->count());
        $this->assertSame([], Storage::files('sidi'));
        // Con la richiesta esplicita il dato cambia.
        $this->post('/sidi/elenco', ['solo_iscrizioni' => 1, 'file' => $this->csv([['Codice SIDI', 'Cognome', 'Nome', 'Comune di residenza'], ['101', $a->cognome, $a->nome, 'TIVOLI']])]);
        $this->post('/sidi/elenco/colonne', ['colonne' => ['codice_sidi', 'cognome', 'nome', 'comune']]);
        $this->get('/sidi/elenco/confronto')->assertDontSee('Mancano nell');
        $this->post('/sidi/elenco/applica', ['sostituisci' => [0]]);
        $this->assertSame('Tivoli', $a->fresh()->comune);
        $this->come('docente.arte');
        $this->get('/sidi/elenco')->assertForbidden();
    }

    public function test_formati_dell_elenco(): void
    {
        $a = Alunno::first();
        $righe = [['Codice SIDI', 'Cognome', 'Nome', 'Codice Fiscale'], ['201', $a->cognome, $a->nome, $a->codice_fiscale]];
        $xls = new Spreadsheet;
        $xls->getActiveSheet()->fromArray($righe);
        $cartella = sys_get_temp_dir().'/sidi'.uniqid();
        mkdir($cartella);
        IOFactory::createWriter($xls, 'Xlsx')->save("$cartella/a.xlsx");
        IOFactory::createWriter($xls, 'Xls')->save("$cartella/a.xls");
        $tabella = fn ($t) => '<table><tr><td>titolo</td></tr></table><table>'.implode('', array_map(fn ($r) => '<tr><td>'.implode('</td><td>', $r).'</td></tr>', $t)).'</table>';
        file_put_contents("$cartella/html.xls", '<html><body>'.$tabella($righe).'</body></html>');
        $z = new ZipArchive;
        $z->open("$cartella/a.zip", ZipArchive::CREATE);
        $z->addFromString('altro.csv', "Pippo;Pluto\n1;2");
        $z->addFromString('dati/alunni.csv', implode("\n", array_map(fn ($r) => implode(';', $r), $righe)));
        $z->addFromString('leggimi.exe', 'no');
        $z->close();
        $this->come('dirigente');
        foreach (['a.xlsx', 'a.xls', 'html.xls', 'a.zip'] as $f) {
            $this->post('/sidi/elenco', ['file' => new UploadedFile("$cartella/$f", $f, null, null, true)])->assertRedirect('/sidi/elenco/colonne');
            $this->get('/sidi/elenco/colonne')->assertOk()->assertSee($a->codice_fiscale);
        }
        $this->get('/sidi/elenco/colonne?tabella=altro.csv')->assertOk()->assertSee('Pluto');
        $this->delete('/sidi/elenco');
        $this->assertSame([], Storage::files('sidi'));
        $this->post('/sidi/elenco', ['file' => UploadedFile::fake()->createWithContent('vuoto.csv', '')])->assertSessionHasErrors('file');
        array_map('unlink', glob("$cartella/*"));
        rmdir($cartella);
    }

    public function test_codici(): void
    {
        $this->come('segreteria');
        $this->get('/sidi/codici')->assertOk()->assertSee('Piani di studi');
        $m = array_key_first(app(Codici::class)->voci()['materia']);
        $this->put('/sidi/codici', ['codici' => ['materia' => [md5((string) $m) => ' i043 ', md5('inventata') => 'X']]])->assertSessionHasNoErrors();
        $this->assertSame(['I043'], Codice::where('tipo', 'materia')->pluck('codice')->all());
        $this->put('/sidi/codici', ['codici' => ['materia' => [md5((string) $m) => 'A|B']]])->assertSessionHasErrors();
        $this->put('/sidi/codici', ['codici' => ['altro' => ['x' => 'y']]])->assertSessionHasErrors();
        $this->put('/sidi/codici', ['codici' => ['materia' => [md5((string) $m) => '']]]);
        $this->assertSame(0, Codice::where('tipo', 'materia')->count());
        $this->put('/sidi/pacchetto', ['sidi_fornitore' => 'troppo lungo'])->assertSessionHasErrors('sidi_fornitore');
        $this->put('/sidi/pacchetto', ['sidi_fornitore' => 'faaa', 'sidi_file_scrutini' => '../../x.txt'])->assertSessionHasErrors('sidi_file_scrutini');
        $this->put('/sidi/pacchetto', ['sidi_fornitore' => 'faaa'])->assertSessionHasNoErrors();
        $this->assertSame('FAAA', impostazione('sidi_fornitore'));
        // Una classe può avere un codice meccanografico diverso.
        $c = Classe::firstWhere('anno', 5);
        app(Codici::class)->salva(['scuola' => [$c->id => 'XXPS000002']]);
        $this->assertSame([$c->id], (new Codici)->scuole()['XXPS000002']->pluck('id')->all());
    }

    public function test_prospetti(): void
    {
        $classe = Classe::firstWhere('anno', 3);
        $this->scrutinio($classe);
        $a = $classe->alunni->first();
        $a->update(['codice_sidi' => '424242']);
        EventoPresenza::create(['alunno_id' => $a->id, 'classe_id' => $classe->id, 'data' => '2026-11-10', 'tipo' => 'assenza']);
        EventoPresenza::create(['alunno_id' => $a->id, 'classe_id' => $classe->id, 'data' => '2026-11-11', 'tipo' => 'assenza']);
        $this->come('segreteria');
        foreach (['studenti', 'genitori', 'docenti', 'assenze', 'voti', 'esiti', 'crediti', 'competenze', 'lavoro'] as $p) {
            $this->get("/sidi/prospetti?quale=$p")->assertOk();
            $this->get("/sidi/prospetti?quale=$p&classe={$classe->id}")->assertOk();
            foreach (['csv', 'xlsx', 'pdf'] as $f) {
                $this->get("/sidi/prospetti/$p/$f?classe={$classe->id}")->assertOk();
            }
        }
        $this->assertMatchesRegularExpression('/424242;[^;]+;2;0;0/', $this->get("/sidi/prospetti/assenze/csv?classe={$classe->id}&mese=2026-11")->streamedContent());
        $this->assertStringContainsString('AMMESSO/A', $this->get("/sidi/prospetti/esiti/csv?classe={$classe->id}")->streamedContent());
        $this->assertStringContainsString('6 (3 h)', $this->get("/sidi/prospetti/voti/csv?classe={$classe->id}")->streamedContent());
        $this->get('/sidi/prospetti/voti/csv')->assertNotFound();
        // Senza il registro restano solo i dati anagrafici.
        ModuliRegistro::imposta('registro', false);
        $this->get('/sidi/prospetti?quale=voti')->assertOk()->assertDontSee('Voti dello scrutinio');
        $this->get('/sidi/prospetti/voti/csv?classe='.$classe->id)->assertNotFound();
        $this->get('/sidi/file/scrutini')->assertNotFound();
        $this->get('/sidi')->assertOk()->assertDontSee('Scrutini finali con i voti');
    }

    public function test_comuni_dal_nome(): void
    {
        $this->assertSame('H501', Comuni::codice('roma'));
        $this->assertSame('H223', Comuni::codice("Reggio nell'Emilia", 'RE'));
        $this->assertNull(Comuni::codice('Samone'), 'Ce ne sono due: serve la provincia');
        $this->assertNotNull(Comuni::codice('Samone', 'TN'));
        $this->assertNull(Comuni::codice('Inesistente'));
        $this->assertSame("Perche' no", Flusso::testo('Perché  no', 50));
    }

    public function test_codice_nella_scheda_e_nell_importazione(): void
    {
        [$a, $b] = Alunno::take(2)->get()->all();
        $b->update(['codice_sidi' => '999']);
        $this->come('segreteria');
        $this->get("/studenti/{$a->id}/edit")->assertOk()->assertSee('Codice SIDI');
        $this->post('/importazione/alunni', ['file' => $this->csv([['Cognome', 'Nome', 'Codice fiscale', 'Codice SIDI'], [$a->cognome, $a->nome, $a->codice_fiscale, '999']])])->assertSee('già assegnato a un altro studente');
    }
}
