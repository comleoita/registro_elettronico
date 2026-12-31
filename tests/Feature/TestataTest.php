<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Testata;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Editor della testata dei documenti. */
class TestataTest extends TestCase
{
    private const URL = '/impostazioni/testata';

    private function salva(array $doc, ?string $versione = null)
    {
        return $this->putJson(self::URL, ['doc' => $doc, 'versione' => $versione ?? md5((string) impostazione(Testata::CHIAVE))]);
    }

    private function testo(array $altro = []): array
    {
        return ['alta' => 20, 'blocchi' => [$altro + ['tipo' => 'testo', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 8, 'testo' => 'Testata su misura', 'corpo' => 10]]];
    }

    public function test_solo_dirigente_e_vice(): void
    {
        foreach (['dirigente', 'vicedirigente'] as $chi) {
            $this->come($chi);
            $this->get(self::URL)->assertOk()->assertSee('Testata documenti');
        }
        foreach (['segreteria', 'docente', 'studente', 'genitore'] as $ruolo) {
            $this->actingAs(User::where('ruolo', $ruolo)->firstOrFail());
            $this->get(self::URL)->assertForbidden();
            $this->salva($this->testo())->assertForbidden();
            $this->delete(self::URL)->assertForbidden();
            $this->post(self::URL.'/anteprima')->assertForbidden();
            $this->post(self::URL.'/immagini')->assertForbidden();
            $this->get(self::URL.'/caratteri/DejaVuSans')->assertForbidden();
            $this->get('/')->assertDontSee('Testata documenti');
        }
        $this->assertNull(Testata::leggi());
    }

    public function test_salvata_vale_per_i_documenti_e_si_ripristina(): void
    {
        $this->come('dirigente');
        $prima = view('pdf.testata')->render();
        $this->assertStringContainsString('class="testata"', $prima);
        $this->salva($this->testo(['testo' => "{nome_scuola}\n<b>x</b>"]))->assertOk();
        $dopo = view('pdf.testata')->render();
        $this->assertStringContainsString('testata-libera', $dopo);
        $this->assertStringContainsString(e(nome_scuola()), $dopo);
        $this->assertStringContainsString('&lt;b&gt;x', $dopo);
        $this->assertStringNotContainsString('class="testata"', $dopo);
        $this->delete(self::URL)->assertRedirect();
        $this->assertSame($prima, view('pdf.testata')->render());
    }

    public function test_dati_vuoti_non_lasciano_trattini(): void
    {
        $v = ['telefono' => '', 'email' => 'a@b.it', 'pec' => ''];
        $this->assertSame('a@b.it', Testata::testo("Tel. {telefono} - {email} - {pec}\nPEC {pec}", $v));
        $this->assertSame('{altro} - fisso', Testata::testo('{altro} - fisso', $v));
    }

    public function test_tutti_i_loghi_e_i_modelli_si_stampano(): void
    {
        foreach (Testata::LOGHI as $nome => [, $tipo]) {
            $this->assertFileExists(public_path("svg/loghi/$nome.$tipo"));
            if ($tipo === 'svg') {
                $this->assertDoesNotMatchRegularExpression('/<script|\son\w+=|foreignObject|href="http|<!ENTITY/i', file_get_contents(public_path("svg/loghi/$nome.svg")));
            }
            $html = Testata::html(Testata::valida(['alta' => 20, 'blocchi' => [['tipo' => 'raccolta', 'nome' => $nome, 'colore' => '#ff0000', 'x' => 0, 'y' => 0, 'w' => 40, 'h' => 15]]]));
            $this->assertStringContainsString('data:image/png;base64,', $html, $nome);
        }
        $this->come('dirigente');
        foreach (Testata::modelli() as $k => $m) {
            $this->assertStringStartsWith('%PDF', $this->post(self::URL.'/anteprima', ['doc' => json_encode($m), 'steso' => $k === 'due' ? 1 : 0])->assertOk()->getContent());
        }
        $this->assertNull(Testata::leggi(), 'La prova non salva niente.');
    }

    public function test_il_logo_in_un_colore_prende_quello_scelto(): void
    {
        $html = Testata::html(Testata::valida(['alta' => 20, 'blocchi' => [['tipo' => 'raccolta', 'nome' => 'repubblica-tinta', 'colore' => '#ff0000', 'x' => 0, 'y' => 0, 'w' => 20, 'h' => 20]]]));
        preg_match('/base64,([^"]+)/', $html, $m);
        $i = imagecreatefromstring(base64_decode($m[1]));
        $colori = array_map(fn ($n) => imagecolorsforindex($i, $n), range(0, imagecolorstotal($i) - 1));
        $this->assertNotEmpty(array_filter($colori, fn ($c) => $c['red'] === 255 && $c['green'] < 5 && $c['blue'] < 5));
        $this->assertEmpty(array_filter($colori, fn ($c) => $c['red'] < 250));
    }

    public function test_misure_e_contenuti_sbagliati_si_rifiutano(): void
    {
        $this->come('dirigente');
        foreach ([['x' => 150], ['y' => 15], ['colore' => 'red;background:url(x)'], ['carattere' => '../x'], ['tipo' => 'script'], ['testo' => 'Ufficio per ____'], ['tipo' => 'immagine', 'file' => '../../.env'], ['tipo' => 'immagine', 'file' => str_repeat('a', 40).'.png'], ['tipo' => 'raccolta', 'nome' => '../emblema'], ['tipo' => 'raccolta']] as $male) {
            $this->salva($this->testo($male))->assertUnprocessable();
        }
        $this->salva(['alta' => 20, 'blocchi' => []])->assertUnprocessable();
        $this->salva($this->testo(), 'vecchia')->assertStatus(409);
        $this->assertNull(Testata::leggi());
        $this->get(self::URL.'/caratteri/installed-fonts')->assertNotFound();
    }

    public function test_immagini_controllate_servite_e_ripulite(): void
    {
        Storage::fake();
        $this->come('dirigente');
        $this->post(self::URL.'/immagini', ['file' => UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post(self::URL.'/immagini', ['file' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $file = $this->post(self::URL.'/immagini', ['file' => UploadedFile::fake()->image('logo.png', 300, 100)])->assertOk()->json('file');
        $this->get(self::URL."/immagini/$file")->assertOk();
        $this->salva($this->testo(['tipo' => 'immagine', 'file' => $file]))->assertOk();
        $this->assertStringContainsString('base64,', view('pdf.testata')->render());
        Storage::put($vecchia = Testata::CARTELLA.'/'.str_repeat('b', 40).'.png', 'x');
        touch(Storage::path($vecchia), now()->subDays(2)->timestamp);
        touch(Storage::path(Testata::CARTELLA."/$file"), now()->subDays(2)->timestamp);
        $this->salva($this->testo(['tipo' => 'immagine', 'file' => $file]))->assertOk();
        Storage::assertMissing($vecchia);
        Storage::assertExists(Testata::CARTELLA."/$file");
    }
}
