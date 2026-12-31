<?php

namespace Tests\Feature;

use App\Models\LogAttivita;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use Tests\TestCase;
use ZipArchive;

class EsportaMinisitoTest extends TestCase
{
    private Minisito $m;

    private Minisito $altro;

    private File $foto;

    private File $riservata;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->m = Minisito::firstWhere('slug', 'erasmus');
        $this->altro = Minisito::firstWhere('slug', 'biblioteca');
        $this->m->update(['tema' => 'giornalino', 'rubriche' => [['id' => 1, 'nome' => 'Cinema & serie']], 'stato' => 'pubblicato']);
        $this->foto = $this->file($this->m, 'foto.png');
        $this->riservata = $this->file($this->m, 'riservata.png');
        $estranea = $this->file($this->altro, 'estranea.png');
        $crea = fn (Minisito $m, string $titolo, array $x) => $m->contenuti()->create($x + ['tipo' => 'notizia', 'titolo' => $titolo, 'stato' => 'pubblicato', 'pubblicato_il' => '2026-10-05 09:00:00', 'autore_id' => 1]);
        $crea($this->m, 'Un bel film', ['rubrica_id' => 1, 'firma' => 'Ada B.', 'copertina_id' => $this->foto->id, 'testo' => '<p><img src="'.$this->foto->indirizzo.'" alt="Scena"> ]]&gt; fine</p>']);
        $crea($this->m, 'Ancora in bozza', ['stato' => 'bozza', 'copertina_id' => $this->riservata->id]);
        $crea($this->altro, 'Articolo estraneo', ['copertina_id' => $estranea->id]);
    }

    private function file(Minisito $m, string $nome): File
    {
        Storage::put("sito/$nome", "contenuto di $nome");

        return File::create(['minisito_id' => $m->id, 'nome' => $nome, 'descrizione' => 'Foto', 'percorso' => "sito/$nome", 'mime' => 'image/png', 'dimensione' => 20, 'autore_id' => 1]);
    }

    /** @return array<string, string> */
    private function zip(array $dati = []): array
    {
        $r = $this->post(route('gestione-minisiti.esporta.scarica', [$this->m, 'zip']), $dati)->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($percorso = $r->baseResponse->getFile()->getPathname()));
        $tutti = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $tutti[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($percorso);

        return $tutti;
    }

    public function test_zip_solo_di_quel_minisito(): void
    {
        $this->come('dirigente');
        $this->get(route('gestione-minisiti.esporta', $this->m))->assertOk()->assertSee('Copia completa')->assertSee('Per WordPress');
        $z = $this->zip();
        $this->assertSame([], array_values(array_filter(array_keys($z), fn ($n) => ! preg_match('#^(minisiti/erasmus/|file/|sito\.json$|elenco\.csv$|leggimi\.txt$)#', $n))));
        $pagina = $z['minisiti/erasmus/notizia-un-bel-film.html'];
        $this->assertStringContainsString('src="../../file/'.$this->foto->id.'-foto.png"', $pagina);
        $this->assertStringContainsString('Di Ada B.', $pagina);
        $this->assertSame('contenuto di foto.png', $z["file/{$this->foto->id}-foto.png"]);
        $insieme = implode(' ', $z).implode(' ', array_keys($z));
        foreach (['Ancora in bozza', 'riservata', 'Articolo estraneo', 'estranea.png'] as $no) {
            $this->assertStringNotContainsString($no, $insieme);
        }
        $dati = json_decode($z['sito.json'], true);
        $this->assertSame(['erasmus'], array_column($dati['minisiti'], 'slug'));
        $this->assertArrayNotHasKey('contenuti', $dati);
        $this->assertArrayNotHasKey('circolari', $dati);
        $this->assertSame('Minisito '.$this->m->nome, LogAttivita::latest('id')->first()->dati['sezione'] ?? null);

        $z = $this->zip(['tutto' => 1]);
        $this->assertArrayHasKey("file/{$this->riservata->id}-riservata.png", $z);
        $this->assertStringContainsString('Ancora in bozza', $z['elenco.csv']);
        $this->assertStringNotContainsString('estranea', implode(' ', array_keys($z)).$z['sito.json']);
    }

    public function test_wordpress_con_rubriche_e_immagini(): void
    {
        $this->come('dirigente');
        $xml = fn (array $dati = []) => tap(new SimpleXMLElement($this->post(route('gestione-minisiti.esporta.scarica', [$this->m, 'wordpress']), $dati)->assertOk()->getContent()), fn ($x) => $x->registerXPathNamespace('wp', 'http://wordpress.org/export/1.2/'));
        $w = $xml();
        $this->assertSame($this->m->nome, (string) $w->channel->title);
        $this->assertCount(0, $w->xpath('//item[title="Ancora in bozza" or title="Articolo estraneo"]'));
        $film = $w->xpath('//item[title="Un bel film"]')[0];
        $wp = $film->children('http://wordpress.org/export/1.2/');
        $this->assertSame(['post', 'publish', 'Cinema & serie', (string) (1000000 + $this->foto->id)], [(string) $wp->post_type, (string) $wp->status, (string) $film->category, (string) $wp->postmeta->meta_value]);
        $testo = (string) $film->children('http://purl.org/rss/1.0/modules/content/')->encoded;
        $this->assertStringContainsString('src="'.url($this->foto->indirizzo).'"', $testo);
        $this->assertStringContainsString('Di Ada B.', $testo);
        $this->assertCount(1, $w->xpath("//item[wp:attachment_url='".url($this->foto->indirizzo)."']"));
        $this->assertSame('draft', (string) $xml(['tutto' => 1])->xpath('//item[title="Ancora in bozza"]')[0]->children('http://wordpress.org/export/1.2/')->status);
    }

    public function test_solo_chi_amministra_quel_minisito(): void
    {
        $docente = User::firstWhere('username', 'docente.scienze');
        $prova = function (int $stato) {
            foreach ([$this->get(route('gestione-minisiti.esporta', $this->m)), $this->post(route('gestione-minisiti.esporta.scarica', [$this->m, 'wordpress'])), $this->post(route('gestione-minisiti.esporta.scarica', [$this->m, 'zip']))] as $r) {
                $this->assertSame($stato, $r->getStatusCode());
            }
        };
        $this->m->persone()->where('user_id', $docente->id)->delete();
        foreach (['docente.scienze', 'genitore1'] as $u) {
            $this->come($u);
            $prova(403);
        }
        $p = $this->m->persone()->create(['user_id' => $docente->id, 'ruolo' => 'redattore']);
        $this->come('docente.scienze');
        $prova(403);
        $p->update(['ruolo' => 'amministratore']);
        $this->come('docente.scienze');
        $prova(200);
        $this->post(route('gestione-minisiti.esporta.scarica', [$this->altro, 'zip']))->assertForbidden();
    }
}
