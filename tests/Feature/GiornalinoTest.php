<?php

namespace Tests\Feature;

use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Services\ArchivioSito;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GiornalinoTest extends TestCase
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

    private function articolo(string $titolo, array $altro = []): MinisitoContenuto
    {
        return $this->g->contenuti()->create($altro + ['tipo' => 'notizia', 'titolo' => $titolo, 'testo' => '<p>Testo di '.$titolo.'</p>', 'stato' => 'pubblicato']);
    }

    private function pubblico(string $p = '')
    {
        auth()->logout();
        $this->app['auth']->forgetGuards();

        return $this->get('/minisiti/la-campanella'.$p);
    }

    private function aspetto(array $altro = []): array
    {
        return $altro + ['nome' => $this->g->nome, 'tema' => 'giornalino', 'barra_scuola' => 1, 'colori' => Minisito::CARTA];
    }

    public function test_la_barra_della_scuola_si_toglie_e_si_rimette(): void
    {
        $scuola = '<div class="sito-fascia">';
        $this->pubblico()->assertOk()->assertSee($scuola, false);
        $this->come('vicedirigente');
        $this->put("/gestione-minisiti/{$this->g->id}/aspetto", array_diff_key($this->aspetto(), ['barra_scuola' => 1]))->assertSessionHasNoErrors();
        // La scuola resta comunque nel piè di pagina.
        $this->pubblico()->assertDontSee($scuola, false)->assertSee('è un sito di');
        $this->get('/minisiti/erasmus')->assertSee($scuola, false);
        $this->come('vicedirigente');
        $this->put("/gestione-minisiti/{$this->g->id}/aspetto", $this->aspetto())->assertSessionHasNoErrors();
        $this->pubblico()->assertSee($scuola, false);
    }

    public function test_prima_pagina_rubriche_e_ricerca(): void
    {
        $r = array_column($this->g->rubriche, 'id', 'nome');
        $this->assertSame(['Scuola', 'Attualità', 'Cultura', 'Sport'], array_keys($r));
        $this->articolo('Apre questo', ['in_evidenza' => true, 'pubblicato_il' => now()->subMonth(), 'firma' => 'Anna, 3ª A', 'rubrica_id' => $r['Attualità']]);
        foreach (range(1, 6) as $n) {
            $this->articolo("Gara numero $n", ['rubrica_id' => $r['Sport'], 'pubblicato_il' => now()->subDays(10 - $n)]);
        }
        $this->articolo('Ancora in bozza', ['stato' => 'bozza', 'rubrica_id' => $r['Cultura']]);
        $h = $this->pubblico()->assertOk()->assertSeeInOrder(['Apre questo', 'Anna, 3ª A', 'Gara numero 6'])->assertDontSee('Ancora in bozza')->assertDontSee('/rubriche/cultura')->assertSee('/rubriche/attualita', false);
        $this->assertSame(1, substr_count($h->getContent(), '<h1'));
        $this->assertSame(1, substr_count(strip_tags($h->getContent()), 'Gara numero 6'));

        $this->pubblico('/rubriche/sport')->assertOk()->assertSee('Gara numero 1')->assertDontSee('Apre questo');
        $this->pubblico('/rubriche/inventata')->assertNotFound();
        $this->pubblico('/notizie?cerca=anna')->assertOk()->assertSee('Un articolo')->assertSee('Apre questo')->assertDontSee('Gara numero');
        $this->pubblico('/notizie?cerca=%25')->assertSee('0 articoli');
        $this->pubblico('/notizie/gara-numero-1')->assertOk()->assertSee('Altri articoli di Sport');
        $this->pubblico('/notizie/ancora-in-bozza')->assertNotFound();

        // Con il tema standard non resta nulla del giornalino, e tornando indietro c'è ancora tutto.
        $this->g->update(['tema' => 'standard']);
        $this->pubblico()->assertOk()->assertDontSee('giornalino.css')->assertSee('Notizie');
        $this->pubblico('/rubriche/sport')->assertNotFound();
        $this->pubblico('/numeri')->assertNotFound();
        $this->g->update(['tema' => 'giornalino']);
        $this->pubblico('/rubriche/sport')->assertOk()->assertSee('Gara numero 1');
    }

    public function test_le_rubriche_si_rinominano_senza_perdere_gli_articoli(): void
    {
        [$scuola, $attualita] = $this->g->rubriche;
        $a = $this->articolo('Un pezzo', ['rubrica_id' => $attualita['id']]);
        $salva = fn (array $r) => $this->put("/gestione-minisiti/{$this->g->id}/aspetto", $this->aspetto(['rubriche' => $r]));
        $salva([['id' => $attualita['id'], 'nome' => 'Mondo'], ['nome' => 'Musica'], ['id' => 999, 'nome' => 'Cinema'], ['nome' => ' ']])->assertSessionHasNoErrors();
        $this->g->refresh();
        $this->assertSame(['Mondo', 'Musica', 'Cinema'], array_column($this->g->rubriche, 'nome'));
        $this->assertSame('Mondo', $a->fresh()->rubrica['nome']);
        $this->assertNotContains($scuola['id'], array_column($this->g->rubriche, 'id'));
        $salva([['nome' => 'Musica'], ['nome' => 'musica']])->assertSessionHasErrors('rubriche');
    }

    public function test_firma_evidenza_e_proposte_degli_studenti(): void
    {
        $this->g->persone()->create(['user_id' => $this->come('studente1')->id, 'ruolo' => 'redattore']);
        $base = "/gestione-minisiti/{$this->g->id}";
        $sport = $this->g->rubriche[3]['id'];
        $this->get("$base/nuovo/notizia")->assertOk()->assertSee('Firma')->assertSee('Rubrica')->assertDontSee('In evidenza');
        $this->post("$base/contenuti/notizia", ['titolo' => 'Il torneo', 'firma' => 'Luca, 2ª B', 'rubrica_id' => $sport, 'in_evidenza' => 1, 'azione' => 'pubblica'])->assertSessionHasNoErrors();
        $c = $this->g->contenuti()->firstWhere('titolo', 'Il torneo');
        $this->assertSame(['da_approvare', false, $sport], [$c->stato, $c->in_evidenza, $c->rubrica_id]);
        $this->post("$base/contenuti/notizia", ['titolo' => 'X', 'rubrica_id' => 77])->assertSessionHasErrors('rubrica_id');

        $c->update(['stato' => 'pubblicato']);
        $this->put("$base/contenuti/{$c->id}", ['titolo' => 'Il torneo', 'firma' => 'Luca e Sara', 'rubrica_id' => $sport])->assertSessionHasNoErrors();
        $this->assertSame('Luca, 2ª B', $c->fresh()->firma);
        $this->come('vicedirigente');
        $this->post("$base/contenuti/{$c->id}/proposta", ['esito' => 'approva'])->assertSessionHasNoErrors();
        $this->assertSame('Luca e Sara', $c->fresh()->firma);
        $this->put("$base/contenuti/{$c->id}", ['titolo' => 'Il torneo', 'in_evidenza' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->in_evidenza);
    }

    public function test_il_pdf_di_un_numero_e_pubblico_solo_quando_il_numero_e_in_linea(): void
    {
        $pdf = app(ArchivioSito::class)->salva(UploadedFile::fake()->createWithContent('numero1.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"), ['minisito_id' => $this->g->id]);
        $this->assertSame('application/pdf', $pdf->mime);
        $base = "/gestione-minisiti/{$this->g->id}";
        $this->post("$base/contenuti/numero", ['titolo' => 'Numero 1', 'azione' => 'pubblica'])->assertSessionHasErrors('allegato_id');
        $altro = File::create(['minisito_id' => $this->g->id, 'mime' => 'image/png'] + $pdf->only(['nome', 'percorso', 'dimensione']));
        $this->post("$base/contenuti/numero", ['titolo' => 'Numero 1', 'allegato_id' => $altro->id])->assertSessionHasErrors('allegato_id');
        $this->post("$base/contenuti/numero", ['titolo' => 'Numero 1', 'allegato_id' => $pdf->id, 'azione' => 'bozza'])->assertSessionHasNoErrors();
        $this->assertFalse($this->g->mostraFile($pdf));
        $this->pubblico('/numeri')->assertOk()->assertDontSee('Numero 1');
        $this->g->contenuti()->where('tipo', 'numero')->sole()->update(['stato' => 'pubblicato']);
        $this->assertTrue($this->g->mostraFile($pdf));
        $this->pubblico('/numeri')->assertSee('Numero 1');
        $this->pubblico('/numeri/numero-1')->assertOk()->assertSee('Leggi il numero (PDF');
        $this->come('vicedirigente');
        $e = Minisito::firstWhere('slug', 'erasmus');
        $this->get("/gestione-minisiti/{$e->id}/nuovo/numero")->assertNotFound();
        $this->get("$base/aspetto")->assertOk()->assertSee('Giornalino')->assertSee('Rubriche');
        $this->get($base)->assertOk()->assertSee('Nuovo articolo')->assertSee('Numero in PDF');
    }
}
