<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\Materiale;
use App\Models\Nota;
use App\Models\User;
use App\Services\Frequenza;
use Tests\TestCase;

/** Ritardo breve, argomenti corretti, note per i colleghi, materiali della lezione e stampa del registro. */
class RegistroCompletoTest extends TestCase
{
    private const GIORNO = '2026-12-10';

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::firstWhere('anno', 1);
        $this->classe->update(['coordinatore_id' => null]);
        EventoPresenza::query()->delete();
    }

    private function docente(string $sigla): User
    {
        return $this->classe->cattedre()->whereHas('materia', fn ($q) => $q->where('sigla', $sigla))->first()->docente->user;
    }

    private function lezione(string $sigla = 'ITA', int $ora = 1): Lezione
    {
        $c = $this->classe->cattedre()->whereHas('materia', fn ($q) => $q->where('sigla', $sigla))->first();
        Lezione::where(['classe_id' => $this->classe->id, 'data' => self::GIORNO, 'ora' => $ora])->delete();

        return Lezione::create(['classe_id' => $this->classe->id, 'docente_id' => $c->docente_id, 'materia_id' => $c->materia_id, 'data' => self::GIORNO, 'ora' => $ora, 'argomento' => 'Dante']);
    }

    private function giorno(int $alunno, string $stato, int $ora = 1)
    {
        return $this->post("/registro/{$this->classe->id}/presenza", ['data' => self::GIORNO, 'alunni' => [$alunno], 'stato' => $stato, 'ora' => $ora, 'orario' => '08:05']);
    }

    public function test_il_ritardo_breve_non_toglie_ore_e_non_si_giustifica(): void
    {
        $this->come($this->docente('ITA')->username);
        $a = $this->classe->alunniIl()->first();
        $this->giorno($a->id, 'breve')->assertSessionHasNoErrors();
        $e = EventoPresenza::sole();
        $this->assertSame('breve', $e->tipo);
        $this->assertNotNull($e->giustificata_il);
        $this->assertSame('presente', Frequenza::stato(collect([$e]), 1, null));
        $this->giorno($a->id, 'uscita', 3)->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['breve', 'uscita'], EventoPresenza::pluck('tipo')->all());
        $this->giorno($a->id, 'ritardo', 2)->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['ritardo', 'uscita'], EventoPresenza::pluck('tipo')->all());
        $this->giorno($a->id, 'presente');
        $this->assertSame(0, EventoPresenza::count());
    }

    public function test_l_argomento_lo_corregge_solo_chi_ha_firmato_o_la_dirigenza(): void
    {
        $l = $this->lezione();
        $this->come($this->docente('MAT')->username);
        $this->put("/registro/lezioni/{$l->id}", ['argomento' => 'Altro'])->assertForbidden();
        $this->come('studente1');
        $this->put("/registro/lezioni/{$l->id}", ['argomento' => 'Altro'])->assertForbidden();
        $this->come($this->docente('ITA')->username);
        $this->put("/registro/lezioni/{$l->id}", ['argomento' => 'Petrarca'])->assertSessionHasNoErrors();
        $this->assertSame('Petrarca', $l->fresh()->argomento);
        $this->get("/registro/{$this->classe->id}?data=".self::GIORNO)->assertOk()->assertSee('Petrarca');
    }

    public function test_la_nota_per_i_colleghi_non_arriva_alla_famiglia(): void
    {
        $genitore = User::firstWhere('username', 'genitore1');
        $a = $genitore->genitore->alunni()->first();
        $c = $a->classe;
        $docente = $c->cattedre()->first()->docente->user;
        $this->come($docente->username);
        $base = ['data' => self::GIORNO, 'alunni' => [$a->id], 'solo_docenti' => 1];
        $this->post("/registro/{$c->id}/note", $base + ['tipo' => 'disciplinare', 'testo' => 'X'])->assertSessionHasErrors('solo_docenti');
        $tipo = collect(array_keys(config('registro.tipi_nota')))->first(fn ($t) => $t !== 'disciplinare');
        $this->post("/registro/{$c->id}/note", $base + ['tipo' => $tipo, 'testo' => 'Promemoria riservato ai colleghi'])->assertSessionHasNoErrors();
        $this->assertTrue(Nota::latest('id')->first()->solo_docenti);
        $this->get("/registro/{$c->id}?data=".self::GIORNO)->assertSee('Promemoria riservato ai colleghi');
        $this->come('genitore1');
        foreach (['note', 'lezioni', 'assenze'] as $s) {
            $this->get("/famiglia/{$a->id}/$s")->assertOk()->assertDontSee('Promemoria riservato');
        }
    }

    public function test_il_materiale_si_lega_solo_alla_propria_lezione(): void
    {
        $l = $this->lezione();
        $dati = ['lezione_id' => $l->id, 'titolo' => 'Schema del canto', 'link' => 'https://example.org/canto'];
        $this->come($this->docente('MAT')->username);
        $this->post('/materiali', $dati)->assertForbidden();
        $this->come($this->docente('ITA')->username);
        $this->post('/materiali', $dati)->assertSessionHasNoErrors();
        $this->assertSame($l->id, Materiale::latest('id')->first()->lezione_id);
        $this->get("/registro/{$this->classe->id}?data=".self::GIORNO)->assertSee('Schema del canto');
    }

    public function test_stampa_del_registro_in_corso_d_anno(): void
    {
        $this->lezione();
        $url = "/registro/{$this->classe->id}/stampa?dal=2026-12-01&al=".self::GIORNO;
        $this->come('dirigente');
        $r = $this->get($url)->assertOk();
        $this->assertStringStartsWith('%PDF', $r->getContent());
        foreach (['studente1', 'genitore1'] as $u) {
            $this->come($u);
            $this->get($url)->assertForbidden();
        }
    }
}
