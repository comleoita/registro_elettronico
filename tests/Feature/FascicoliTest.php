<?php

namespace Tests\Feature;

use App\Models\Allegato;
use App\Models\Cattedra;
use App\Models\DocumentoAlunno;
use App\Models\Incarico;
use App\Models\LogAttivita;
use App\Services\ArchivioRiservato;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FascicoliTest extends TestCase
{
    private const TESTO = 'Contenuto sanitario riservato';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function carica(string $utente, array $dati = [], int $alunno = 1): Allegato
    {
        $this->come($utente);
        $this->post("/studenti/$alunno/documenti", $dati + ['tipo' => 'PDP', 'titolo' => 'Piano dislessia', 'allegati' => [UploadedFile::fake()->createWithContent('pdp.txt', self::TESTO)]])->assertSessionHasNoErrors();

        return Allegato::latest('id')->firstOrFail();
    }

    public function test_file_cifrato_e_letture_registrate(): void
    {
        $f = $this->carica('dirigente');
        $this->assertTrue($f->fresh()->cifrato);
        $this->assertStringStartsWith('riservati/', $f->percorso);
        $this->assertStringNotContainsString('sanitario', Storage::get($f->percorso));
        $this->assertFalse(Storage::disk('public')->exists($f->percorso));
        $prima = LogAttivita::where('azione', 'lettura')->count();
        $r = $this->get("/allegati/{$f->id}")->assertOk()->assertDownload('pdp.txt');
        $this->assertSame(self::TESTO, $r->streamedContent());
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertSame($prima + 1, LogAttivita::where('azione', 'lettura')->count());
        $log = LogAttivita::latest('id')->limit(10)->get()->toJson();
        $this->assertStringNotContainsString('dislessia', $log);
        $this->assertStringNotContainsString('PDP', $log);
    }

    public function test_chi_legge_i_documenti_riservati(): void
    {
        // La segreteria deposita ma non rilegge, nemmeno ciò che ha caricato.
        $f = $this->carica('segreteria', ['riservato' => 0]);
        $doc = $f->allegabile;
        $this->assertTrue($doc->riservato, 'un PDP resta sempre riservato');
        Cattedra::whereHas('docente.user', fn ($q) => $q->whereIn('username', ['docente.motoria', 'docente.arte']))->where('classe_id', 1)->delete();
        // docente.motoria non insegna più nella classe ma è responsabile BES.
        foreach (['segreteria' => 403, 'docente.arte' => 403, 'genitore1' => 403, 'studente1' => 403, 'docente.motoria' => 200, 'docente.matematica' => 200, 'dirigente' => 200, 'vicedirigente' => 200] as $u => $stato) {
            $this->come($u);
            $this->assertSame($stato, $this->get("/allegati/{$f->id}")->getStatusCode(), $u);
        }
        $this->come('segreteria');
        $this->get('/studenti/1')->assertOk()->assertDontSee('Piano dislessia');
        $this->delete("/studenti/1/documenti/{$doc->id}")->assertForbidden();
        $doc->update(['visibile_famiglia' => true]);
        $this->come('genitore1');
        $this->get("/allegati/{$f->id}")->assertOk();
        $this->come('genitore2');
        $this->get("/allegati/{$f->id}")->assertForbidden();
        $this->come('docente.matematica');
        $this->delete("/studenti/1/documenti/{$doc->id}")->assertForbidden();
    }

    public function test_documento_non_riservato(): void
    {
        $f = $this->carica('dirigente', ['tipo' => 'altro', 'titolo' => 'Liberatoria foto', 'riservato' => 0]);
        $this->come('segreteria');
        $this->get("/allegati/{$f->id}")->assertOk();
        $this->get('/studenti/1')->assertSee('Liberatoria foto');
    }

    public function test_responsabile_bes_ha_solo_i_permessi_necessari(): void
    {
        Cattedra::whereHas('docente.user', fn ($q) => $q->where('username', 'docente.motoria'))->where('classe_id', 1)->delete();
        $f = $this->carica('docente.motoria');
        $doc = $f->allegabile;
        $this->get('/documenti/fascicoli')->assertOk();
        $this->get('/documenti/fascicoli?mancanti=1&q=a&classe=1')->assertOk();
        $this->get('/documenti/fascicoli/1')->assertOk()->assertSee('Piano dislessia');
        $this->put("/documenti/fascicoli/1/{$doc->id}", ['titolo' => 'Nuovo titolo', 'visibile_famiglia' => 1])->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertTrue($doc->riservato && $doc->visibile_famiglia && $doc->titolo === 'Nuovo titolo');
        $this->put("/documenti/fascicoli/2/{$doc->id}", ['titolo' => 'x'])->assertNotFound();
        // Nessun accesso a voti, osservazioni, anagrafica o incarichi della classe in cui non insegna.
        foreach (['studenti/1', 'studenti/1/edit', 'voti/classe/1', 'osservazioni/riepilogo/1', 'incarichi', 'documenti/quadro'] as $url) {
            $this->get("/$url")->assertForbidden();
        }
        $this->delete("/studenti/1/documenti/{$doc->id}")->assertSessionHasNoErrors();
        $this->assertFalse(Storage::exists($f->percorso));
        // Finito l'incarico finiscono i permessi.
        Incarico::where('tipo', 'responsabile_bes')->update(['al' => '2026-12-09']);
        $this->get('/documenti/fascicoli')->assertForbidden();
        $this->post('/studenti/1/documenti', ['tipo' => 'PDP', 'titolo' => 'x'])->assertForbidden();
        $this->come('docente.arte');
        $this->get('/documenti/fascicoli/1')->assertForbidden();
    }

    public function test_i_file_gia_caricati_si_cifrano_senza_perdite(): void
    {
        $doc = DocumentoAlunno::create(['alunno_id' => 1, 'tipo' => 'PEI', 'titolo' => 'Vecchio', 'autore_id' => 1]);
        Storage::put('allegati/2025/vecchio.pdf', self::TESTO);
        $a = $doc->allegati()->create(['nome' => 'vecchio.pdf', 'percorso' => 'allegati/2025/vecchio.pdf', 'mime' => 'application/pdf', 'dimensione' => 10]);
        $manca = $doc->allegati()->create(['nome' => 'perso.pdf', 'percorso' => 'allegati/2025/perso.pdf', 'mime' => 'application/pdf', 'dimensione' => 10]);
        // Anche prima della conversione il file resta leggibile a chi può.
        $this->come('dirigente');
        $this->assertSame(self::TESTO, $this->get("/allegati/{$a->id}")->streamedContent());
        [$fatti, $falliti] = app(ArchivioRiservato::class)->cifraTutti();
        $this->assertSame([1, [$manca->id]], [$fatti, $falliti]);
        $a->refresh();
        $this->assertTrue($a->cifrato);
        $this->assertFalse(Storage::exists('allegati/2025/vecchio.pdf'));
        $this->assertStringNotContainsString('sanitario', Storage::get($a->percorso));
        $this->assertSame(self::TESTO, $this->get("/allegati/{$a->id}")->streamedContent());
        $this->assertSame([0, [$manca->id]], app(ArchivioRiservato::class)->cifraTutti(), 'si può ripetere senza danni');
        $this->get("/allegati/{$manca->id}")->assertStatus(500);
    }
}
