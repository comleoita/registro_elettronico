<?php

namespace Tests\Feature;

use App\Models\Allegato;
use App\Models\Alunno;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\User;
use App\Services\DestinatariCircolare;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CircolariTest extends TestCase
{
    private function invia(array $destinatari, array $altro = [])
    {
        return $this->post('/circolari', $altro + ['tipo' => 'circolare', 'titolo' => 'Oggetto', 'testo' => 'Testo', 'azione' => 'pubblica', 'destinatari' => $destinatari]);
    }

    private function utenti(string $gruppo, ?int $id = null): array
    {
        return app(DestinatariCircolare::class)->utenti([(object) ['gruppo' => $gruppo, 'riferimento_id' => $id]])->sort()->values()->all();
    }

    public function test_gruppi_di_destinatari(): void
    {
        $terza = Classe::firstWhere('anno', 3);
        $username = fn (array $ids) => User::whereIn('id', $ids)->pluck('username')->all();
        $this->assertCount(User::count(), $this->utenti('tutti'));
        $this->assertCount(14, $this->utenti('docenti'));
        $this->assertSame(['docente.supplente'], $username($this->utenti('docenti_determinato')));
        $this->assertEqualsCanonicalizing(['docente.italiano', 'docente.matematica', 'docente.lettere'], $username($this->utenti('coordinatori')));
        $this->assertEqualsCanonicalizing(['dsga', 'segreteria'], $username($this->utenti('ata')));
        $this->assertCount(44, $this->utenti('studenti'));
        $this->assertCount(44, $this->utenti('genitori'));
        $this->assertCount(12, $this->utenti('classe_studenti', $terza->id));
        $this->assertContains('genitore1', $username($this->utenti('classe_genitori', $terza->id)));
        $this->assertContains('docente.supplente', $username($this->utenti('classe_docenti', $terza->id)));
        $this->assertNotContains('docente.supplente', $username($this->utenti('classe_docenti', Classe::firstWhere('anno', 1)->id)));
        $this->assertSame(['studente5'], $username($this->utenti('alunno', 5)));
        $this->assertSame(['genitore5'], $username($this->utenti('alunno_genitori', 5)));
        $this->assertSame(['docente.arte'], $username($this->utenti('docente', Docente::firstWhere('cognome', 'Donati')->id)));
    }

    public function test_numerazione_progressiva_senza_buchi(): void
    {
        $this->come('segreteria');
        $this->invia(['ata'], ['azione' => 'bozza']);
        $bozza = Circolare::latest('id')->first();
        $this->assertNull($bozza->numero);
        $this->invia(['ata']);
        $this->assertSame(3, Circolare::latest('id')->first()->numero);
        $this->post("/circolari/{$bozza->id}/pubblica");
        $this->assertSame(4, $bozza->fresh()->numero);
        $this->invia(['ata'], ['tipo' => 'comunicazione']);
        $this->assertSame(1, Circolare::latest('id')->first()->numero);
        $this->delete("/circolari/{$bozza->id}")->assertSessionHasErrors('motivo');
        $this->get("/circolari/{$bozza->id}/modifica")->assertStatus(422);
    }

    public function test_visibile_solo_ai_destinatari_con_presa_visione(): void
    {
        $this->come('dirigente');
        $this->invia(['alunno:1', 'alunno_genitori:1'], ['richiede_adesione' => 1]);
        $c = Circolare::latest('id')->first();
        $this->come('studente2');
        $this->get("/circolari/{$c->id}")->assertForbidden();
        $this->get("/circolari/{$c->id}/pdf")->assertForbidden();
        $this->post("/circolari/{$c->id}/risposta", ['adesione' => 1])->assertForbidden();
        $this->come('genitore1');
        $this->get("/circolari/{$c->id}")->assertOk()->assertSee('Aderisco');
        $this->post("/circolari/{$c->id}/risposta", ['adesione' => 0]);
        $riga = $c->destinatari()->where('username', 'genitore1')->first()->pivot;
        $this->assertNotNull($riga->letta_il);
        $this->assertEquals(0, $riga->adesione);
        $this->come('dirigente');
        foreach (['csv', 'xlsx', 'pdf'] as $f) {
            $this->get("/circolari/{$c->id}/prese-visione/$f")->assertOk();
        }
        $this->get("/circolari/{$c->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_il_docente_comunica_solo_alle_sue_classi(): void
    {
        $terza = Classe::firstWhere('anno', 3)->id;
        $prima = Classe::firstWhere('anno', 1)->id;
        $this->come('docente.supplente');
        $com = ['tipo' => 'comunicazione'];
        $this->invia(["classe_genitori:$terza"], $com)->assertSessionHasNoErrors();
        $this->invia(["classe_genitori:$prima"], $com)->assertSessionHasErrors('destinatari');
        $this->invia(['tutti'], $com)->assertSessionHasErrors('destinatari');
        $this->invia(['alunno:1'], $com)->assertSessionHasErrors('destinatari');
        $this->invia(["classe_genitori:$terza"])->assertSessionHasErrors('tipo');
        $this->invia(['classe_genitori'], $com)->assertSessionHasErrors('destinatari');
    }

    public function test_allegati_protetti(): void
    {
        Storage::fake();
        $this->come('dirigente');
        $this->invia(['alunno:1'], ['allegati' => [UploadedFile::fake()->create('modulo.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->invia(['alunno:1'], ['allegati' => [UploadedFile::fake()->create('virus.exe', 20)]])->assertSessionHasErrors();
        $a = Allegato::first();
        $this->come('studente1');
        $this->get("/allegati/{$a->id}")->assertOk()->assertDownload('modulo.pdf');
        $this->come('studente2');
        $this->get("/allegati/{$a->id}")->assertForbidden();
        $this->assertSame(1, Alunno::find(1)->id);
    }

    public function test_eliminare_una_circolare_libera_il_numero_ma_non_il_protocollo(): void
    {
        $this->come('segreteria');
        Storage::fake();
        $this->invia(['ata'], ['titolo' => 'Sbagliata']);
        $c = Circolare::latest('id')->first();
        $r = $c->protocolli()->first();
        $this->assertNotNull($r);
        $this->invia(['ata'], ['titolo' => 'Successiva']);
        $this->assertSame($c->numero + 1, Circolare::latest('id')->first()->numero);

        $this->come('docente.italiano');
        $this->delete("/circolari/{$c->id}", ['motivo' => 'x'])->assertForbidden();
        $this->come('segreteria');
        $this->get("/circolari/{$c->id}")->assertOk()->assertSee('elimina-circolare');
        $this->delete("/circolari/{$c->id}", ['motivo' => 'Data errata', 'avvisa' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->get("/circolari/{$c->id}")->assertNotFound();
        $this->get("/circolari/{$c->id}/pdf")->assertNotFound();
        $this->get('/circolari?vista=gestite')->assertDontSee('Sbagliata');

        $r->refresh();
        $this->assertNotNull($r->annullata_il);
        $this->assertStringContainsString("Circolare n. {$c->numero} eliminata: Data errata", $r->annullamento_motivo);
        $this->get(route('protocollo.show', $r))->assertOk()->assertSee('Data errata');
        $this->assertDatabaseHas('avvisi', ['user_id' => auth()->id(), 'titolo' => "Circolare n. {$c->numero} eliminata"]);

        // La prossima prende il numero libero, poi si riprende la sequenza; il protocollo invece va avanti.
        $this->invia(['ata'], ['titolo' => 'Corretta']);
        $nuova = Circolare::latest('id')->first();
        $this->assertSame($c->numero, $nuova->numero);
        $this->assertGreaterThan($r->numero, $nuova->protocolli()->first()->numero);
        $this->invia(['ata']);
        $this->assertSame($c->numero + 2, Circolare::latest('id')->first()->numero);
    }
}
