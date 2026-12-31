<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Materia;
use App\Models\ScrutinioVoto;
use App\Models\Voto;
use App\Services\Frequenza;
use App\Services\GestoreScrutinio;
use App\Services\Pagella;
use App\Support\Valutazione;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 3ª C della demo: religione alla prima ora del lunedì; 38 segue l'alternativa, 42 non è a scuola, 44 studia da solo. */
class ReligioneTest extends TestCase
{
    /** Le anteprime hanno il nome dell'utente: senza disco finto due gruppi eseguiti insieme se le tolgono a vicenda. */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private const LUNEDI = '2026-12-07';

    private function classe(): Classe
    {
        return Classe::firstWhere('sezione', 'C');
    }

    private function cattedra(string $sigla): Cattedra
    {
        return $this->classe()->cattedre()->whereRelation('materia', 'sigla', $sigla)->firstOrFail();
    }

    public function test_scelta_gestita_dalla_segreteria_e_compatibile_con_il_vecchio_campo(): void
    {
        $a = Alunno::find(38);
        $this->assertFalse($a->irc);
        $dati = ['cognome' => $a->cognome, 'nome' => $a->nome, 'codice_fiscale' => $a->codice_fiscale];
        $this->come('docente.lettere');
        $this->put('/studenti/38', $dati + ['religione' => 'avvale'])->assertForbidden();
        $this->come('segreteria');
        $this->get('/studenti/38/edit')->assertOk()->assertSee('Attività alternativa');
        $this->put('/studenti/38', $dati + ['religione' => 'altro'])->assertSessionHasErrors('religione');
        $this->put('/studenti/38', $dati + ['religione' => 'avvale'])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->irc);
        // Chi scrive solo il vecchio campo ottiene una scelta coerente.
        $a->fresh()->update(['irc' => false]);
        $this->assertSame('non_avvale', $a->fresh()->religione);
        // La scelta non finisce nel registro delle attività.
        $this->assertFalse(LogAttivita::where('oggetto', 'Alunno')->where(fn ($q) => $q->where('dati', 'like', '%religione%')->orWhere('dati', 'like', '%"irc"%'))->exists());
        $this->get('/studenti?religione=uscita')->assertOk()->assertSee(Alunno::find(42)->nominativo)->assertDontSee(Alunno::find(37)->nominativo);
    }

    public function test_importazione_della_scelta(): void
    {
        $this->come('segreteria');
        [$uno, $due, $tre] = [$this->fiscale('Uno', 'Ada', sesso: 'F'), $this->fiscale('Due', 'Ugo'), $this->fiscale('Tre', 'Pio')];
        $csv = "Cognome;Nome;Codice fiscale;Classe;Gruppo;IRC\nUno;Ada;$uno;3C;Scientifico;B\nDue;Ugo;$due;3C;Scienze applicate;Si\nTre;Pio;$tre;3C;;boh\n";
        $this->post('/importazione/alunni', ['file' => UploadedFile::fake()->createWithContent('a.csv', $csv)])->assertOk()->assertSee('boh');
        $this->post('/importazione/alunni/conferma')->assertSessionHasNoErrors();
        $uno = Alunno::firstWhere('cognome', 'Uno');
        $this->assertSame(['assistito', false, 'Scientifico'], [$uno->religione, $uno->irc, $uno->gruppo?->nome]);
        $this->assertSame(['avvale', true], [Alunno::firstWhere('cognome', 'Due')->religione, Alunno::firstWhere('cognome', 'Due')->irc]);
        $this->assertNull(Alunno::firstWhere('cognome', 'Tre'));
    }

    public function test_firme_e_appello_separati_nell_ora_di_religione(): void
    {
        Lezione::where('data', self::LUNEDI)->delete();
        $classe = $this->classe();
        foreach (['docente.religione' => 'IRC', 'docente.informatica' => 'ALT'] as $u => $sigla) {
            $this->come($u);
            $this->post("/registro/{$classe->id}/firma", ['data' => self::LUNEDI, 'ora' => 1, 'ore' => 1, 'materia_id' => $this->cattedra($sigla)->materia_id, 'tipo' => 'ordinaria', 'argomento' => "Tema $sigla"])->assertSessionHasNoErrors();
        }
        $this->come('docente.religione');
        $this->get("/registro/{$classe->id}?data=".self::LUNEDI)->assertOk()->assertSee(Alunno::find(37)->nominativo)->assertDontSee(Alunno::find(38)->nominativo)->assertDontSee(Alunno::find(42)->nominativo);
        $this->come('genitore38');
        $this->get('/famiglia/38/lezioni')->assertOk()->assertSee('Tema ALT')->assertDontSee('Tema IRC');
        $this->come('genitore42');
        $this->get('/famiglia/42/lezioni')->assertOk()->assertDontSee('Tema ALT')->assertDontSee('Tema IRC');
    }

    public function test_chi_non_e_a_scuola_per_scelta_non_e_assente(): void
    {
        $classe = $this->classe();
        EventoPresenza::where('classe_id', $classe->id)->delete();
        $this->come('dirigente');
        // Entrare alla prima ora utile non è un ritardo; l'assenza vale solo per le ore dovute.
        $segna = fn (int $id, string $stato, ?int $ora = null) => $this->post("/registro/{$classe->id}/presenza", ['data' => self::LUNEDI, 'alunni' => [$id], 'stato' => $stato, 'ora' => $ora])->assertSessionHasNoErrors();
        $segna(42, 'ritardo', 1);
        $segna(41, 'assente');
        $this->assertFalse(EventoPresenza::where('alunno_id', 42)->exists());
        $segna(42, 'assente');
        $r = app(Frequenza::class)->riepilogo($classe, $classe->alunniIl());
        $this->assertSame([5, 6], [$r[42]['ore'], $r[41]['ore']]);
        $this->assertLessThan($r[41]['limite'], $r[42]['limite']);
        // Nell'ora di religione di mezzo la scelta non cambia le ore dovute.
        $this->cattedra('IRC')->orario()->update(['ora' => 3]);
        $this->cattedra('ALT')->orario()->update(['ora' => 3]);
        $this->assertSame([], app(Frequenza::class)->orarioPersonale($classe, $classe->alunniIl())[42]['fuori']);
    }

    public function test_voti_a_giudizio(): void
    {
        $alt = $this->cattedra('ALT');
        $this->come('docente.informatica');
        $dati = ['data' => '2026-12-07', 'tipo' => 'orale', 'peso' => 100];
        $this->get("/voti/{$alt->id}")->assertOk()->assertSee('Distinto')->assertDontSee(Alunno::find(37)->nominativo);
        $this->post("/voti/{$alt->id}", $dati + ['voti' => [38 => '7+']])->assertSessionHasErrors('voto');
        $this->post("/voti/{$alt->id}", $dati + ['voti' => [37 => '9']])->assertStatus(422);
        $this->post("/voti/{$alt->id}", $dati + ['voti' => [38 => '9']])->assertSessionHasNoErrors();
        $this->assertSame('Distinto', Voto::latest('id')->first()->testo);
        // Studio assistito: presenza e argomenti, nessun voto.
        $stu = Cattedra::create(['docente_id' => $alt->docente_id, 'classe_id' => $alt->classe_id, 'materia_id' => Materia::firstWhere('tipo', 'studio')->id, 'ore_settimanali' => 1]);
        $this->post("/voti/{$stu->id}", $dati + ['voti' => [44 => '9']])->assertForbidden();
    }

    public function test_giudizio_nello_scrutinio_e_in_pagella(): void
    {
        $classe = $this->classe();
        $s = app(GestoreScrutinio::class)->apri($classe, anno_corrente()->periodi[0]);
        [$irc, $alt] = [$this->cattedra('IRC')->materia_id, $this->cattedra('ALT')->materia_id];
        $this->come('dirigente');
        $this->put("/scrutini/{$s->id}/alunni/38/voti/$alt", ['definitivo' => 9])->assertSessionHasNoErrors();
        $this->put("/scrutini/{$s->id}/alunni/38/voti/$irc", ['definitivo' => 9]);
        $this->assertSame([$alt], ScrutinioVoto::where('alunno_id', 38)->pluck('materia_id')->all());
        $materie = $classe->materie();
        $p = app(Pagella::class);
        $this->assertSame('ALT', $p->religione(Alunno::find(38), $materie)?->sigla);
        $this->assertSame('IRC', $p->religione(Alunno::find(37), $materie)?->sigla);
        $this->assertNull($p->religione(Alunno::find(42), $materie));
        // Il giudizio non fa media.
        $this->assertNull(app(GestoreScrutinio::class)->media($s->voti()->with('materia')->where('alunno_id', 38)->get(), null));
        // Cambiando scelta il giudizio di prima non resta nello scrutinio aperto.
        Alunno::find(38)->update(['religione' => 'libero']);
        $this->assertFalse(ScrutinioVoto::where('alunno_id', 38)->exists());
    }

    public function test_migrazione_dei_dati_esistenti(): void
    {
        $m = require database_path('migrations/2026_12_27_000302_scelta_religione.php');
        $m->down();
        DB::table('alunni')->update(['irc' => true]);
        DB::table('alunni')->where('id', 5)->update(['irc' => false]);
        $m->up();
        $this->assertSame('non_avvale', DB::table('alunni')->where('id', 5)->value('religione'));
        $this->assertSame('avvale', DB::table('alunni')->where('id', 6)->value('religione'));
        $this->assertSame(1, Materia::where('tipo', 'alternativa')->count());
    }

    public function test_un_giudizio_sufficiente_non_e_segnato_come_insufficiente(): void
    {
        $this->assertFalse(Valutazione::insufficiente(5.5, 'secondo_grado', 'irc'));
        $this->assertTrue(Valutazione::insufficiente(5.25, 'secondo_grado', 'irc'));
        $this->assertTrue(Valutazione::insufficiente(5.5, 'secondo_grado'));
        $this->assertFalse(Valutazione::insufficiente(null, 'secondo_grado'));
    }
}
