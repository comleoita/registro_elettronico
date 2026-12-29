<?php

namespace Tests\Feature;

use App\Models\Sito\File;
use App\Models\Sito\Impaginato;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoGioco;
use App\Models\User;
use App\Services\ArchivioSito;
use App\Services\Giornalino\Gioco;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GiochiTest extends TestCase
{
    private Minisito $m;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->come('vicedirigente');
        $this->m = $this->minisito('La Campanella', 'giornalino');
    }

    private function minisito(string $nome, string $tema): Minisito
    {
        $this->post('/gestione-minisiti', ['nome' => $nome, 'tema' => $tema])->assertSessionHasNoErrors();
        $m = Minisito::firstWhere('nome', $nome);
        $m->update(['stato' => 'pubblicato']);

        return $m;
    }

    private function url(string $p = '', ?Minisito $m = null): string
    {
        return '/gestione-minisiti/'.($m ?? $this->m)->id."/giochi$p";
    }

    private function foto(?Minisito $m = null): File
    {
        return app(ArchivioSito::class)->salva(UploadedFile::fake()->image('foto.jpg', 600, 400), ['minisito_id' => ($m ?? $this->m)->id]);
    }

    /** Dati completi per ogni tipo di gioco. */
    private function dati(string $tipo): array
    {
        $righe = [['p' => 'scuola', 'd' => 'Ci si va ogni giorno'], ['p' => 'sola', 'd' => 'Senza compagnia'], ['p' => 'cola', 'd' => 'Bibita'], ['p' => 'suola', 'd' => 'Sotto la scarpa']];
        $d = match ($tipo) {
            'quiz' => ['domande' => [['testo' => 'Quanto fa 2 + 2?', 'risposte' => [['t' => '3'], ['t' => '4', 'v' => 1]]]]],
            'nascosta' => ['parola' => 'classe'],
            'differenze' => ['file' => $this->foto()->id, 'file2' => $this->foto()->id, 'punti' => [['x' => 50, 'y' => 50, 'r' => 6]]],
            'sudoku', 'crucinumero' => [],
            default => ['righe' => $righe],
        };
        if (in_array($tipo, ['cruciverba', 'parole', 'sudoku', 'alveare', 'crucinumero'], true)) {
            $d['schema'] = Gioco::genera($tipo, Gioco::pulisci($tipo, $d, $this->m))['schema'];
        }

        return $d;
    }

    private function gioco(string $tipo = 'nascosta', string $titolo = 'Gioco di prova', string $stato = 'pubblicato'): MinisitoGioco
    {
        $this->post($this->url(), ['titolo' => $titolo, 'tipo' => $tipo])->assertSessionHasNoErrors()->assertRedirect();
        $g = MinisitoGioco::latest('id')->first();
        $this->salva($g, $this->dati($tipo))->assertOk()->assertJson(['manca' => null]);
        if ($stato === 'pubblicato') {
            $this->post($this->url("/{$g->id}/stato"), ['stato' => 'pubblicato'])->assertSessionHasNoErrors();
        }

        return $g->fresh();
    }

    private function salva(MinisitoGioco $g, array $dati, array $altro = [])
    {
        return $this->putJson($this->url("/{$g->id}"), $altro + ['titolo' => $g->titolo, 'istruzioni' => null, 'copertina_id' => null, 'versione' => $g->fresh()->versione, 'dati' => $dati]);
    }

    public function test_ogni_tipo_si_crea_si_pubblica_si_gioca_e_si_stampa(): void
    {
        foreach (array_keys(Gioco::TIPI) as $tipo) {
            $g = $this->gioco($tipo, "Gioco $tipo");
            $this->get($this->url("/{$g->id}"))->assertOk()->assertSee('id="crea-gioco"', false);
            $pdf = $this->get($this->url("/{$g->id}/pdf"))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
            $this->assertStringStartsWith('%PDF', $pdf, $tipo);
            $this->get("/minisiti/la-campanella/giochi/{$g->slug}")->assertOk()->assertSee("Gioco $tipo")->assertSee('data-gioco', false);
        }
        $this->get($this->url())->assertOk()->assertSee('Gioco alveare');
        $this->get('/minisiti/la-campanella/giochi')->assertOk()->assertSee('Gioco crucinumero');
        $this->get('/minisiti/la-campanella')->assertOk()->assertSee('Tutti i giochi');
    }

    public function test_il_visitatore_gioca_senza_accesso_e_non_vede_le_bozze(): void
    {
        $g = $this->gioco();
        $b = $this->gioco('nascosta', 'Ancora in bozza', 'bozza');
        $f = $this->gioco('nascosta', 'Esce domani', 'bozza');
        $this->post($this->url("/{$f->id}/stato"), ['stato' => 'pubblicato', 'dal' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        auth()->logout();
        $this->flushSession();
        $this->get("/minisiti/la-campanella/giochi/{$g->slug}")->assertOk();
        $this->get('/minisiti/la-campanella/giochi')->assertOk()->assertSee('Gioco di prova')->assertDontSee('Ancora in bozza')->assertDontSee('Esce domani');
        $this->get("/minisiti/la-campanella/giochi/{$b->slug}")->assertNotFound();
        $this->get("/minisiti/la-campanella/giochi/{$f->slug}")->assertNotFound();
        $this->travel(2)->days();
        $this->get("/minisiti/la-campanella/giochi/{$f->slug}")->assertOk();
        $this->get($this->url())->assertRedirect();
    }

    public function test_permessi_di_redattori_ed_estranei(): void
    {
        $g = $this->gioco();
        $u = User::firstWhere('ruolo', 'studente');
        $io = function () use ($u): void {
            $this->actingAs(User::find($u->id));
        };
        $io();
        $this->get($this->url())->assertForbidden();
        $this->post($this->url(), ['titolo' => 'X', 'tipo' => 'quiz'])->assertForbidden();
        $this->postJson($this->url('/genera'), ['tipo' => 'sudoku'])->assertForbidden();
        $this->m->persone()->create(['user_id' => $u->id, 'ruolo' => 'redattore']);
        $io();
        $this->get($this->url())->assertOk();
        // Scrive le sue bozze, ma non pubblica e non tocca quello che è in linea.
        $b = $this->gioco('nascosta', 'Del redattore', 'bozza');
        $this->post($this->url("/{$b->id}/stato"), ['stato' => 'pubblicato'])->assertForbidden();
        $this->salva($g, $this->dati('nascosta'))->assertForbidden();
        $this->get($this->url("/{$g->id}"))->assertForbidden();
        $this->delete($this->url("/{$g->id}"))->assertForbidden();
        $this->delete($this->url("/{$b->id}"))->assertRedirect();
        $this->assertModelMissing($b);
    }

    public function test_un_gioco_di_un_altro_minisito_non_si_apre(): void
    {
        $g = $this->gioco();
        $altro = $this->minisito('Erasmus di prova', 'standard');
        $this->get($this->url("/{$g->id}", $altro))->assertNotFound();
        $this->get($this->url("/{$g->id}/pdf", $altro))->assertNotFound();
        $this->delete($this->url("/{$g->id}", $altro))->assertNotFound();
        $this->get("/minisiti/{$altro->slug}/giochi/{$g->slug}")->assertNotFound();
        // I giochi ci sono anche senza il tema Giornalino.
        $this->get($this->url('', $altro))->assertOk();
        $this->get("/minisiti/{$altro->slug}/giochi")->assertOk();
    }

    public function test_incompleti_conflitti_e_giochi_in_linea(): void
    {
        $this->post($this->url(), ['titolo' => 'Vuoto', 'tipo' => 'quiz']);
        $g = MinisitoGioco::latest('id')->first();
        $this->post($this->url("/{$g->id}/stato"), ['stato' => 'pubblicato'])->assertSessionHasErrors('gioco');
        $this->assertSame('bozza', $g->fresh()->stato);
        $v = $g->versione;
        $this->salva($g, $this->dati('quiz'))->assertOk()->assertJson(['versione' => $v + 1]);
        $this->salva($g, $this->dati('quiz'), ['versione' => $v])->assertStatus(409);
        $this->post($this->url("/{$g->id}/stato"), ['stato' => 'pubblicato'])->assertSessionHasNoErrors();
        $this->salva($g, ['domande' => []])->assertStatus(422);
        $this->assertCount(1, $g->fresh()->dati['domande']);
        $this->post($this->url("/{$g->id}/duplica"))->assertRedirect();
        $this->assertDatabaseHas('minisito_giochi', ['titolo' => 'Vuoto (copia)', 'stato' => 'bozza']);
    }

    public function test_i_dati_si_ripuliscono_e_le_foto_sono_del_minisito(): void
    {
        $altra = $this->foto($this->minisito('Biblioteca', 'standard'));
        $mia = $this->foto();
        $d = Gioco::pulisci('quiz', ['inventato' => 1, 'secondi' => 99999, 'colore' => 'red;}', 'domande' => [
            ['testo' => '</script><script>alert(1)</script>', 'file' => $altra->id, 'risposte' => [['t' => 'a', 'v' => 1], ['t' => 'b']]],
            ['testo' => 'Seconda', 'file' => $mia->id, 'risposte' => [['t' => 'a', 'v' => 1], ['t' => 'b']]],
        ]], $this->m);
        $this->assertArrayNotHasKey('inventato', $d);
        $this->assertLessThanOrEqual(300, $d['secondi']);
        $this->assertNotSame('red;}', $d['colore'] ?? null);
        $this->assertEmpty($d['domande'][0]['file']);
        $this->assertSame($mia->id, $d['domande'][1]['file']);

        $this->post($this->url(), ['titolo' => 'Scritte strane', 'tipo' => 'quiz']);
        $g = MinisitoGioco::latest('id')->first();
        $this->salva($g, $d, ['copertina_id' => $altra->id])->assertStatus(422);
        $this->salva($g, $d)->assertOk();
        $this->post($this->url("/{$g->id}/stato"), ['stato' => 'pubblicato'])->assertSessionHasNoErrors();
        $this->get("/minisiti/la-campanella/giochi/{$g->slug}")->assertOk()->assertDontSee('<script>alert(1)', false);
        $this->get($this->url("/{$g->id}"))->assertOk()->assertDontSee('<script>alert(1)', false);
    }

    public function test_la_foto_di_un_gioco_si_vede_solo_se_e_in_linea(): void
    {
        $g = $this->gioco('differenze', 'Differenze', 'bozza');
        $f = File::find($g->dati['file']);
        $esci = function (): void {
            auth()->logout();
            $this->flushSession();
        };
        $esci();
        $this->get($f->indirizzo)->assertNotFound();
        $this->come('vicedirigente');
        $this->post($this->url("/{$g->id}/stato"), ['stato' => 'pubblicato'])->assertSessionHasNoErrors();
        $esci();
        $this->get($f->indirizzo)->assertOk();
    }

    public function test_gli_schemi_generati_hanno_una_sola_soluzione_possibile_e_rispettano_le_opzioni(): void
    {
        $s = $this->postJson($this->url('/genera'), ['tipo' => 'sudoku', 'lato' => '6', 'livello' => 'medio'])->assertOk()->json('schema');
        $this->assertSame(36, strlen($s['g']));
        foreach (str_split($s['g']) as $i => $c) {
            $this->assertTrue($c === '.' || $c === $s['s'][$i]);
        }
        $c = $this->postJson($this->url('/genera'), ['tipo' => 'crucinumero', 'operazioni' => '+-'])->assertOk()->json('schema');
        $n = $c['n'];
        sort($n);
        $this->assertSame(range(1, 9), $n);
        $this->postJson($this->url('/genera'), ['tipo' => 'cruciverba', 'righe' => []])->assertStatus(422);
        $this->postJson($this->url('/genera'), ['tipo' => 'quiz'])->assertStatus(422);
    }

    public function test_il_gioco_entra_nel_numero_in_pdf_con_la_soluzione(): void
    {
        $g = $this->gioco('quiz', 'Quiz da stampare');
        $c = $this->gioco('cruciverba', 'Incroci');
        $base = "/gestione-minisiti/{$this->m->id}/impaginatore";
        $this->post($base, ['titolo' => 'Numero 1', 'data' => '2026-12-29', 'formato' => 'a4', 'articoli' => []])->assertRedirect();
        $i = Impaginato::latest('id')->first();
        $this->getJson("$base/giochi")->assertOk()->assertJsonFragment(['titolo' => 'Quiz da stampare']);
        $blocchi = [];
        foreach ([$g, $c] as $n => $x) {
            $b = $this->getJson("$base/giochi?id={$x->id}")->assertOk()->json();
            $blocchi[] = $b + ['id' => "g$n", 'x' => 12, 'y' => 20 + 130 * $n, 'w' => 180, 'h' => 120];
        }
        $blocchi[] = ['id' => 's', 'tipo' => 'soluzioni', 'titolo' => 'Soluzioni', 'x' => 12, 'y' => 270, 'w' => 180, 'h' => 20];
        $this->putJson("$base/{$i->id}", ['titolo' => 'Numero 1', 'data' => null, 'versione' => $i->versione, 'documento' => ['pagine' => [['id' => 'p1', 'fisse' => true, 'blocchi' => $blocchi]]]])->assertOk();
        $tipi = array_column($i->fresh()->documento['pagine'][0]['blocchi'], 'tipo');
        $this->assertContains('gioco', $tipi);
        $this->assertContains('cruciverba', $tipi);
        $this->get("$base/{$i->id}/pdf")->assertOk();
        // Un gioco di un altro minisito non si può prendere.
        $altro = $this->minisito('Secondo giornalino', 'giornalino');
        $this->getJson("/gestione-minisiti/{$altro->id}/impaginatore/giochi?id={$g->id}")->assertNotFound();
    }
}
