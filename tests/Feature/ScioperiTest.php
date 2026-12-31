<?php

namespace Tests\Feature;

use App\Models\AssenzaDocente;
use App\Models\Avviso;
use App\Models\Circolare;
use App\Models\Disposizione;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Scioperi\Sciopero;
use App\Models\User;
use App\Models\VariazioneOrario;
use App\Services\AssenzeDocenti;
use App\Services\Scioperi;
use App\Support\VociMenu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ScioperiTest extends TestCase
{
    /** Giovedì, una settimana dopo la data dei test. */
    private const GIORNO = '2026-12-17';

    private function sciopero(array $dati = []): Sciopero
    {
        return Sciopero::create($dati + ['data' => self::GIORNO, 'sigle' => "Sindacato Uno\nSindacato Due", 'motivazioni' => 'Rinnovo del contratto']);
    }

    private function servizio(): Scioperi
    {
        return app(Scioperi::class);
    }

    private function alGiorno(string $ora = '12:00'): void
    {
        Carbon::setTestNow(self::GIORNO." $ora:00");
    }

    /** @return Collection<int, Collection> ore di lezione per docente, solo chi ha un'utenza */
    private function conLezione(): Collection
    {
        return app(AssenzeDocenti::class)->lezioni(Carbon::parse(self::GIORNO))->toBase()->reject(fn ($o) => $o->cattedra->sostegno())->groupBy('in_cattedra')->filter(fn ($x, $id) => Docente::find($id)->user_id !== null);
    }

    private function docente(int $n = 0): Docente
    {
        return Docente::with('user')->find($this->conLezione()->keys()[$n]);
    }

    private function firma(Docente $d, int $quante = 1): void
    {
        foreach ($this->conLezione()[$d->id]->unique('ora')->take($quante) as $o) {
            Lezione::create(['classe_id' => $o->cattedra->classe_id, 'data' => self::GIORNO, 'ora' => $o->ora, 'docente_id' => $d->id, 'materia_id' => $o->cattedra->materia_id, 'tipo' => 'ordinaria']);
        }
    }

    private function stato(Sciopero $s, Docente $d): object
    {
        return $this->servizio()->persone($s)['d'.$d->id];
    }

    public function test_le_adesioni_le_vede_solo_il_dirigente_e_chi_sceglie_lui(): void
    {
        $s = $this->sciopero();
        foreach (['vicedirigente', 'segreteria', 'docente.italiano'] as $u) {
            $this->come($u);
            foreach (['', '?scheda=personale', '/modifica', '/foglio'] as $p) {
                $this->get("/scioperi/{$s->id}$p")->assertForbidden();
            }
            $this->post('/scioperi', [])->assertForbidden();
            $this->post("/scioperi/{$s->id}/presenze", ['persone' => ['d1'], 'stato' => 'sciopero'])->assertForbidden();
            $this->post("/scioperi/{$s->id}/revoca")->assertForbidden();
            $this->get('/scioperi')->assertOk()->assertDontSee('Nuovo sciopero');
        }
        foreach (['studente1', 'genitore1'] as $u) {
            $this->come($u);
            $this->get('/scioperi')->assertForbidden();
            $this->get("/scioperi/{$s->id}/risposta")->assertForbidden();
        }
        // Il vicedirigente non può darsi l'incarico da solo.
        $vice = User::where('username', 'vicedirigente')->first();
        $dati = ['tipo' => 'scioperi', 'persone' => [$vice->id], 'dal' => today()->format('Y-m-d')];
        $this->come('vicedirigente');
        $this->get('/incarichi/nuovo?tipo=scioperi')->assertOk()->assertDontSee('vede chi aderisce');
        $this->post('/incarichi', $dati)->assertForbidden();
        $this->come('dirigente');
        $this->post('/incarichi', $dati)->assertSessionHasNoErrors();
        $i = Incarico::where('tipo', 'scioperi')->firstOrFail();
        $this->come('vicedirigente');
        $this->get("/scioperi/{$s->id}?scheda=personale")->assertOk();
        $this->delete("/incarichi/{$i->id}")->assertForbidden();
        $this->get('/incarichi')->assertOk()->assertDontSee("incarichi/{$i->id}\"", false);
    }

    public function test_si_risponde_una_volta_e_l_adesione_non_si_cambia(): void
    {
        $s = $this->sciopero();
        $d = $this->docente();
        $this->actingAs($d->user);
        $this->get("/scioperi/{$s->id}/risposta")->assertForbidden();
        $this->assertNotContains('Scioperi', array_column(VociMenu::per($d->user), 'nome'));
        $this->come('dirigente');
        $this->post("/scioperi/{$s->id}/invita")->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14', $s->fresh()->risposte_entro->format('Y-m-d'));
        $this->assertTrue(Avviso::where(['user_id' => $d->user_id, 'evento' => 'sciopero'])->exists());
        $this->assertFalse(Avviso::where('evento', 'sciopero')->whereIn('user_id', User::whereIn('ruolo', ['studente', 'genitore'])->select('id'))->exists());

        $this->actingAs($d->user);
        $this->get("/scioperi/{$s->id}/risposta")->assertOk()->assertSee('non è obbligatorio');
        $this->post("/scioperi/{$s->id}/risposta", ['scelta' => 'indeciso'])->assertSessionHasNoErrors();
        $this->post("/scioperi/{$s->id}/risposta", ['scelta' => 'aderisce'])->assertSessionHasNoErrors();
        $this->post("/scioperi/{$s->id}/risposta", ['scelta' => 'non_aderisce'])->assertSessionHasErrors();
        $this->assertSame('aderisce', $s->risposte()->where('user_id', $d->user_id)->first()->scelta);
        // Cifrata nel database e assente dal registro delle attività.
        $this->assertStringNotContainsString('aderisce', DB::table('sciopero_risposte')->value('scelta'));
        $this->assertFalse(LogAttivita::where('dati', 'like', '%aderisce%')->exists());
        // Finito il tempo non si risponde più.
        $altro = $this->docente(1);
        Carbon::setTestNow('2026-12-15 09:00:00');
        $this->actingAs($altro->user);
        $this->post("/scioperi/{$s->id}/risposta", ['scelta' => 'aderisce'])->assertStatus(422);
        // Dopo gli inviti giorno e personale restano quelli.
        $this->come('dirigente');
        $this->put("/scioperi/{$s->id}", ['data' => '2026-12-18', 'durata' => 'giornata', 'personale' => 'tutti', 'sigle' => 'X', 'assenze_alunni' => 'normali'])->assertSessionHasErrors();
        $this->assertSame(self::GIORNO, $s->fresh()->data->format('Y-m-d'));
    }

    public function test_una_firma_in_giornata_vale_come_presenza_e_il_silenzio_non_e_sciopero(): void
    {
        $s = $this->sciopero();
        [$firma, $tace, $aderisce, $contraddice, $tardi, $malato] = array_map($this->docente(...), range(0, 5));
        $this->servizio()->rispondi($s, $aderisce->user, 'aderisce');
        $this->servizio()->rispondi($s, $contraddice->user, 'aderisce');
        AssenzaDocente::create(['docente_id' => $malato->id, 'dal' => self::GIORNO, 'al' => self::GIORNO, 'motivo' => 'malattia']);
        $this->alGiorno();
        $this->firma($firma);
        $this->firma($contraddice);
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->firma($tardi);
        $this->assertSame('presente', $this->stato($s, $firma)->stato);
        $this->assertSame('verificare', $this->stato($s, $tace)->stato);
        $this->assertSame('sciopero', $this->stato($s, $aderisce)->stato);
        $this->assertSame('verificare', $this->stato($s, $contraddice)->stato);
        $this->assertSame('verificare', $this->stato($s, $tardi)->stato);
        $this->assertStringContainsString('altro giorno', $this->stato($s, $tardi)->nota);
        $this->assertSame('assente', $this->stato($s, $malato)->stato);
        $libero = Docente::where('attivo', true)->whereNotIn('id', app(AssenzeDocenti::class)->lezioni(Carbon::parse(self::GIORNO))->pluck('in_cattedra'))->whereNotIn('id', Disposizione::where('giorno', 4)->select('docente_id'))->get()->first(fn ($d) => $d->inServizio(self::GIORNO));
        if ($libero) {
            $this->assertSame('libero', $this->stato($s, $libero)->stato);
        }
        $this->come('dirigente');
        $this->get("/scioperi/{$s->id}?scheda=personale")->assertOk()->assertSee('Da verificare')->assertSee('ha firmato nel registro');
    }

    public function test_chi_sciopera_lascia_ore_da_coprire_senza_che_si_sappia_il_motivo(): void
    {
        $s = $this->sciopero();
        $d = $this->docente();
        $this->come('dirigente');
        $this->post("/scioperi/{$s->id}/presenze", ['persone' => ['d'.$d->id], 'stato' => 'sciopero'])->assertStatus(422);
        $this->alGiorno('08:30');
        $this->post("/scioperi/{$s->id}/presenze", ['persone' => ['d'.$d->id], 'stato' => 'sciopero'])->assertSessionHasNoErrors();
        $a = AssenzaDocente::where('sciopero_id', $s->id)->firstOrFail();
        $this->assertSame('altro', $a->motivo);
        $this->assertFalse(LogAttivita::where('oggetto_type', 'like', '%AssenzaDocente%')->where('oggetto_id', $a->id)->exists());
        // Le sostituzioni non partono da sole e chi ha il giorno libero non compare.
        $this->get('/sostituzioni?data='.self::GIORNO)->assertOk()->assertSee('Sciopero dei docenti')->assertSee($d->nominativo)->assertDontSee('Genera le sostituzioni');
        $this->post('/sostituzioni/genera', ['data' => self::GIORNO])->assertSessionHasErrors();
        // Un estraneo non trova la parola sciopero accanto al nome.
        $this->come('segreteria');
        $this->get("/docenti/{$d->id}")->assertOk()->assertDontSee('ciopero');
        $this->come('dirigente');
        $this->post("/scioperi/{$s->id}/presenze", ['persone' => ['d'.$d->id], 'stato' => 'presente'])->assertSessionHasNoErrors();
        $this->assertFalse(AssenzaDocente::where('sciopero_id', $s->id)->exists());
    }

    public function test_le_decisioni_per_classe_arrivano_in_agenda_e_la_revoca_le_toglie(): void
    {
        $s = $this->sciopero();
        $righe = $this->servizio()->classi($s);
        $this->assertTrue($righe->every(fn ($r) => $r->ore->every(fn ($x) => $x === 'incerta')));
        [$a, $b] = [$righe[0], $righe[1]];
        $this->come('dirigente');
        $url = "/scioperi/{$s->id}";
        $this->get("$url?scheda=classi")->assertOk()->assertSee($a->classe->nome);
        $this->put("$url/classi", ['classi' => [$a->classe->id => ['decisione' => 'entrata']]])->assertSessionHasErrors();
        $this->put("$url/classi", ['classi' => [$a->classe->id => ['decisione' => 'entrata', 'ora' => $a->ore->keys()->min()]]])->assertSessionHasErrors();
        $this->put("$url/classi", ['classi' => [$a->classe->id => ['decisione' => 'sospesa'], $b->classe->id => ['decisione' => 'uscita', 'ora' => $b->ore->keys()->max() - 1]]])->assertSessionHasNoErrors();
        $this->assertSame(0, VariazioneOrario::where('data', self::GIORNO)->count());
        $this->post("$url/comunica")->assertSessionHasNoErrors();
        $this->assertSame(2, VariazioneOrario::where('data', self::GIORNO)->count());
        $this->assertSame($a->ore->keys()->sort()->values()->all(), VariazioneOrario::oreTolte($a->classe->id)[self::GIORNO]);
        $evento = EventoAgenda::where(['classe_id' => $a->classe->id, 'data' => self::GIORNO, 'titolo' => 'Lezioni sospese'])->firstOrFail();
        $this->post("$url/comunica");
        $this->assertSame(2, VariazioneOrario::where('data', self::GIORNO)->count());

        // Circolare in bozza, senza nomi del personale.
        $this->post("$url/circolare/famiglie")->assertRedirect();
        $c = Circolare::findOrFail($s->fresh()->circolare_famiglie_id);
        $this->assertNull($c->pubblicata_il);
        $this->assertStringContainsString('Sindacato Uno', $c->testo);
        $this->assertStringContainsString('lezioni sospese', $c->testo);
        $this->assertStringNotContainsString($this->docente()->cognome, $c->testo);
        $this->assertEqualsCanonicalizing(['genitori', 'studenti'], $c->regole()->pluck('gruppo')->all());

        $this->post("$url/revoca")->assertSessionHasNoErrors();
        $this->assertSame(0, VariazioneOrario::where('data', self::GIORNO)->count());
        $this->assertNull(EventoAgenda::find($evento->id));
        $this->assertSame('revocato', $s->fresh()->stato);
    }

    public function test_foglio_a3_con_tutti_i_docenti_in_servizio(): void
    {
        $s = $this->sciopero();
        $d = $this->docente();
        $this->servizio()->rispondi($s, $d->user, 'aderisce');
        $fogli = $this->servizio()->foglio($s);
        $html = view('pdf.sciopero_firme', ['s' => $s, 'fogli' => $fogli, 'ata' => $this->servizio()->foglioAta($s)])->render();
        foreach ($this->conLezione()->keys() as $id) {
            $this->assertStringContainsString(e(Docente::find($id)->nominativo), $html);
        }
        $this->assertStringNotContainsStringIgnoringCase('ader', strip_tags($html));
        $this->come('dirigente');
        $pdf = $this->get("/scioperi/{$s->id}/foglio")->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertMatchesRegularExpression('/MediaBox \[0\.000 0\.000 841\.890 1190\.55\d\]/', $pdf);
    }

    public function test_chiusura_numeri_e_cancellazione_dei_nomi(): void
    {
        $s = $this->sciopero(['personale' => 'docenti']);
        $d = $this->docente();
        $this->alGiorno();
        $this->come('dirigente');
        $url = "/scioperi/{$s->id}";
        $this->get("$url?scheda=dati")->assertOk()->assertSee('provvisori');
        $this->post("$url/chiudi")->assertSessionHasErrors();
        $dubbi = $this->servizio()->persone($s)->where('stato', 'verificare')->keys();
        $this->post("$url/presenze", ['persone' => $dubbi->all(), 'stato' => 'presente']);
        $this->post("$url/presenze", ['persone' => ['d'.$d->id], 'stato' => 'sciopero']);
        $this->delete("$url/nominativi")->assertStatus(422);
        $this->post("$url/chiudi", ['trattenute' => '120.50'])->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame(1, $s->totali['personale']['docenti']['sciopero']);
        $this->assertSame(0, $s->totali['personale']['docenti']['verificare']);
        $this->post("$url/presenze", ['persone' => ['d'.$d->id], 'stato' => 'presente'])->assertStatus(422);
        $this->post("$url/notizia")->assertRedirect();
        $this->assertStringContainsString('120,50', $s->fresh()->notizia->testo);
        $this->assertStringNotContainsString($d->cognome, $s->fresh()->notizia->testo);
        $this->assertSame('bozza', $s->fresh()->notizia->stato);
        $this->delete("$url/nominativi")->assertSessionHasNoErrors();
        $this->assertSame(0, $s->presenze()->count() + $s->risposte()->count() + AssenzaDocente::where('sciopero_id', $s->id)->count());
        $this->get("$url?scheda=dati")->assertOk();
        $this->get("$url?scheda=personale")->assertOk()->assertDontSee($d->nominativo);
        // L'adesione passa allo sciopero successivo.
        $this->assertStringContainsString('di adesione', $this->servizio()->precedenti($this->sciopero(['data' => '2027-02-11']))->first());
    }

    public function test_servizi_da_garantire_e_date_vietate(): void
    {
        $s = $this->sciopero();
        $d = $this->docente();
        $this->come('dirigente');
        $this->post("/scioperi/{$s->id}/servizi", ['user_id' => User::where('username', 'studente1')->value('id'), 'servizio' => 'Esami'])->assertStatus(422);
        $this->post("/scioperi/{$s->id}/servizi", ['user_id' => $d->user_id, 'servizio' => 'Scrutini finali'])->assertSessionHasNoErrors();
        $this->post("/scioperi/{$s->id}/invita");
        $this->actingAs($d->user);
        $this->post("/scioperi/{$s->id}/sostituzione")->assertStatus(422);
        $this->post("/scioperi/{$s->id}/risposta", ['scelta' => 'aderisce']);
        $this->post("/scioperi/{$s->id}/sostituzione")->assertSessionHasNoErrors();
        $x = $s->servizi()->first();
        $this->come('dirigente');
        $this->get("/scioperi/{$s->id}?scheda=servizi")->assertOk()->assertSee('Accogli');
        $this->put("/scioperi/{$s->id}/servizi/{$x->id}", ['si' => 1])->assertSessionHasNoErrors();
        $this->assertSame('accolta', $x->fresh()->esito);

        $this->assertNotNull(Scioperi::periodoVietato(Carbon::parse('2026-09-03')));
        $this->assertNull(Scioperi::periodoVietato(Carbon::parse(self::GIORNO)));
    }

    public function test_a_modulo_spento_le_sostituzioni_tornano_normali(): void
    {
        $this->sciopero();
        Impostazione::scrivi('modulo_scioperi', '0');
        $this->assertNull(Scioperi::del(Carbon::parse(self::GIORNO)));
        $this->come('dirigente');
        $this->get('/scioperi')->assertNotFound();
        $this->get('/sostituzioni?data='.self::GIORNO)->assertOk()->assertDontSee('Sciopero dei docenti');
    }
}
