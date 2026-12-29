<?php

namespace Tests\Feature;

use App\Models\Sito\File;
use App\Models\Sito\Impaginato;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Models\User;
use App\Services\ArchivioSito;
use App\Services\Giornalino\Compositore;
use App\Services\Giornalino\Documento;
use App\Services\Giornalino\Giochi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImpaginatoreTest extends TestCase
{
    private Minisito $g;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->come('vicedirigente');
        $this->post('/gestione-minisiti', ['nome' => 'La Campanella', 'tema' => 'giornalino'])->assertSessionHasNoErrors();
        $this->g = Minisito::firstWhere('slug', 'la-campanella');
        $this->g->update(['stato' => 'pubblicato']);
    }

    private function url(string $p = ''): string
    {
        return "/gestione-minisiti/{$this->g->id}/impaginatore$p";
    }

    private function articolo(string $titolo, int $parole = 60, array $altro = []): MinisitoContenuto
    {
        return $this->g->contenuti()->create($altro + ['tipo' => 'notizia', 'titolo' => $titolo, 'testo' => '<h2>Titoletto</h2><p>'.implode(' ', array_map(fn ($n) => "parola$n", range(1, $parole))).'</p>', 'stato' => 'pubblicato']);
    }

    private function foto(?Minisito $m = null): File
    {
        return app(ArchivioSito::class)->salva(UploadedFile::fake()->image('foto.jpg', 600, 400), ['minisito_id' => ($m ?? $this->g)->id]);
    }

    private function numero(array $articoli = []): Impaginato
    {
        $this->post($this->url(), ['titolo' => 'Numero 1', 'data' => '2026-12-29', 'formato' => 'a4', 'articoli' => array_map(fn ($a) => $a->id, $articoli)])->assertSessionHasNoErrors()->assertRedirect();

        return Impaginato::latest('id')->first();
    }

    private function salva(Impaginato $i, array $blocchi, array $altro = [])
    {
        return $this->putJson($this->url("/{$i->id}"), $altro + ['titolo' => $i->titolo, 'data' => null, 'versione' => $i->fresh()->versione, 'documento' => ['pagine' => [['id' => 'p1', 'fisse' => true, 'blocchi' => $blocchi]]]]);
    }

    public function test_entra_solo_chi_amministra_il_minisito_e_solo_col_tema_giornalino(): void
    {
        $i = $this->numero();
        $this->get($this->url("/{$i->id}"))->assertOk()->assertSee('id="impaginatore"', false);
        $u = User::firstWhere('ruolo', 'studente');
        $p = $this->g->persone()->create(['user_id' => $u->id, 'ruolo' => 'redattore']);
        $prova = function (int $atteso) use ($u, $i): void {
            $this->actingAs(User::find($u->id));
            $this->get($this->url())->assertStatus($atteso);
            $this->get($this->url("/{$i->id}"))->assertStatus($atteso);
            $this->get($this->url("/{$i->id}/pdf"))->assertStatus($atteso);
            $this->getJson($this->url('/articoli'))->assertStatus($atteso);
        };
        $prova(403);
        $this->postJson($this->url("/{$i->id}/pubblica"))->assertForbidden();
        $this->salva($i, [])->assertForbidden();
        $this->deleteJson($this->url("/{$i->id}"))->assertForbidden();
        $p->update(['ruolo' => 'amministratore']);
        $prova(200);
        // Il numero di un giornalino non si apre passando da un altro minisito, e senza il tema la sezione non c'è.
        $this->come('vicedirigente');
        $altro = Minisito::firstWhere('slug', 'erasmus');
        $altro->update(['tema' => 'giornalino']);
        $this->get("/gestione-minisiti/{$altro->id}/impaginatore/{$i->id}")->assertNotFound();
        $this->g->update(['tema' => 'standard']);
        $this->get($this->url("/{$i->id}"))->assertNotFound();
        $this->get("/gestione-minisiti/{$this->g->id}")->assertDontSee('>Impaginatore<', false);
    }

    public function test_impagina_gli_articoli_e_nessuna_parola_va_persa(): void
    {
        $lungo = $this->articolo('Un articolo molto lungo', 3500, ['copertina_id' => $this->foto()->id]);
        $i = $this->numero([$lungo, $this->articolo('Secondo'), $this->articolo('Terzo')]);
        $doc = $i->documento;
        $this->assertGreaterThan(2, count($doc['pagine']));
        $pagine = (new Compositore($doc, $this->g, ['titolo' => 'Numero 1']))->pagine();
        $testo = '';
        foreach ($pagine as $p) {
            foreach ($p['blocchi'] as $b) {
                $this->assertFalse($b['avanza']);
                foreach ($b['segni'] as $s) {
                    $testo .= $s[0] === 't' ? ' '.$s[3] : '';
                }
            }
        }
        preg_match_all('/\bparola(\d+)\b/', $testo, $m);
        // Tutte, una volta sola e in ordine: 3500 del lungo, poi le 60 di ciascuno degli altri.
        $this->assertSame([...range(1, 3500), ...range(1, 60), ...range(1, 60)], array_map('intval', $m[1]));
        $this->assertStringContainsString('In questo numero', $testo);

        $r = $this->get($this->url("/{$i->id}/pdf"))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertSame(count($doc['pagine']), preg_match_all('#/Type /Page\b(?!s)#', $r->getContent()));
    }

    public function test_salva_solo_cio_che_e_previsto(): void
    {
        $i = $this->numero();
        $mia = $this->foto();
        $altrui = $this->foto(Minisito::firstWhere('slug', 'erasmus'));
        $r = $this->salva($i, [
            ['id' => 'a1', 'tipo' => 'testo', 'x' => 9999, 'y' => 20, 'w' => 80, 'h' => 40, 'testo' => '<p onclick="x()">Ciao <b>mondo</b> 😀<script>alert(1)</script><img src="https://esempio.it/a.png"></p>', 'colore' => 'url(x)', 'corpo' => 'tanto'],
            ['id' => 'a1', 'tipo' => 'immagine', 'x' => 10, 'y' => 70, 'w' => 80, 'h' => 40, 'file' => $mia->id],
            ['id' => 'a3', 'tipo' => 'immagine', 'x' => 10, 'y' => 120, 'w' => 80, 'h' => 40, 'file' => $altrui->id],
            ['id' => 'a4', 'tipo' => 'sconosciuto'],
        ])->assertOk();
        $b = $i->fresh()->documento['pagine'][0]['blocchi'];
        $this->assertCount(3, $b);
        $this->assertStringNotContainsString('script', $b[0]['testo']);
        $this->assertStringNotContainsString('onclick', $b[0]['testo']);
        $this->assertStringNotContainsString('img', $b[0]['testo']);
        $this->assertSame([205, null, 10], [(int) $b[0]['x'], $b[0]['colore'], (int) $b[0]['corpo']]);
        $this->assertNotSame('a1', $b[1]['id']);
        $this->assertSame([$mia->id, null], [$b[1]['file'], $b[2]['file']]);
        $this->assertSame([(string) $mia->id], array_map('strval', array_keys($r->json('immagini'))));
        $this->assertStringContainsString('Ciao mondo', implode('', array_map(fn ($s) => $s[0] === 't' ? $s[3] : '', $r->json('pagine.0.blocchi.0.segni'))));
        // Una foto delle pagine in lavorazione non diventa pubblica e non si elimina per sbaglio.
        $this->assertFalse($this->g->fresh()->mostraFile($mia));
        $this->assertSame(['Numero 1'], $this->g->usi($mia));

        // Chi salva partendo da una versione vecchia non cancella il lavoro dell'altro.
        $this->salva($i, [], ['versione' => 1])->assertStatus(409);
        $this->assertCount(3, $i->fresh()->documento['pagine'][0]['blocchi']);
    }

    public function test_pubblica_il_numero_e_lo_sostituisce_allo_stesso_indirizzo(): void
    {
        $i = $this->numero([$this->articolo('Apertura', 80, ['copertina_id' => $this->foto()->id])]);
        $this->post($this->url("/{$i->id}/pubblica"))->assertSessionHasNoErrors()->assertRedirect($this->url());
        $c = $this->g->contenuti()->where('tipo', 'numero')->sole();
        $this->assertSame(['Numero 1', 'pubblicato'], [$c->titolo, $c->stato]);
        [$pdf, $jpg] = [File::find($c->allegato_id), File::find($c->copertina_id)];
        $this->assertSame('application/pdf', $pdf->mime);
        $this->assertTrue($jpg->immagine());
        $this->post($this->url("/{$i->id}/pubblica"))->assertSessionHasNoErrors();
        $nuovo = $this->g->contenuti()->where('tipo', 'numero')->sole();
        $this->assertSame($c->id, $nuovo->id);
        $this->assertNotSame($pdf->id, $nuovo->allegato_id);
        $this->assertNull(File::find($pdf->id));
        Storage::assertMissing($pdf->percorso);

        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->get('/minisiti/la-campanella/numeri')->assertOk()->assertSee('Numero 1');
        $this->get(File::find($nuovo->allegato_id)->indirizzo)->assertOk();

        // Eliminare l'impaginazione non toglie il numero pubblicato.
        $this->come('vicedirigente');
        $this->post($this->url("/{$i->id}/duplica"));
        $this->assertNull(Impaginato::latest('id')->first()->contenuto_id);
        $this->delete($this->url("/{$i->id}"));
        $this->assertModelMissing($i);
        $this->assertModelExists($nuovo);
    }

    public function test_giochi(): void
    {
        $righe = array_map(fn ($p) => ['p' => $p, 'd' => "Definizione di $p"], ['campanella', 'lavagna', 'quaderno', 'palestra', 'perché', 'zaino', 'matita', 'banco', 'registro']);
        $s = $this->postJson($this->url('/gioco'), ['tipo' => 'cruciverba', 'righe' => $righe])->assertOk()->json('schema');
        // Ogni casella ha una lettera sola e nessuna sequenza di lettere è estranea alle parole.
        $g = [];
        foreach ($s['parole'] as $p) {
            foreach (str_split($p['p']) as $k => $c) {
                [$x, $y] = [$p['x'] + ($p['v'] ? 0 : $k), $p['y'] + ($p['v'] ? $k : 0)];
                $this->assertSame($g[$y][$x] ?? $c, $c);
                $g[$y][$x] = $c;
            }
        }
        $lette = [];
        foreach ([0, 1] as $v) {
            for ($a = 0; $a <= 24; $a++) {
                $riga = implode('', array_map(fn ($b) => ($v ? $g[$b][$a] ?? ' ' : $g[$a][$b] ?? ' '), range(0, 24)));
                array_push($lette, ...array_filter(explode(' ', $riga), fn ($t) => strlen($t) > 1));
            }
        }
        $this->assertEqualsCanonicalizing(array_column($s['parole'], 'p'), $lette);
        $this->assertSame('PERCHE', Giochi::lettere('perché'));
        $this->assertSame($s, Giochi::schema('cruciverba', $s));
        $this->postJson($this->url('/gioco'), ['tipo' => 'cruciverba', 'righe' => [['p' => 'aaa'], ['p' => 'bbb']]])->assertUnprocessable();

        $s = $this->postJson($this->url('/gioco'), ['tipo' => 'parole', 'righe' => $righe])->assertOk()->json('schema');
        foreach ($s['posti'] as [$x1, $y1, $x2, $y2]) {
            $t = '';
            for ($k = 0; $k <= max(abs($x2 - $x1), abs($y2 - $y1)); $k++) {
                $t .= $s['g'][$y1 + ($y2 <=> $y1) * $k][$x1 + ($x2 <=> $x1) * $k];
            }
            $this->assertContains($t, $s['parole']);
        }

        foreach (['facile', 'difficile'] as $livello) {
            $s = $this->postJson($this->url('/gioco'), ['tipo' => 'sudoku', 'livello' => $livello])->assertOk()->json('schema');
            $n = array_map('intval', str_split(strtr($s['g'], '.', '0')));
            $this->assertSame(1, Giochi::soluzioni($n, 2));
            foreach (range(0, 8) as $k) {
                $this->assertCount(9, array_unique(str_split(substr($s['s'], $k * 9, 9))));
            }
        }
        $this->assertNull(Giochi::schema('sudoku', ['g' => 'x', 's' => []]));
    }

    public function test_paragrafi_stili_ed_elenchi(): void
    {
        $p = Compositore::paragrafi('<p>Uno <strong>du</strong>e<br>tre</p><ol><li><p>Primo</p></li><li>Secondo</li></ol><blockquote><p>Detto</p></blockquote>');
        $this->assertSame(['p', 'p', 'li', 'li', 'q'], array_column($p, 't'));
        $this->assertSame([['du', 'b'], ['e', '']], $p[0]['p'][1]);
        $this->assertSame([1, 2], [$p[2]['n'], $p[3]['n']]);
        // Una parola più larga della colonna si spezza, senza bloccare l'impaginazione.
        $doc = Documento::pulisci(['pagine' => [['blocchi' => [['id' => 'a', 'tipo' => 'testo', 'x' => 10, 'y' => 10, 'w' => 10, 'h' => 200, 'testo' => '<p>'.str_repeat('a', 60).' fine</p>']]]]], $this->g);
        $b = (new Compositore($doc, $this->g))->pagine()[0]['blocchi'][0];
        $this->assertFalse($b['avanza']);
        $this->assertSame(str_repeat('a', 60).'fine', implode('', array_map(fn ($s) => trim($s[3]), $b['segni'])));
    }
}
