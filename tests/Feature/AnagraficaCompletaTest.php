<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Docente;
use App\Models\Genitore;
use App\Models\User;
use App\Services\OpenId;
use App\Services\SchedePersone;
use App\Support\CodiceFiscale;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnagraficaCompletaTest extends TestCase
{
    private function dati(Alunno|Docente|Genitore|User $p, array $altro = []): array
    {
        return $altro + ['cognome' => $p->cognome, 'nome' => $p->nome, 'codice_fiscale' => $p->codice_fiscale];
    }

    public function test_codice_fiscale_omocodia_secolo_e_codice_provvisorio(): void
    {
        $this->assertSame('RSSMRA80A01H501U', CodiceFiscale::calcola('Rossi', 'Mario', 'M', '1980-01-01', 'H501'));
        $this->assertStringStartsWith('FOXGFR', CodiceFiscale::calcola('Fo', 'Gianfranco', 'M', '1980-01-01', 'H501'));
        $this->assertStringStartsWith('DNGMIA', CodiceFiscale::calcola('D\'Angelò', 'Mia', 'F', '1980-01-01', 'H501'));
        $base = CodiceFiscale::calcola('Rossi', 'Anna', 'F', '2010-03-15', 'H620');
        $attesi = ['sesso' => 'F', 'data_nascita' => '2010-03-15', 'belfiore' => 'H620', 'luogo_nascita' => 'Rovigo', 'provincia_nascita' => 'RO'];
        $this->assertSame($attesi + ['omocodia' => false], CodiceFiscale::dati($base));
        // Ogni cifra può diventare una lettera: i dati restano gli stessi, il codice no.
        $o = $base;
        foreach ([14, 13, 12, 10, 9, 7, 6] as $p) {
            $o[$p] = 'LMNPQRSTUV'[(int) $o[$p]];
            $o[15] = CodiceFiscale::controllo(substr($o, 0, 15));
            $this->assertSame($attesi + ['omocodia' => true], CodiceFiscale::dati(strtolower($o)));
        }
        foreach (['', 'RSSMRA80A01H501X', 'RSSMRA80A01H50', substr($o, 0, 15).'9'] as $no) {
            $this->assertFalse(CodiceFiscale::valido($no));
        }
        $impossibile = 'RSSMRA80B30H501';
        $this->assertFalse(CodiceFiscale::valido($impossibile.CodiceFiscale::controllo($impossibile)));
        // Il secolo: un docente nato nel '15 è del 1915, uno studente del 2015.
        $quindici = CodiceFiscale::calcola('Rossi', 'Mario', 'M', '2015-01-01', 'H501');
        $this->assertSame('2015-01-01', CodiceFiscale::dati($quindici)['data_nascita']);
        $this->assertSame('1915-01-01', CodiceFiscale::dati($quindici, CodiceFiscale::ETA_ADULTI)['data_nascita']);
        // Il nome del comune è quello che aveva alla nascita.
        $this->assertSame('Abano', CodiceFiscale::dati(CodiceFiscale::calcola('Rossi', 'Mario', 'M', '1920-01-01', 'A001'), 50)['luogo_nascita']);
        // Nati all'estero: lo Stato al posto del comune. Se il codice non è in elenco il luogo resta da scrivere.
        foreach (['Z129' => 'Romania', 'Z404' => "Stati Uniti d'America", 'Z330' => 'Marocco'] as $codice => $stato) {
            $estero = CodiceFiscale::dati(CodiceFiscale::calcola('Popa', 'Ana', 'F', '2010-01-01', $codice));
            $this->assertSame([$stato, 'EE'], [$estero['luogo_nascita'], $estero['provincia_nascita']]);
        }
        $this->assertNull(CodiceFiscale::dati(CodiceFiscale::calcola('Popa', 'Ana', 'F', '2010-01-01', 'Z118'))['luogo_nascita']);
        $this->assertTrue(CodiceFiscale::valido('12345678903'));
        $this->assertFalse(CodiceFiscale::valido('12345678901'));
        $this->assertNull(CodiceFiscale::dati('12345678903'));
        $this->assertTrue(CodiceFiscale::corrisponde($base, 'Rossi', 'Anna'));
        $this->assertFalse(CodiceFiscale::corrisponde($base, 'Bianchi', 'Anna'));
    }

    public function test_finestra_per_dirigenza_e_segreteria_soltanto(): void
    {
        $prof = Docente::firstWhere('cognome', 'Manzi');
        $urls = ['/anagrafica/studente/1', "/anagrafica/docente/{$prof->id}", '/anagrafica/genitore/1', '/anagrafica/personale/'.User::firstWhere('username', 'segreteria')->id];
        foreach (['dirigente', 'vicedirigente', 'segreteria'] as $chi) {
            $this->come($chi);
            foreach ($urls as $url) {
                $r = $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Codice fiscale')->assertSee('Residenza')->assertSee('#it-user', false)->assertDontSee('<html', false);
                $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
            }
            $this->get($urls[0])->assertOk()->assertSee('<html', false);
            foreach (['studenti', 'docenti', 'genitori', 'utenti'] as $p) {
                $this->get("/$p")->assertOk()->assertSee('data-anagrafica', false)->assertSee('id="anagrafica"', false);
            }
        }
        foreach (['docente.italiano', 'studente1', 'genitore1'] as $chi) {
            $this->come($chi);
            foreach ($urls as $url) {
                $this->get($url)->assertForbidden();
                $this->get("$url/foto")->assertForbidden();
                $this->put($url, [])->assertForbidden();
            }
            $this->post('/anagrafica/codice-fiscale', ['codice_fiscale' => 'X'])->assertForbidden();
            $this->get('/anagrafica/mancanti')->assertForbidden();
        }
        $this->come('segreteria');
        // Chi è docente ha una scheda sola; un'utenza di studente non è personale.
        $this->get("/anagrafica/personale/{$prof->user_id}", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee(route('anagrafica.update', ['docente', $prof->id]), false);
        $this->get('/anagrafica/personale/'.User::firstWhere('username', 'studente1')->id)->assertNotFound();
    }

    public function test_salva_dati_contatti_dei_genitori_e_foto(): void
    {
        Storage::fake();
        $a = Alunno::find(1);
        $g = $a->genitori[0];
        $estraneo = Genitore::whereDoesntHave('alunni', fn ($q) => $q->where('alunni.id', 1))->first();
        $cf = CodiceFiscale::calcola($a->cognome, $a->nome, 'F', '2011-05-20', 'F205');
        $a->update(['luogo_nascita' => null]);
        $this->come('segreteria');
        $dati = $this->dati($a, ['codice_fiscale' => strtolower($cf), 'indirizzo' => 'Via Roma 1', 'cap' => '45100', 'comune' => 'Rovigo', 'provincia' => 'ro', 'cellulare' => '333 1234567', 'telefono' => '0425 1', 'email' => 'a@example.org',
            'foto' => UploadedFile::fake()->image('io.jpg', 900, 1200), 'genitori' => [$g->id => ['cellulare' => '333 7654321', 'email' => 'g@example.org', 'cognome' => 'Altro'], $estraneo->id => ['cellulare' => '000']]]);
        $this->put('/anagrafica/studente/1', $dati, ['Accept' => 'application/json'])->assertOk();
        $a->refresh();
        $this->assertSame([$cf, 'F', '2011-05-20', 'Milano', 'MI', 'RO', '333 1234567'], [$a->codice_fiscale, $a->sesso, $a->data_nascita->format('Y-m-d'), $a->luogo_nascita, $a->provincia_nascita, $a->provincia, $a->cellulare]);
        $this->assertSame($cf, $a->user->codice_fiscale);
        $this->assertSame(['333 7654321', 'g@example.org', $g->cognome], array_values($g->fresh()->only(['cellulare', 'email', 'cognome'])));
        $this->assertNull($estraneo->fresh()->cellulare);
        // La foto è cifrata, rimpicciolita e la vede solo chi gestisce la scuola.
        $vecchia = $a->foto;
        $this->assertFalse(@getimagesizefromstring(Storage::get($vecchia)));
        $this->assertSame([360, 480], array_slice(getimagesizefromstring($this->get('/anagrafica/studente/1/foto')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent()), 0, 2));
        $this->get('/anagrafica/studente/1', ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('data-foto', false);
        $this->put('/anagrafica/studente/1', $this->dati($a, ['foto' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')]), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('foto');
        $this->put('/anagrafica/studente/1', $this->dati($a, ['togli_foto' => 1]))->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->foto);
        Storage::assertMissing($vecchia);
        $this->get('/anagrafica/studente/1/foto')->assertNotFound();
    }

    public function test_codice_obbligatorio_valido_unico_e_coerente(): void
    {
        $this->come('segreteria');
        $a = Alunno::find(1);
        foreach ([null, 'ABC', Alunno::find(2)->codice_fiscale] as $cf) {
            $this->putJson('/anagrafica/studente/1', $this->dati($a, ['codice_fiscale' => $cf]))->assertUnprocessable()->assertJsonValidationErrors('codice_fiscale');
            $this->put('/studenti/1', $this->dati($a, ['codice_fiscale' => $cf]))->assertSessionHasErrors('codice_fiscale');
        }
        $this->putJson('/anagrafica/studente/1', $this->dati($a, ['data_nascita' => '2001-01-01']))->assertJsonValidationErrors('data_nascita');
        $this->post('/docenti', ['cognome' => 'X', 'nome' => 'Y'])->assertSessionHasErrors('codice_fiscale');
        $this->post('/studenti', ['cognome' => 'X', 'nome' => 'Y'])->assertSessionHasErrors('codice_fiscale');
        $this->post('/studenti/1/genitori', ['cognome' => 'X', 'nome' => 'Y', 'parentela' => 'madre'])->assertSessionHasErrors('codice_fiscale');
        $this->post('/utenti', ['cognome' => 'X', 'nome' => 'Y', 'ruolo' => 'ata'])->assertSessionHasErrors('codice_fiscale');
        $nuovo = Alunno::create(['cognome' => 'Senza', 'nome' => 'Codice']);
        $this->post("/utenti/crea/alunno/{$nuovo->id}")->assertSessionHasErrors('codice_fiscale');
        $this->assertNull($nuovo->fresh()->user_id);
        $this->get('/studenti')->assertSee('Una persona non ha');
        $this->get('/anagrafica/mancanti')->assertOk()->assertSee('Senza Codice');
        $r = $this->postJson('/anagrafica/codice-fiscale', ['codice_fiscale' => CodiceFiscale::calcola('Rossi', 'Ada', 'F', '2010-01-02', 'H501'), 'cognome' => 'Bianchi', 'nome' => 'Ada'])->assertOk();
        $this->assertSame(['sesso' => 'F', 'data_nascita' => '2010-01-02', 'luogo_nascita' => 'Roma', 'provincia_nascita' => 'RM'], $r->json('dati'));
        $this->assertStringContainsString('non corrisponde', $r->json('messaggio'));
        $this->postJson('/anagrafica/codice-fiscale', ['codice_fiscale' => 'ABC'])->assertJson(['valido' => false]);
    }

    public function test_dirigenza_protetta(): void
    {
        [$capo, $vice] = [User::firstWhere('username', 'dirigente'), User::firstWhere('username', 'vicedirigente')];
        $cf = CodiceFiscale::calcola('Prova', 'Ugo', 'M', '1970-01-01', 'H501');
        $this->come('segreteria');
        $this->get("/anagrafica/personale/{$capo->id}", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertDontSee('data-anagrafica-modulo', false);
        $this->putJson("/anagrafica/personale/{$capo->id}", $this->dati($capo))->assertForbidden();
        $d = $vice->docente;
        $this->putJson("/anagrafica/docente/{$d->id}", $this->dati($d, ['codice_fiscale' => $cf]))->assertJsonValidationErrors('codice_fiscale');
        $this->putJson("/anagrafica/docente/{$d->id}", $this->dati($d, ['cellulare' => '333']))->assertOk();
        $this->come('dirigente');
        $this->putJson("/anagrafica/docente/{$d->id}", $this->dati($d, ['codice_fiscale' => $cf]))->assertOk();
        $this->assertSame($cf, $vice->fresh()->codice_fiscale);
    }

    public function test_importazione_completa_chi_non_ha_il_codice(): void
    {
        $a = Alunno::find(1);
        $cf = CodiceFiscale::calcola($a->cognome, $a->nome, 'M', $a->data_nascita, 'H501');
        $a->forceFill(['codice_fiscale' => null])->saveQuietly();
        $a->user->forceFill(['codice_fiscale' => null])->saveQuietly();
        $quanti = Alunno::count();
        $csv = "Cognome;Nome;CF\n{$a->cognome};{$a->nome};$cf\nAltra;Persona;\n";
        $this->come('segreteria');
        $this->post('/importazione/alunni', ['file' => UploadedFile::fake()->createWithContent('a.csv', $csv)])->assertOk()->assertSee('Codice fiscale mancante');
        $this->post('/importazione/alunni/conferma')->assertSessionHas('ok', 'Importazione completata: 0 creati, 1 aggiornati, 1 scartati.');
        $this->assertSame([$cf, $quanti], [$a->fresh()->codice_fiscale, Alunno::count()]);
        $this->assertSame(0, array_sum(array_map(fn ($t) => SchedePersone::senzaCodice($t)->count(), array_keys(SchedePersone::TIPI))));
    }

    /** Vicedirigente senza codice in anagrafica e un file con il codice di un'altra persona nata lo stesso giorno. */
    public function test_un_file_non_mette_il_codice_di_un_altro_a_chi_ne_e_privo(): void
    {
        $vice = User::firstWhere('username', 'vicedirigente');
        $docente = User::firstWhere('username', 'docente.arte');
        $altro = CodiceFiscale::calcola('Inventato', 'Ugo', 'M', '1970-01-01', 'F205');
        $righe = "Cognome;Nome;CF\n";
        foreach ([$vice, $docente] as $u) {
            $u->docente->forceFill(['codice_fiscale' => null, 'data_nascita' => '1970-01-01'])->saveQuietly();
            $u->forceFill(['codice_fiscale' => null])->saveQuietly();
        }
        $importa = function (string $riga) use ($righe) {
            $r = $this->post('/importazione/docenti', ['file' => UploadedFile::fake()->createWithContent('d.csv', $righe.$riga."\n")])->assertOk();
            $this->post('/importazione/docenti/conferma');

            return $r;
        };
        $d = $docente->docente;
        $suo = CodiceFiscale::calcola($d->cognome, $d->nome, 'M', '1970-01-01', 'H501');
        $this->come('segreteria');
        $importa("{$vice->docente->cognome};{$vice->docente->nome};$altro")->assertSee('Fa parte della dirigenza');
        $importa("{$d->cognome};{$d->nome};$altro")->assertSee('non corrisponde a cognome e nome');
        $this->assertTrue(app(OpenId::class)->perCodiceFiscale($altro)->isEmpty());
        // Un'utenza che ha già un codice non lo cambia per un file.
        $docente->forceFill(['codice_fiscale' => CodiceFiscale::calcola($d->cognome, $d->nome, 'M', '1970-01-01', 'F205')])->saveQuietly();
        $importa("{$d->cognome};{$d->nome};$suo")->assertSee('ha già un altro codice fiscale');
        $docente->forceFill(['codice_fiscale' => null])->saveQuietly();
        $importa("{$d->cognome};{$d->nome};$suo");
        $this->assertSame([$suo, $suo], [$d->fresh()->codice_fiscale, $docente->fresh()->codice_fiscale]);
        $this->assertDatabaseHas('avvisi', ['user_id' => $docente->id, 'titolo' => 'Il tuo codice fiscale è stato aggiunto']);
        // Una persona nuova con un codice che non torna si crea, ma l'anteprima lo segnala.
        $importa("Nuovissima;Persona;$altro")->assertSee('Da controllare');
    }

    public function test_senza_codice_valido_il_registro_non_si_usa(): void
    {
        foreach ([null, 'RSSMRA80A01H501X'] as $manca) {
            $u = User::firstWhere('username', 'studente1');
            $a = $u->alunno;
            $u->forceFill(['codice_fiscale' => $manca])->saveQuietly();
            $a->forceFill(['codice_fiscale' => $manca])->saveQuietly();
            $this->assertTrue(SchedePersone::senzaCodice('studente')->whereKey($a->id)->exists());
            $this->come('studente1');
            foreach (['/', '/voti', '/profilo'] as $url) {
                $this->get($url)->assertRedirect('/profilo/codice-fiscale');
            }
            // L'interessato non può scriverlo da solo: lo fa la segreteria.
            $buono = CodiceFiscale::calcola($a->cognome, $a->nome, 'M', $a->data_nascita, 'H501');
            $this->get('/profilo/codice-fiscale')->assertOk()->assertSee('Rivolgiti alla segreteria')->assertDontSee('name="codice_fiscale"', false);
            $this->post('/profilo/codice-fiscale', ['codice_fiscale' => $buono])->assertForbidden();
            $this->come('segreteria');
            $this->putJson("/anagrafica/studente/{$a->id}", $this->dati($a, ['codice_fiscale' => $buono]))->assertOk();
            $this->come('studente1');
            $this->get('/')->assertOk();
            $this->get('/profilo/codice-fiscale')->assertRedirect('/');
        }
        // Per i vicedirigenti lo scrive la segreteria finché manca, ma non quello di un altro né il proprio.
        $vice = User::firstWhere('username', 'vicedirigente');
        $vice->forceFill(['codice_fiscale' => null])->saveQuietly();
        $vice->docente->forceFill(['codice_fiscale' => null])->saveQuietly();
        $this->come('vicedirigente');
        $this->get('/profilo/codice-fiscale')->assertOk()->assertSee('Rivolgiti alla segreteria');
        $this->post('/profilo/codice-fiscale', ['codice_fiscale' => 'RSSMRA80A01H501U'])->assertForbidden();
        $d = $vice->docente->fresh();
        $segreteria = $this->come('segreteria');
        $nato = $d->data_nascita ?? '1970-01-01';
        $suo = CodiceFiscale::calcola($d->cognome, $d->nome, $d->sesso ?? 'M', $nato, 'H501');
        foreach ([$segreteria->fiscale(), CodiceFiscale::calcola('Inventato', 'Ugo', 'M', $nato, 'H501')] as $no) {
            $this->putJson("/anagrafica/docente/{$d->id}", $this->dati($d, ['codice_fiscale' => $no]))->assertJsonValidationErrors('codice_fiscale');
        }
        $this->putJson("/anagrafica/docente/{$d->id}", $this->dati($d, ['codice_fiscale' => $suo]))->assertOk();
        $this->assertSame($suo, $vice->fresh()->codice_fiscale);
        $this->putJson("/anagrafica/docente/{$d->id}", $this->dati($d->fresh(), ['codice_fiscale' => CodiceFiscale::calcola($d->cognome, $d->nome, $d->sesso ?? 'M', $nato, 'F205')]))->assertJsonValidationErrors('codice_fiscale');
        // Il dirigente non ha nessuno sopra di sé: può scrivere il proprio.
        $capo = User::firstWhere('username', 'dirigente');
        $capo->forceFill(['codice_fiscale' => null])->saveQuietly();
        $this->come('dirigente');
        $this->get('/')->assertRedirect('/profilo/codice-fiscale');
        $this->post('/profilo/codice-fiscale', ['codice_fiscale' => CodiceFiscale::calcola('Altro', 'Nome', 'M', '1970-01-01', 'H501')])->assertSessionHasNoErrors();
        $this->get('/')->assertOk();
    }
}
