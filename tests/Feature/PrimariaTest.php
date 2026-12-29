<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Materia;
use App\Models\ObiettivoApprendimento;
use App\Models\Periodo;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Services\Obiettivi;
use App\Services\Pagella;
use Illuminate\Support\Once;
use Tests\TestCase;

/** Valutazione nella scuola primaria: O.M. 3/2025 e art. 3 del D.Lgs. 62/2017. */
class PrimariaTest extends TestCase
{
    private function scrutinio(): Scrutinio
    {
        Classe::whereKey(1)->update(['ordine' => 'primaria', 'anno' => 4]);
        $s = Scrutinio::firstOrCreate(['classe_id' => 1, 'periodo_id' => Periodo::where('finale', true)->value('id')]);
        $s->update(['stato' => 'aperto']);

        return $s->fresh();
    }

    public function test_giudizi_con_descrizione_e_nessuna_media(): void
    {
        $s = $this->scrutinio();
        $m = $s->classe->materie()->firstWhere('sigla', 'MAT');
        ScrutinioVoto::updateOrCreate(['scrutinio_id' => $s->id, 'alunno_id' => 1, 'materia_id' => $m->id], ['definitivo' => 9]);
        $this->come('dirigente');
        $this->get("/scrutini/{$s->id}/alunni/1")->assertOk()->assertSee('Distinto')->assertDontSee('Media con comportamento')->assertDontSee('6*');
        $this->get("/scrutini/{$s->id}")->assertOk()->assertDontSee('>Media<', false);
        $this->get("/scrutini/{$s->id}/stampa/tabellone")->assertOk();

        $alunni = $s->classe->alunni()->whereKey(1)->get();
        $html = view('pdf.pagella', app(Pagella::class)->dati($s, $alunni))->render();
        $this->assertStringContainsString('Documento di valutazione', $html);
        $this->assertStringContainsString("Allegato A dell'O.M. 9 gennaio 2025, n. 3", $html);
        $this->assertStringContainsString('riuscendo ad affrontare anche situazioni complesse e non proposte in precedenza', $html);
        $this->assertStringContainsStringIgnoringCase('distinto', $html);
        $this->assertStringNotContainsString('/decimi', $html);
        $this->assertStringNotContainsString('CREDITO SCOLASTICO', $html);
    }

    public function test_la_non_ammissione_vuole_unanimita_e_motivazione(): void
    {
        $s = $this->scrutinio();
        $this->come('dirigente');
        $url = "/scrutini/{$s->id}/alunni/1";
        $this->put($url, ['esito' => 'non_ammesso', 'votazione' => 'maggioranza', 'giudizio' => 'Motivo'])->assertSessionHasErrors();
        $this->put($url, ['esito' => 'non_ammesso', 'votazione' => 'unanimita'])->assertSessionHasErrors();
        $this->assertNotSame('non_ammesso', ScrutinioEsito::where(['scrutinio_id' => $s->id, 'alunno_id' => 1])->value('esito'));
        $this->put($url, ['esito' => 'non_ammesso', 'votazione' => 'unanimita', 'giudizio' => 'Motivo'])->assertSessionHasNoErrors();
        $this->assertSame('non_ammesso', ScrutinioEsito::where(['scrutinio_id' => $s->id, 'alunno_id' => 1])->value('esito'));
    }

    private function html(Scrutinio $s): string
    {
        return view('pdf.pagella', app(Pagella::class)->dati($s->fresh(), $s->classe->alunni()->whereKey(1)->get()))->render();
    }

    public function test_obiettivi_di_apprendimento_in_pagella(): void
    {
        $s = $this->scrutinio();
        $m = $s->classe->materie()->firstWhere('sigla', 'MAT');
        $url = "/scrutini/obiettivi/4/{$m->id}";
        $this->come('segreteria');
        $this->put($url, ['intermedi' => "- Leggere e scrivere i numeri.\n\n2) Risolvere problemi.", 'finali' => 'Operare con le frazioni.'])->assertSessionHasNoErrors()->assertRedirect('/scrutini/obiettivi?anno=4');
        $this->assertSame("Leggere e scrivere i numeri.\nRisolvere problemi.", ObiettivoApprendimento::sole()->intermedi);
        $this->put($url, ['intermedi' => implode("\n", range(1, 7))])->assertSessionHasErrors('intermedi');
        $this->put($url, ['intermedi' => str_repeat('a', 221)])->assertSessionHasErrors('intermedi');
        $this->put('/scrutini/obiettivi', ['attivi' => 1])->assertForbidden();
        $this->assertStringNotContainsString('OBIETTIVI DI APPRENDIMENTO', $this->html($s));

        $this->come('dirigente');
        $this->put('/scrutini/obiettivi', ['attivi' => 1])->assertSessionHasNoErrors();
        $this->get('/scrutini/obiettivi?anno=4')->assertOk()->assertSee('Risolvere problemi.')->assertSee('Togli dalle pagelle');
        $html = $this->html($s);
        $this->assertStringContainsString('Operare con le frazioni.', $html);
        $this->assertStringNotContainsString('Risolvere problemi.', $html); // la finale ha i suoi

        // Alla chiusura restano quelli del momento.
        $s->update(['stato' => 'chiuso', 'obiettivi' => app(Obiettivi::class)->attuali($s)]);
        ObiettivoApprendimento::sole()->update(['finali' => 'Testo nuovo.']);
        $this->assertStringContainsString('Operare con le frazioni.', $this->html($s));
        // Chi era già chiuso senza obiettivi non cambia.
        $s->update(['obiettivi' => null]);
        $this->assertStringNotContainsString('OBIETTIVI DI APPRENDIMENTO', $this->html($s));

        $this->put($url, ['intermedi' => '', 'finali' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, ObiettivoApprendimento::count());
    }

    public function test_obiettivi_li_scrive_solo_chi_insegna_la_disciplina(): void
    {
        $s = $this->scrutinio();
        $docente = $this->come('docente.italiano');
        $sua = $docente->cattedreAttive()->first(fn ($c) => $c->materia->conVoto() && ! $c->materia->aGiudizio() && ! $c->civica());
        Classe::whereKey($sua->classe_id)->update(['ordine' => 'primaria', 'anno' => 2]);
        $altra = $s->classe->materie()->first(fn ($m) => ! $docente->cattedreAttive()->contains('materia_id', $m->id) && Obiettivi::ammessa($m));
        $this->come('docente.italiano');
        $this->get('/scrutini/obiettivi')->assertOk();
        $this->put("/scrutini/obiettivi/2/{$sua->materia_id}", ['intermedi' => 'Uno'])->assertSessionHasNoErrors();
        $this->put("/scrutini/obiettivi/5/{$sua->materia_id}", ['intermedi' => 'Uno'])->assertForbidden();
        $this->put("/scrutini/obiettivi/2/{$altra->id}", ['intermedi' => 'Uno'])->assertForbidden();
        foreach (['studente1', 'genitore1'] as $u) {
            $this->come($u);
            $this->get('/scrutini/obiettivi')->assertForbidden();
            $this->put("/scrutini/obiettivi/2/{$sua->materia_id}", ['intermedi' => 'Uno'])->assertForbidden();
        }
        // Senza primaria la pagina non c'è.
        Classe::where('ordine', 'primaria')->update(['ordine' => 'secondo_grado']);
        Once::flush();
        $this->come('dirigente');
        $this->get('/scrutini/obiettivi')->assertForbidden();
    }

    public function test_un_elenco_lungo_continua_su_altre_pagine(): void
    {
        $materie = Materia::where('tipo', 'ordinaria')->take(12)->get();
        $pagine = app(Obiettivi::class)->pagine($materie, $materie->mapWithKeys(fn ($m) => [$m->id => array_fill(0, 6, str_repeat('parola ', 28))])->all());
        $this->assertGreaterThan(2, count($pagine));
        $this->assertSame($materie->count(), collect($pagine)->flatten(1)->count());
    }

    public function test_formula_di_fine_ciclo(): void
    {
        $s = $this->scrutinio();
        $e = ScrutinioEsito::updateOrCreate(['scrutinio_id' => $s->id, 'alunno_id' => 1], ['esito' => 'ammesso']);
        $this->assertStringContainsString('ALLA CLASSE SUCCESSIVA', $this->html($s));
        $prova = function (string $ordine, int $anno, string $esito, string $atteso) use ($s, $e) {
            Classe::whereKey(1)->update(['ordine' => $ordine, 'anno' => $anno]);
            $e->update(['esito' => $esito]);
            $html = html_entity_decode($this->html($s->fresh()), ENT_QUOTES);
            $this->assertStringContainsString($atteso, $html);
            $this->assertStringNotContainsString('ALLA CLASSE SUCCESSIVA', $html);
        };
        $prova('primaria', 5, 'ammesso', "AL SUCCESSIVO GRADO DELL'ISTRUZIONE OBBLIGATORIA");
        $this->come('dirigente');
        $this->get("/scrutini/{$s->id}/alunni/1")->assertOk()->assertSee("Ammesso al successivo grado dell'istruzione obbligatoria")->assertDontSee('Ammesso alla classe successiva');
        $prova('primaria', 5, 'non_ammesso', "AL SUCCESSIVO GRADO DELL'ISTRUZIONE OBBLIGATORIA");
        $prova('primo_grado', 3, 'ammesso_esame', "ALL'ESAME DI STATO CONCLUSIVO DEL PRIMO CICLO DI ISTRUZIONE");
        $prova('secondo_grado', 5, 'ammesso_esame', "ALL'ESAME DI STATO");
    }
}
