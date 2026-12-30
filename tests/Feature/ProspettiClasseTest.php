<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\DisponibilitaColloquio;
use App\Models\Docente;
use App\Models\EventoPresenza;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\Materia;
use App\Models\PeriodoEstero;
use App\Models\PrenotazioneColloquio;
use App\Models\PresenzaOra;
use App\Models\User;
use App\Models\Voto;
use App\Services\Frequenza;
use App\Services\ProspettiClasse;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProspettiClasseTest extends TestCase
{
    private Classe $classe;

    private Alunno $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::firstWhere('anno', 1);
        $this->a = $this->classe->alunniIl()->first();
        EventoPresenza::query()->delete();
        PresenzaOra::query()->delete();
    }

    private function evento(string $data, string $tipo, ?int $ora = null, ?Alunno $alunno = null): void
    {
        EventoPresenza::create(['alunno_id' => ($alunno ?? $this->a)->id, 'classe_id' => $this->classe->id, 'data' => $data, 'tipo' => $tipo, 'ora' => $ora]);
    }

    private function griglia(string $dal, string $al, string $utente = 'dirigente'): array
    {
        return app(ProspettiClasse::class)->griglia($this->come($utente), $this->classe, Carbon::parse($dal), Carbon::parse($al));
    }

    private function pagine(): array
    {
        $c = $this->classe->id;

        return ["/prospetti/$c", "/prospetti/$c/assenze", "/prospetti/$c/assenze?vista=mese", "/prospetti/$c/periodo"];
    }

    public function test_chi_vede_le_presenze_apre_i_prospetti(): void
    {
        foreach (['dirigente', 'vicedirigente', 'segreteria', 'docente.italiano', 'docente.matematica'] as $u) {
            $this->come($u);
            foreach ($this->pagine() as $p) {
                $this->get($p)->assertOk();
            }
        }
    }

    public function test_famiglie_e_docenti_di_altre_classi_restano_fuori(): void
    {
        $c = $this->classe->id;
        foreach (['studente1', 'genitore1', 'genitore30', 'docente.supplente'] as $u) {
            $this->come($u);
            foreach ([...$this->pagine(), "/prospetti/$c/assenze/esporta/csv", "/prospetti/$c/periodo/esporta/pdf", "/prospetti/$c/pagellina"] as $p) {
                $this->get($p)->assertForbidden();
            }
        }
        auth()->logout();
        $this->get("/prospetti/$c")->assertRedirect('/login');
    }

    public function test_la_pagellina_e_del_coordinatore_e_della_dirigenza(): void
    {
        $url = "/prospetti/{$this->classe->id}/pagellina";
        foreach (['segreteria', 'docente.matematica', 'genitore1', 'studente1'] as $u) {
            $this->come($u);
            $this->get($url)->assertForbidden();
        }
        foreach (['docente.italiano', 'dirigente', 'vicedirigente'] as $u) {
            $this->come($u);
            $r = $this->get($url."?alunno={$this->a->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
        $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        // Uno studente di un'altra classe non si stampa da qui, e un periodo non cominciato non ha voti.
        $altro = Classe::firstWhere('anno', 3)->alunniIl()->first();
        $this->get($url."?alunno={$altro->id}")->assertNotFound();
        $secondo = $this->classe->annoScolastico->periodi->last();
        $this->get($url."?periodo={$secondo->id}")->assertStatus(422);
        $this->get($url.'?periodo=999999')->assertNotFound();
        $this->come('segreteria');
        $this->get("/prospetti/{$this->classe->id}")->assertDontSee('Pagellina');
    }

    public function test_la_pagellina_non_contiene_note_interne_ne_commenti(): void
    {
        $v = Voto::where('alunno_id', $this->a->id)->where('classe_id', $this->classe->id)->whereRelation('materia', 'sigla', 'MAT')->first();
        $v->update(['data' => '2026-11-12', 'valore' => 7.5, 'codice' => null, 'peso' => 50, 'descrizione' => 'Verifica sui polinomi', 'nota_interna' => 'SEGRETO-INTERNO', 'commento' => 'COMMENTO-AL-VOTO']);
        $periodo = $this->classe->annoScolastico->periodi->first();
        $schede = app(ProspettiClasse::class)->pagelline($this->classe, collect([$this->a]), $periodo->inizio, today());
        $html = view('pdf.prospetti.pagellina', ['classe' => $this->classe, 'periodo' => $periodo, 'al' => today(), 'schede' => $schede])->render();

        $this->assertStringContainsString('non è un documento ufficiale', mb_strtolower($html));
        $this->assertStringContainsString('Verifica sui polinomi', $html);
        $this->assertStringContainsString('12/11', $html);
        $this->assertStringContainsString('7½', $html);
        $this->assertStringContainsString('peso 50%', $html);
        $this->assertStringNotContainsString('SEGRETO-INTERNO', $html);
        $this->assertStringNotContainsString('COMMENTO-AL-VOTO', $html);
        // Gli stessi voti che la famiglia vede nella sua area.
        $famiglia = $this->come('genitore1')->alunniSeguiti();
        $this->assertTrue($famiglia->contains('id', $this->a->id));
        $visti = $this->get("/famiglia/{$this->a->id}/voti")->viewData('periodi')[0]['materie']->flatMap(fn ($m) => $m['voti']->pluck('id'))->sort()->values()->all();
        $stampati = $schede[0]['materie']->flatMap(fn ($m) => $m['voti']->pluck('id'))->sort()->values()->all();
        $this->assertSame($visti, $stampati);
    }

    public function test_primaria_con_i_giudizi(): void
    {
        $this->classe->update(['ordine' => 'primaria']);
        Voto::where('alunno_id', $this->a->id)->update(['valore' => 8, 'codice' => null]);
        $periodo = $this->classe->annoScolastico->periodi->first();
        $medie = app(ProspettiClasse::class)->pagelline($this->classe->fresh(), collect([$this->a]), $periodo->inizio, today())[0]['materie']->filter(fn ($m) => $m['voti']->isNotEmpty())->pluck('media')->unique()->values()->all();
        $this->assertSame([config('registro.giudizi_primaria')[8]], $medie);
    }

    public function test_tabella_con_sigle_giorni_senza_lezione_e_totali(): void
    {
        Chiusura::create(['dal' => '2026-12-08', 'al' => '2026-12-08', 'descrizione' => 'Immacolata']);
        $this->evento('2026-12-07', 'assenza');
        $this->evento('2026-12-09', 'ritardo', 2);
        $this->evento('2026-12-09', 'uscita', 5);
        $this->evento('2026-12-10', 'gita');
        PresenzaOra::create(['alunno_id' => $this->a->id, 'classe_id' => $this->classe->id, 'data' => '2026-12-11', 'ora' => 2, 'stato' => 'assente']);
        PresenzaOra::create(['alunno_id' => $this->a->id, 'classe_id' => $this->classe->id, 'data' => '2026-12-11', 'ora' => 3, 'stato' => 'assente']);
        PresenzaOra::create(['alunno_id' => $this->a->id, 'classe_id' => $this->classe->id, 'data' => '2026-12-11', 'ora' => 4, 'stato' => 'fuori']);
        // Un'ora già persa con il ritardo non si conta due volte.
        PresenzaOra::create(['alunno_id' => $this->a->id, 'classe_id' => $this->classe->id, 'data' => '2026-12-09', 'ora' => 1, 'stato' => 'assente']);

        $d = $this->griglia('2026-12-07', '2026-12-13');
        // Domenica mai; sabato solo se la classe ha lezione.
        $this->assertSame(['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'], $d['giorni']->keys()->all());
        $riga = $d['righe']->firstWhere('alunno.id', $this->a->id);
        $this->assertSame(['A', '=', 'R U', 'G', 'A2h F'], $riga['celle']->values()->all());
        $this->assertSame(['assenza' => 1, 'ritardo' => 1, 'uscita' => 1, 'gita' => 1], array_intersect_key($riga['totali'], array_flip(['assenza', 'ritardo', 'uscita', 'gita'])));

        // Un evento segnato di sabato fa comparire il sabato.
        $this->evento('2026-12-12', 'gita');
        $this->assertTrue($this->griglia('2026-12-07', '2026-12-13')['giorni']->has('2026-12-12'));

        $this->come('docente.italiano');
        $this->get("/prospetti/{$this->classe->id}/assenze?data=2026-12-09")->assertOk()->assertSee('Settimana dal 07/12/2026')->assertSee('A2h')->assertSee($this->a->nominativo)
            ->assertSee('data=2026-12-06', false)->assertSee('data=2026-12-14', false);
        $this->get("/prospetti/{$this->classe->id}/assenze?vista=mese&data=2026-12-09")->assertOk()->assertSee('data=2026-11-30', false)->assertSee('data=2027-01-01', false);
    }

    public function test_un_tipo_di_presenza_nuovo_compare_da_solo(): void
    {
        config(['registro.tipi_presenza' => config('registro.tipi_presenza') + ['ritardo_breve' => 'Ritardo breve']]);
        $this->assertSame('RB', app(ProspettiClasse::class)->sigle()['ritardo_breve']);
        $this->evento('2026-12-09', 'ritardo_breve', 1);
        $riga = $this->griglia('2026-12-07', '2026-12-13')['righe']->firstWhere('alunno.id', $this->a->id);
        $this->assertSame('RB', $riga['celle']['2026-12-09']);
        $this->assertSame(1, $riga['totali']['ritardo_breve']);
    }

    public function test_iscrizioni_estero_e_date_fuori_anno(): void
    {
        Iscrizione::where('alunno_id', $this->a->id)->update(['dal' => '2026-12-09']);
        PeriodoEstero::create(['alunno_id' => $this->a->id, 'dal' => '2026-12-10', 'al' => '2026-12-11', 'destinazione' => 'Francia']);
        $celle = $this->griglia('2026-12-07', '2026-12-13')['righe']->firstWhere('alunno.id', $this->a->id)['celle'];
        $this->assertSame(['-', '-', '', 'E', 'E'], $celle->values()->all());

        $this->come('dirigente');
        $c = $this->classe->id;
        $this->get("/prospetti/$c/assenze?data=2020-01-01")->assertOk()->assertSee('14/09/2026');
        $this->get("/prospetti/$c/assenze?vista=anno")->assertSessionHasErrors('vista');
        $this->get("/prospetti/$c/periodo?dal=2026-12-10&al=2026-12-01")->assertSessionHasErrors('al');
        $this->get("/prospetti/$c/periodo?dal=2030-01-01")->assertOk();
    }

    public function test_assenze_del_periodo_con_le_regole_della_frequenza(): void
    {
        $this->evento('2026-10-05', 'assenza');
        $this->evento('2026-12-07', 'assenza');
        $servizio = app(Frequenza::class);
        $alunni = collect([$this->a]);
        $anno = $servizio->riepilogo($this->classe, $alunni)[$this->a->id];
        $mese = $servizio->riepilogo($this->classe, $alunni, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-10'))[$this->a->id];
        $this->assertSame([2, 1], [$anno['assenze'], $mese['assenze']]);
        $this->assertGreaterThan(0, $mese['ore']);
        $this->assertLessThan($anno['ore'], $mese['ore']);

        // Le ore di lezione seguono l'orario, senza i giorni di chiusura.
        $prima = $servizio->oreDovute($this->classe, $alunni, Carbon::parse('2026-12-07'), Carbon::parse('2026-12-11'))[$this->a->id];
        Chiusura::create(['dal' => '2026-12-08', 'al' => '2026-12-08', 'descrizione' => 'Immacolata']);
        $dopo = $servizio->oreDovute($this->classe, $alunni, Carbon::parse('2026-12-07'), Carbon::parse('2026-12-11'))[$this->a->id];
        $this->assertGreaterThan($dopo, $prima);
        $this->assertLessThanOrEqual($dopo, $mese['ore']);

        // Per materia: ore perse sulle lezioni firmate.
        $cattedra = $this->classe->cattedre()->whereRelation('materia', 'sigla', 'MAT')->first();
        Lezione::where('classe_id', $this->classe->id)->whereBetween('data', ['2026-12-07', '2026-12-10'])->delete();
        foreach (['2026-12-07' => 1, '2026-12-09' => 2] as $g => $ora) {
            Lezione::create(['classe_id' => $this->classe->id, 'docente_id' => $cattedra->docente_id, 'materia_id' => $cattedra->materia_id, 'data' => $g, 'ora' => $ora]);
        }
        $m = $servizio->lezioniPerMateria($this->classe, $cattedra->materia_id, Carbon::parse('2026-12-07'), Carbon::parse('2026-12-10'));
        $this->assertSame([1, 2], [$m['assenze'][$this->a->id], $m['svolte'][$this->a->id]]);

        $url = "/prospetti/{$this->classe->id}/periodo?dal=2026-12-07&al=2026-12-10";
        $this->come('docente.italiano');
        $tutte = $this->get($url)->assertOk()->assertSee('1/2')->viewData('materie');
        $this->assertSame($this->classe->materie()->count(), $tutte->count());
        // Gli altri docenti della classe vedono per materia solo le proprie.
        $this->come('docente.matematica');
        $sue = $this->get($url)->viewData('materie')->pluck('sigla')->all();
        $this->assertContains('MAT', $sue);
        $this->assertNotContains('ITA', $sue);
    }

    public function test_religione_solo_per_chi_la_segue(): void
    {
        $irc = Materia::firstWhere('tipo', 'irc');
        $this->a->update(['religione' => 'libero']);
        Lezione::where('classe_id', $this->classe->id)->where('materia_id', $irc->id)->delete();
        Lezione::create(['classe_id' => $this->classe->id, 'docente_id' => Docente::first()->id, 'materia_id' => $irc->id, 'data' => '2026-12-07', 'ora' => 6]);
        $m = app(Frequenza::class)->lezioniPerMateria($this->classe, $irc->id, Carbon::parse('2026-12-07'), Carbon::parse('2026-12-07'));
        $this->assertArrayNotHasKey($this->a->id, $m['svolte']);
        $this->assertNotEmpty($m['svolte']);
    }

    public function test_stampe_ed_esportazioni(): void
    {
        $this->evento('2026-12-09', 'assenza');
        $this->come('docente.italiano');
        foreach (['assenze', 'periodo'] as $p) {
            $url = "/prospetti/{$this->classe->id}/$p/esporta/";
            $this->assertStringStartsWith('%PDF', $this->get($url.'pdf')->assertOk()->getContent());
            $csv = $this->get($url.'csv')->assertOk()->streamedContent();
            $this->assertStringContainsString($this->a->cognome, $csv);
            $this->get($url.'xlsx')->assertOk();
            $this->get($url.'doc')->assertNotFound();
        }
    }

    public function test_il_docente_modifica_la_propria_disponibilita(): void
    {
        $d = DisponibilitaColloquio::orderBy('data')->first();
        $d->prenotazioni()->delete();
        $genitore = User::firstWhere('username', 'genitore1');
        foreach ([[1, 1], [2, 2]] as [$g, $al]) {
            PrenotazioneColloquio::create(['disponibilita_id' => $d->id, 'genitore_id' => User::firstWhere('username', "genitore$g")->genitore->id, 'alunno_id' => $al]);
        }
        $dati = ['inizio' => '15:00', 'fine' => '16:00', 'posti' => 4, 'modalita' => 'presenza', 'luogo' => 'Aula ricevimento', 'note' => 'Portare il libretto'];
        $avvisi = fn () => Avviso::where('user_id', $genitore->id)->where('evento', 'colloquio')->count();
        $prima = $avvisi();

        $this->come('docente.italiano');
        $this->put("/colloqui/{$d->id}", $dati)->assertForbidden();
        foreach (['genitore1', 'studente1', 'segreteria'] as $u) {
            $this->come($u);
            $this->put("/colloqui/{$d->id}", $dati)->assertForbidden();
        }

        $this->come('docente.matematica');
        $this->get('/colloqui')->assertOk()->assertSee('modale-disponibilita');
        // Solo i posti e la nota: nessun avviso.
        $this->put("/colloqui/{$d->id}", $dati)->assertSessionHasNoErrors();
        $this->assertSame('Portare il libretto', $d->fresh()->note);
        $this->assertSame($prima, $avvisi());
        // Sotto le prenotazioni non si scende.
        $this->put("/colloqui/{$d->id}", ['posti' => 1] + $dati)->assertSessionHasErrors('posti');
        $this->assertSame(4, (int) $d->fresh()->posti);
        $this->put("/colloqui/{$d->id}", ['posti' => -1] + $dati)->assertSessionHasErrors('posti');
        $this->put("/colloqui/{$d->id}", ['fine' => '14:00'] + $dati)->assertSessionHasErrors('fine');
        // Cambiando l'aula chi ha prenotato è avvisato.
        $this->put("/colloqui/{$d->id}", ['luogo' => 'Aula 2'] + $dati)->assertSessionHasNoErrors();
        $this->assertSame($prima + 1, $avvisi());
        // Zero chiude il giorno: le prenotazioni restano e non se ne aggiungono.
        $this->put("/colloqui/{$d->id}", ['posti' => 0, 'luogo' => 'Aula 2'] + $dati)->assertSessionHasNoErrors();
        $this->assertSame($prima + 1, $avvisi());
        $this->assertSame(2, $d->prenotazioni()->count());
        $this->get('/colloqui')->assertSee('Chiuso a nuove prenotazioni');
        $this->come('genitore3');
        $this->get('/famiglia/3/colloqui')->assertOk()->assertSee('Chiuso');
        $this->post("/famiglia/3/colloqui/{$d->id}")->assertSessionHasErrors('colloquio');
        $this->assertSame(2, $d->prenotazioni()->count());

        $d->update(['data' => '2026-12-09']);
        $this->come('docente.matematica');
        $this->put("/colloqui/{$d->id}", $dati)->assertStatus(422);
    }
}
