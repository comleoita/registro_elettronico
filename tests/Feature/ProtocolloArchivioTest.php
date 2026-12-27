<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Corrispondente;
use App\Models\Protocollo\Emergenza;
use App\Models\Protocollo\Fascicolo;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Versamento;
use App\Models\Protocollo\Voce;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\User;
use App\Services\CaselleInArrivo;
use App\Services\Fascicoli;
use App\Services\PassaggioAnno;
use App\Services\Protocollo;
use App\Support\Segreti;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use LogicException;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

/** Registrazione a mano, posta ricevuta, fascicoli, pacchetti e permessi. */
class ProtocolloArchivioTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function registra(string $oggetto = 'Lettera', array $opzioni = []): Registrazione
    {
        return app(Protocollo::class)->registra('entrata', $oggetto, [['nome' => 'lettera.txt', 'mime' => 'text/plain', 'contenuto' => "Testo di $oggetto"]], $opzioni + ['corrispondenti' => [['nome' => 'Comune']]]);
    }

    /** @return array<string, string> */
    private function apriZip(string $file): array
    {
        $z = new ZipArchive;
        $this->assertTrue($z->open($file));
        $dentro = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $dentro[$z->getNameIndex($i)] = $z->getFromIndex($i);
        }
        $z->close();

        return $dentro;
    }

    private const EML = "From: Ufficio Prova <ufficio@example.org>\r\nTo: scuola@example.org\r\nSubject: =?UTF-8?Q?Richiesta_di_attivit=C3=A0?=\r\nDate: Wed, 09 Dec 2026 09:30:00 +0100\r\nMessage-ID: <prova-1@example.org>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"xx\"\r\n\r\n--xx\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nBuongiorno\r\n--xx\r\nContent-Type: application/pdf; name=\"allegato.pdf\"\r\nContent-Disposition: attachment; filename=\"allegato.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\nJVBERi0xLjQKcHJvdmE=\r\n--xx--\r\n";

    public function test_registrazione_a_mano_con_rubrica_fascicolo_e_risposta(): void
    {
        $this->come('segreteria');
        $this->post('/protocollo', ['verso' => 'entrata', 'oggetto' => 'Senza mittente'])->assertSessionHasErrors('corrispondente');
        $dati = ['verso' => 'entrata', 'oggetto' => 'Richiesta di dati', 'corrispondente' => 'Provincia', 'soggetto' => 'pa', 'recapito' => 'provincia@example.org', 'in_rubrica' => 1, 'mezzo' => 'pec', 'mittente_protocollo' => '77/A', 'voce_id' => Voce::trova('I.7')->id, 'fascicoli' => ['s:1'],
            'documenti' => [UploadedFile::fake()->createWithContent('uno.pdf', "%PDF-1.4\nuno"), UploadedFile::fake()->createWithContent('due.pdf', "%PDF-1.4\ndue")], 'rispondere_entro' => '2026-12-20', 'uffici' => ['Didattica'], 'salva_modello' => 'Richieste della Provincia'];
        $this->post('/protocollo', $dati)->assertSessionHasNoErrors();
        $r = Registrazione::latest('id')->first();
        $this->assertSame(['Provincia', '77/A', 2, 1], [$r->controparte, $r->mittente_protocollo, $r->documenti()->count(), $r->assegnazioni()->count()]);
        $this->assertSame('studente', $r->fascicoli->sole()->tipo);
        $this->assertDatabaseHas('protocollo_corrispondenti', ['nome' => 'Provincia', 'email' => null, 'pec' => 'provincia@example.org']);
        $this->get('/protocollo')->assertOk()->assertSee('Richiesta di dati');
        $this->get("/protocollo/nuovo?risposta={$r->id}")->assertOk()->assertSee('Risposta: Richiesta di dati');
        $this->post('/protocollo', ['verso' => 'uscita', 'oggetto' => 'Risposta', 'corrispondente' => 'Provincia', 'altri' => "Comune\nRegione", 'risposta' => $r->id])->assertSessionHasNoErrors();
        $x = Registrazione::latest('id')->first();
        $this->assertNotNull($r->fresh()->risposta_il);
        $this->assertCount(3, $x->soggetti);
        $this->get("/protocollo/{$x->id}")->assertOk()->assertSee('Regione')->assertSee($r->numero_completo);
        foreach (['ricevuta', 'foglio'] as $pdf) {
            $this->get("/protocollo/{$r->id}/$pdf")->assertOk();
        }
        foreach (['csv', 'xlsx', 'pdf'] as $f) {
            $this->get("/protocollo/registro/$f")->assertOk();
        }
        $this->post("/protocollo/{$r->id}/aggiungi", ['documento' => UploadedFile::fake()->createWithContent('tre.pdf', "%PDF-1.4\ntre"), 'nota' => 'Arrivato dopo'])->assertSessionHasNoErrors();
        $this->assertSame(3, $r->documenti()->count());
        $this->get('/protocollo/registro?q=dati&verso=entrata&anno=2026&stato=senza_fascicolo')->assertOk()->assertDontSee('Richiesta di dati');
        $this->delete('/protocollo/impostazioni/rubrica/'.Corrispondente::firstWhere('nome', 'Provincia')->id)->assertSessionHasNoErrors();
    }

    public function test_posta_caricata_e_busta_pec(): void
    {
        $this->come('segreteria');
        $prima = Attesa::count();
        $eml = fn ($c, $n = 'posta.eml') => ['posta' => [UploadedFile::fake()->createWithContent($n, $c)]];
        $this->post('/protocollo/attese', $eml(self::EML))->assertSessionHasNoErrors();
        $this->post('/protocollo/attese', $eml(self::EML, 'ancora.eml'));
        $this->assertSame($prima + 1, Attesa::count(), 'Lo stesso messaggio non si carica due volte');
        $a = Attesa::latest('id')->first();
        $this->assertSame('Richiesta di attività', $a->oggetto);
        $this->assertSame(['Ufficio Prova', 'email', 2], [$a->dati['corrispondenti'][0]['nome'], $a->dati['mezzo'], count($a->dati['documenti'])]);
        $this->get("/protocollo/nuovo?attesa={$a->id}")->assertOk()->assertSee('Ufficio Prova')->assertSee('allegato.pdf');
        $this->get("/protocollo/attese/{$a->id}/file/1")->assertOk();
        $this->post('/protocollo', ['attesa' => $a->id, 'verso' => 'entrata', 'oggetto' => $a->oggetto, 'corrispondente' => 'Ufficio Prova', 'recapito' => 'ufficio@example.org'])->assertSessionHasNoErrors();
        $r = $a->fresh()->registrazione;
        $this->assertSame(["%PDF-1.4\nprova"], $r->documenti->where('nome', 'allegato.pdf')->map->contenuto()->values()->all());
        $this->post('/protocollo/attese', $eml(self::EML));
        $this->assertSame($prima + 1, Attesa::count(), 'Già protocollato: non torna in attesa');

        $pec = "From: \"Per conto di: ufficio@example.org\" <posta-certificata@example.net>\r\nSubject: POSTA CERTIFICATA: Avviso\r\nMessage-ID: <busta@example.net>\r\nX-Trasporto: posta-certificata\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"yy\"\r\n\r\n--yy\r\nContent-Type: text/plain\r\n\r\nMessaggio di posta certificata\r\n--yy\r\nContent-Type: message/rfc822; name=\"postacert.eml\"\r\nContent-Disposition: inline; filename=\"postacert.eml\"\r\n\r\n".self::EML."\r\n--yy--\r\n";
        $this->post('/protocollo/attese', $eml($pec))->assertSessionHasNoErrors();
        $b = Attesa::latest('id')->first();
        $this->assertSame(['Richiesta di attività', 'Ufficio Prova', 'pec'], [$b->oggetto, $b->dati['corrispondenti'][0]['nome'], $b->dati['mezzo']]);
        $file = array_column($b->dati['documenti'], 'percorso');
        $this->delete("/protocollo/attese/{$b->id}", ['motivo' => 'Pubblicità'])->assertSessionHasNoErrors();
        $this->assertSame('scartata', $b->fresh()->stato);
        foreach ($file as $f) {
            Storage::assertMissing($f);
        }
        $this->post('/protocollo/attese', $eml("rotto\0\xff", 'rotto.eml'))->assertSessionHasNoErrors();
    }

    public function test_casella_spenta_finche_mancano_i_dati_poi_legge_solo_i_messaggi_nuovi(): void
    {
        $casella = app(CaselleInArrivo::class);
        $this->assertFalse($casella->attiva('peo') || $casella->attiva('pec'));
        $this->assertSame(0, $casella->leggi());
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'imap-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/1.eml", str_replace('prova-1', 'vecchio', self::EML));
        // Un piccolo server IMAP di prova: serve i file numerati della cartella.
        file_put_contents("$dir/server.php", <<<'PHP'
            <?php
            $s = stream_socket_server('tcp://127.0.0.1:0');
            file_put_contents(__DIR__.'/porta', explode(':', stream_socket_get_name($s, false))[1]);
            while ($c = @stream_socket_accept($s, 60)) {
                fwrite($c, "* OK pronto\r\n");
                while (($r = fgets($c)) !== false) {
                    [$t, $cmd] = explode(' ', trim($r), 2);
                    file_put_contents(__DIR__.'/comandi', "$cmd\n", FILE_APPEND);
                    $id = array_map(fn ($f) => (int) basename($f), glob(__DIR__.'/*.eml'));
                    if (str_starts_with($cmd, 'LOGIN') && $cmd !== 'LOGIN "casella" "pa\"rola"') { fwrite($c, "$t NO rifiutato\r\n"); continue; }
                    if (str_starts_with($cmd, 'EXAMINE')) { fwrite($c, "* OK [UIDVALIDITY 7] ok\r\n"); }
                    if (preg_match('/^UID SEARCH UID (\d+)/', $cmd, $m)) { fwrite($c, '* SEARCH '.implode(' ', array_unique([...array_filter($id, fn ($x) => $x >= $m[1]), max($id)]))."\r\n"); }
                    if (preg_match('/^UID FETCH (\d+)/', $cmd, $m)) { $x = file_get_contents(__DIR__."/$m[1].eml"); fwrite($c, "* 1 FETCH (UID $m[1] BODY[] {".strlen($x)."}\r\n$x)\r\n"); }
                    fwrite($c, "$t OK fatto\r\n");
                    if ($cmd === 'LOGOUT') { break; }
                }
                fclose($c);
            }
            PHP);
        $server = new Process([PHP_BINARY, "$dir/server.php"]);
        $server->start();
        try {
            for ($i = 0; $i < 100 && ! is_file("$dir/porta"); $i++) {
                usleep(50000);
            }
            foreach (['attiva' => '1', 'host' => '127.0.0.1', 'porta' => trim(file_get_contents("$dir/porta")), 'utente' => 'casella', 'protezione' => 'nessuna'] as $k => $v) {
                Impostazione::scrivi("casella_peo_$k", $v);
            }
            Segreti::scrivi('casella_peo_password', 'sbagliata');
            Once::flush();
            $this->assertSame(0, $casella->leggi());
            $this->assertStringContainsString('non accettati', impostazione('casella_peo_errore'));
            Segreti::scrivi('casella_peo_password', 'pa"rola');
            $prima = Attesa::count();
            $this->assertSame(0, $casella->leggi(), 'La posta vecchia non si importa');
            file_put_contents("$dir/2.eml", self::EML);
            $this->assertSame(1, $casella->leggi());
            $this->assertSame(0, $casella->leggi());
            $this->assertSame([$prima + 1, 'Richiesta di attività'], [Attesa::count(), Attesa::latest('id')->first()->oggetto]);
            $comandi = file_get_contents("$dir/comandi");
            $this->assertStringNotContainsString('SELECT', $comandi);
            $this->assertStringNotContainsString('STORE', $comandi, 'La casella si legge soltanto');
            $this->assertStringNotContainsString('rola', (string) Impostazione::where('chiave', 'casella_peo_password')->value('valore'));
        } finally {
            $server->stop(1);
            (new Filesystem)->deleteDirectory($dir);
        }
    }

    public function test_fascicolo_dello_studente_unico_negli_anni_e_chiusura(): void
    {
        $s = app(Fascicoli::class);
        $a = Alunno::find(1);
        $f = $s->studente($a);
        $this->assertSame($f->id, $s->studente($a)->id);
        $r = $this->registra('Certificato', ['fascicoli' => [$f]]);
        $s->inserisci($f, $r);
        $this->assertSame(1, $f->registrazioni()->whereKey($r->id)->count());
        // Il fascicolo di una persona si riapre da solo se arriva un documento; un affare concluso no.
        $s->chiudi($f);
        $s->inserisci($f->fresh(), $this->registra());
        $this->assertNull($f->fresh()->chiuso_il);
        $affare = $s->apri(['tipo' => 'affare', 'oggetto' => 'Gara', 'voce_id' => Voce::trova('I.1')->id]);
        $s->chiudi($affare);
        $this->assertThrows(fn () => $s->inserisci($affare->fresh(), $this->registra()), LogicException::class);
        $s->riapri($affare->fresh());
        $s->inserisci($affare->fresh(), $r);
        $this->assertThrows(fn () => $f->fresh()->delete(), LogicException::class);
        $this->come('segreteria');
        $this->get('/studenti/1')->assertOk()->assertSee('protocollo/fascicoli/studente/1');
        $this->get('/protocollo/fascicoli/studente/1')->assertRedirect("/protocollo/fascicoli/{$f->id}");
        $this->post('/protocollo/fascicoli', ['oggetto' => 'Iscrizione', 'genitore_id' => $f->id])->assertSessionHasNoErrors();
        $sotto = Fascicolo::latest('id')->first();
        $this->post("/protocollo/fascicoli/{$sotto->id}/documenti", ['numero' => "{$r->numero}/2026"])->assertSessionHasNoErrors();
        $this->get("/protocollo/fascicoli/{$f->id}")->assertOk()->assertSee('Iscrizione')->assertSee('Certificato');
        $this->getJson('/protocollo/fascicoli/cerca?q='.urlencode($a->cognome))->assertOk()->assertJsonFragment(['valore' => "f:{$f->id}"]);
        $this->delete("/protocollo/fascicoli/{$sotto->id}/documenti/{$r->id}")->assertSessionHasNoErrors();
        $this->assertNotNull($r->fresh());
    }

    public function test_zip_del_fascicolo_senza_i_documenti_riservati(): void
    {
        $s = app(Fascicoli::class);
        $f = $s->studente(Alunno::find(1));
        $this->registra('Aperta', ['fascicoli' => [$f]]);
        $this->registra('Segreta', ['fascicoli' => [$f], 'riservata' => true, 'autore' => User::firstWhere('username', 'dirigente')]);
        $segreto = $s->apri(['tipo' => 'affare', 'oggetto' => 'Sotto riservato', 'genitore_id' => $f->id, 'riservato' => true]);
        $this->registra('Nel riservato', ['fascicoli' => [$segreto]]);
        $dentro = fn () => $this->apriZip($this->get("/protocollo/fascicoli/{$f->id}/zip")->assertOk()->baseResponse->getFile()->getPathname());
        $this->come('segreteria');
        $z = $dentro();
        $this->assertContains('Testo di Aperta', $z);
        $this->assertNotContains('Testo di Segreta', $z);
        $this->assertStringContainsString('Riservato', $z['indice.csv']);
        $this->assertStringNotContainsString('Segreta', $z['indice.csv']);
        $this->assertStringNotContainsString('Nel riservato', $z['indice.csv']);
        $this->come('dirigente');
        $z = $dentro();
        $this->assertContains('Testo di Segreta', $z);
        $this->assertContains('Testo di Nel riservato', $z);
        $this->assertStringContainsString(hash('sha256', 'Testo di Aperta'), $z['indice.csv']);
    }

    public function test_pacchetto_di_versamento_verificabile_e_non_dichiarato_conservato(): void
    {
        $r = $this->registra('Da versare & conservare');
        Carbon::setTestNow('2026-12-11 08:00:00');
        $this->artisan('registro:protocollo');
        $dati = ['dal' => '2026-12-10', 'al' => '2026-12-10'];
        $this->come('segreteria');
        $this->post('/protocollo/impostazioni/versamenti', $dati)->assertForbidden();
        $this->come('dirigente');
        $this->post('/protocollo/impostazioni/versamenti', ['al' => '2026-12-11'] + $dati)->assertSessionHasErrors('al');
        // I file dei dati dimostrativi non sono nell'archivio finto: qui bastano i documenti di questa prova.
        $file = Registrazione::where('id', '<', $r->id)->with('documenti')->get()->flatMap->documenti;
        foreach ($file as $d) {
            DB::table($d->getTable())->where('id', $d->id)->delete();
        }
        $risposta = $this->post('/protocollo/impostazioni/versamenti', $dati)->assertOk();
        $z = $this->apriZip($risposta->baseResponse->getFile()->getPathname());
        $righe = array_map(fn ($x) => str_getcsv($x, ';', '"', ''), array_slice(array_filter(explode("\n", $z['indice.csv'])), 1));
        $this->assertCount(count($z) - 1, $righe, 'Ogni file ha la sua riga nell\'indice');
        foreach ($righe as [, , , $nome, $impronta]) {
            $this->assertSame($impronta, hash('sha256', $z[$nome]), $nome);
        }
        $this->assertArrayHasKey('registri/2026-12-10.pdf', $z);
        $this->assertNotFalse(simplexml_load_string($z["documenti/2026/{$r->progressivo}/metadati.xml"]));
        $v = Versamento::sole();
        $this->assertNull($v->consegnato_il, 'Il pacchetto non risulta consegnato finché qualcuno non lo scrive');
        $this->get('/protocollo/impostazioni/conservazione')->assertOk()->assertSee('conservatore');
        $this->put("/protocollo/impostazioni/versamenti/{$v->id}", ['consegnato_il' => '2026-12-11', 'rapporto' => 'RdV 12'])->assertSessionHasNoErrors();
        $this->assertSame('RdV 12', $v->fresh()->rapporto);
    }

    public function test_registro_di_emergenza_riportato_nel_registro(): void
    {
        $this->come('segreteria');
        $this->get('/protocollo/impostazioni/emergenze/modulo')->assertOk();
        $dati = ['causa' => 'Manca la corrente', 'autorizzazione' => 'Provvedimento 5', 'dal' => '2026-12-09 08:00', 'al' => '2026-12-09 13:00'];
        $this->come('docente.italiano');
        $this->post('/protocollo/impostazioni/emergenze', $dati)->assertForbidden();
        $this->come('dirigente');
        $this->post('/protocollo/impostazioni/emergenze', $dati)->assertSessionHasNoErrors();
        $e = Emergenza::sole();
        $this->come('segreteria');
        $r = ['verso' => 'entrata', 'oggetto' => 'Durante il guasto', 'corrispondente' => 'Comune', 'emergenza_id' => $e->id, 'emergenza_numero' => 1, 'emergenza_il' => '2026-12-09 09:00'];
        $this->post('/protocollo', $r)->assertSessionHasNoErrors();
        $this->post('/protocollo', $r)->assertSessionHasErrors('emergenza_numero');
        $this->assertSame([1, $e->id], Registrazione::latest('id')->first()->only(['emergenza_numero', 'emergenza_id']) === ['emergenza_numero' => 1, 'emergenza_id' => $e->id] ? [1, $e->id] : []);
    }

    public function test_permesso_protocollo_dato_a_una_persona(): void
    {
        $r = $this->registra('Vista dal protocollo');
        $doc = User::firstWhere('username', 'docente.italiano');
        $this->come('docente.italiano');
        foreach (['/protocollo/registro', '/protocollo/nuovo', '/protocollo/fascicoli', "/protocollo/{$r->id}", '/protocollo/impostazioni'] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->post('/protocollo', ['verso' => 'interno', 'oggetto' => 'Non posso'])->assertForbidden();
        $this->come('segreteria');
        $this->post('/protocollo/impostazioni/persone', ['persone' => [$doc->id]])->assertForbidden();
        $this->come('dirigente');
        $this->post('/protocollo/impostazioni/persone', ['persone' => [$doc->id, User::firstWhere('username', 'genitore1')->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, Incarico::attivi()->where('tipo', 'protocollo')->count());
        $this->come('docente.italiano');
        $this->get('/protocollo/registro')->assertOk()->assertSee('Vista dal protocollo');
        $this->post('/protocollo', ['verso' => 'interno', 'oggetto' => 'Ora posso'])->assertSessionHasNoErrors();
        // Annullare e gestire i permessi resta agli uffici.
        $this->post("/protocollo/{$r->id}/annulla", ['motivo' => 'Prova di annullo', 'provvedimento' => 'Nessuno'])->assertForbidden();
        $this->get('/protocollo/impostazioni/persone')->assertForbidden();
        $this->come('dirigente');
        $this->delete('/protocollo/impostazioni/persone/'.Incarico::where('tipo', 'protocollo')->value('id'))->assertSessionHasNoErrors();
        $this->come('docente.italiano');
        $this->get('/protocollo/registro')->assertForbidden();
    }

    public function test_famiglie_fuori_dal_protocollo(): void
    {
        $r = $this->registra();
        foreach (['genitore1', 'studente1'] as $chi) {
            $this->come($chi);
            foreach (['/protocollo', '/protocollo/registro', '/protocollo/fascicoli', '/protocollo/fascicoli/studente/1', "/protocollo/{$r->id}", "/protocollo/{$r->id}/ricevuta", "/protocollo/documenti/{$r->documenti[0]->id}"] as $u) {
                $this->get($u)->assertForbidden();
            }
        }
    }

    public function test_dati_della_scuola_e_password_della_casella(): void
    {
        $this->come('dirigente');
        $this->get('/protocollo/impostazioni/dati')->assertOk();
        $this->get('/protocollo/impostazioni/manuale')->assertOk();
        $this->come('segreteria');
        $this->put('/protocollo/impostazioni/dati', [])->assertForbidden();
    }

    public function test_annullare_il_passaggio_d_anno_non_tocca_protocolli_e_fascicoli(): void
    {
        $f = app(Fascicoli::class)->studente(Alunno::find(1));
        $gia = $f->registrazioni()->count();
        $this->registra('Prima del passaggio', ['fascicoli' => [$f]]);
        $finale = anno_corrente()->periodi->firstWhere('finale', true);
        foreach (Classe::correnti()->get() as $c) {
            $x = Scrutinio::create(['classe_id' => $c->id, 'periodo_id' => $finale->id, 'stato' => 'chiuso', 'chiuso_il' => now()]);
            foreach ($c->iscrizioni()->whereNull('al')->pluck('alunno_id') as $a) {
                ScrutinioEsito::create(['scrutinio_id' => $x->id, 'alunno_id' => $a, 'comportamento' => 9, 'esito' => $c->terminale() ? 'ammesso_esame' : 'ammesso']);
            }
        }
        $this->come('dirigente');
        $this->post('/impostazioni/nuovo-anno', ['nome' => '2027/2028', 'inizio' => '2027-09-13', 'fine' => '2028-06-08', 'fine_primo' => '2028-01-31', 'cattedre' => 1])->assertSessionHasNoErrors();
        $s = app(PassaggioAnno::class);
        Carbon::setTestNow('2027-08-20 10:00:00');
        Once::flush();
        $s->attiva($s->bozza(), false);
        Once::flush();
        $this->registra('Dopo il passaggio', ['fascicoli' => [app(Fascicoli::class)->studente(Alunno::find(1))]]);
        $foto = fn () => [Registrazione::orderBy('id')->pluck('numero')->all(), Fascicolo::count(), $f->registrazioni()->count()];
        $prima = $foto();
        $this->assertSame($gia + 2, $prima[2], 'Lo stesso fascicolo raccoglie i documenti dei due anni');
        $this->assertTrue($s->annullabile());
        $s->annulla();
        $this->assertSame($prima, $foto());
    }
}
