<?php

namespace Tests\Feature;

use App\Models\AssenzaDocente;
use App\Models\Autorizzazione;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Modulo;
use App\Models\Richiesta;
use App\Models\SupplenzaOraria;
use App\Models\User;
use Tests\TestCase;

/** Venerdì 11/12/2026: Manzi insegna alla 1ª ora in quinta, Benedetti alla 5ª in terza. */
class RichiesteDocentiTest extends TestCase
{
    private const VENERDI = '2026-12-11';

    private function docente(string $cognome): Docente
    {
        return Docente::firstWhere('cognome', $cognome);
    }

    private function url(string $codice): string
    {
        return '/moduli/richieste/nuova/'.Modulo::firstWhere('codice', $codice)->id;
    }

    private function chiede(string $codice, array $dati): Richiesta
    {
        $this->post($this->url($codice), $dati)->assertSessionHasNoErrors();

        return Richiesta::latest('id')->first();
    }

    private function decide(Richiesta $r, string $esito): void
    {
        $this->come('dirigente');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => $esito, 'nota' => 'Nota'])->assertSessionHasNoErrors();
    }

    private function scoperte(string $data = self::VENERDI): array
    {
        $this->come('dirigente');

        return $this->get("/sostituzioni?data=$data")->assertOk()->viewData('righe')->where('stato', 'scoperta')->map(fn ($r) => [$r->ora, $r->docente_assente_id])->values()->all();
    }

    public function test_ferie_accolte_creano_assenza_e_ore_da_coprire(): void
    {
        $manzi = $this->docente('Manzi');
        $this->come('genitore4');
        $this->get($this->url('ferie'))->assertForbidden();
        $this->come('docente.italiano');
        $this->get('/moduli/richieste')->assertOk()->assertSee('Richiesta di ferie')->assertSee('Richiesta di scambio orario');
        foreach (array_diff(Modulo::PERSONALE, ['gita']) as $c) {
            $this->get($this->url($c))->assertOk();
        }
        $this->post($this->url('ferie'), ['dal' => '2026-12-09'])->assertSessionHasErrors('dal');
        $this->post($this->url('ferie'), ['dal' => '2026-12-14', 'al' => '2026-12-11'])->assertSessionHasErrors('al');
        $r = $this->chiede('ferie', ['dal' => self::VENERDI, 'al' => '2026-12-14']);
        $this->post($this->url('permesso'), ['dal' => self::VENERDI, 'ora' => 1, 'risposte' => ['tipo' => 'Altro']])->assertSessionHasErrors('dal');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta'])->assertForbidden();
        $this->assertSame([], $this->scoperte());
        $this->come('segreteria');
        $this->get("/moduli/richieste/{$r->id}")->assertForbidden();

        $this->decide($r, 'accolta');
        $a = AssenzaDocente::where('richiesta_id', $r->id)->sole();
        $this->assertSame([$manzi->id, 'ferie', self::VENERDI, '2026-12-14', null], [$a->docente_id, $a->motivo, $a->dal->format('Y-m-d'), $a->al->format('Y-m-d'), $a->ora_da]);
        $this->assertContains([1, $manzi->id], $this->scoperte());

        $this->decide($r, 'respinta');
        $this->assertDatabaseMissing('assenze_docenti', ['richiesta_id' => $r->id]);
        $this->assertSame([], $this->scoperte());
        $this->decide($r, 'accolta');
        $this->come('docente.italiano');
        $this->post("/moduli/richieste/{$r->id}/annulla")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('assenze_docenti', ['richiesta_id' => $r->id]);
    }

    public function test_permesso_a_ore_scopre_solo_quelle(): void
    {
        $volpi = $this->docente('Volpi');
        $this->come('docente.matematica');
        $risposte = ['tipo' => 'Altro'];
        $this->post($this->url('permesso'), ['dal' => self::VENERDI, 'ora' => 3, 'ora_fine' => 2, 'risposte' => $risposte])->assertSessionHasErrors('ora_fine');
        $r = $this->chiede('permesso', ['dal' => self::VENERDI, 'ora' => 1, 'ora_fine' => 2, 'risposte' => $risposte]);
        // Stesso giorno, altre ore: è ammesso.
        $altra = $this->chiede('permesso', ['dal' => self::VENERDI, 'ora' => 4, 'risposte' => $risposte]);
        $this->come('dirigente');
        $this->post('/moduli/richieste/insieme', ['azione' => 'accolta', 'richieste' => [$r->id, $altra->id]])->assertSessionHasNoErrors();
        $this->assertSame([[1, $volpi->id], [2, $volpi->id], [4, $volpi->id]], $this->scoperte());
        $this->get('/supplenze?data='.self::VENERDI)->assertSee('Dalla 1ª alla 2ª ora');
        // Chi è assente a quell'ora non può fare da supplente.
        $classe = $volpi->cattedre()->first()->classe_id;
        $this->post('/sostituzioni/ore', ['data' => self::VENERDI, 'ora' => 1, 'classe_id' => $classe, 'supplente_id' => $volpi->id])->assertSessionHasErrors();
    }

    public function test_gita_con_la_classe(): void
    {
        $this->come('docente.italiano');
        $manzi = $this->docente('Manzi');
        $classe = $manzi->cattedre()->whereHas('classe', fn ($q) => $q->where('anno', 5))->first()->classe_id;
        // Una sola pratica: la richiesta di gita porta alla stessa scheda da cui poi si raccolgono le adesioni.
        $this->get($this->url('gita'))->assertRedirect('/moduli/autorizzazioni/nuova');
        $this->post('/moduli/autorizzazioni', ['tipo' => 'uscita', 'titolo' => 'Museo', 'dal' => self::VENERDI, 'scadenza' => self::VENERDI, 'testo' => 'Testo', 'classi' => [$classe], 'accompagnatori' => [$manzi->id, $this->docente('Pace')->id]])->assertSessionHasNoErrors();
        $a = Autorizzazione::latest('id')->first();
        $url = "/moduli/autorizzazioni/{$a->id}";
        $this->post("$url/pubblica")->assertSessionHasErrors();
        $this->post("$url/invia")->assertSessionHasNoErrors();
        $this->assertSame('dirigenza', $a->refresh()->approva);
        $this->assertDatabaseMissing('assenze_docenti', ['autorizzazione_id' => $a->id]);
        $this->post("$url/decidi", ['esito' => 'approva'])->assertForbidden();

        $this->come('dirigente');
        $this->get('/')->assertSee('Da approvare: Museo');
        $this->post("$url/decidi", ['esito' => 'respingi'])->assertSessionHasErrors('motivo_rifiuto');
        $this->post("$url/decidi", ['esito' => 'approva'])->assertSessionHasNoErrors();
        $this->assertSame(2, AssenzaDocente::where('autorizzazione_id', $a->id)->count());
        // La classe è fuori con lui: quelle ore non si coprono, le altre sì.
        $righe = $this->get('/sostituzioni?data='.self::VENERDI)->assertOk()->viewData('righe');
        $this->assertSame(['uscita'], $righe->where('classe.id', $classe)->pluck('stato')->unique()->values()->all());

        $this->come('docente.italiano');
        $this->get($url)->assertOk()->assertSee('Avvia la raccolta delle adesioni');
        $this->post("$url/pubblica")->assertSessionHasNoErrors();
        $this->assertNotNull($a->refresh()->pubblicata_il);
    }

    public function test_uscita_breve_approvata_dal_coordinatore_e_soglie_del_dirigente(): void
    {
        $classe = Classe::with('coordinatore.user')->whereNotNull('coordinatore_id')->where('anno', 1)->first();
        $autore = Cattedra::with('docente.user')->where('classe_id', $classe->id)->where('docente_id', '!=', $classe->coordinatore_id)->get()->first(fn ($c) => $c->docente->user && ! $c->docente->user->dirigenza())->docente;
        $dati = ['tipo' => 'uscita', 'titolo' => 'Teatro', 'dal' => '2026-12-18', 'scadenza' => '2026-12-16', 'testo' => 'Testo', 'classi' => [$classe->id], 'accompagnatori' => [$autore->id]];
        $this->actingAs($autore->user)->post('/moduli/autorizzazioni', $dati)->assertSessionHasNoErrors();
        $a = Autorizzazione::latest('id')->first();
        $url = "/moduli/autorizzazioni/{$a->id}";
        $this->post("$url/invia")->assertSessionHasNoErrors();
        $this->assertSame('coordinatore', $a->refresh()->approva);

        $this->actingAs($classe->coordinatore->user);
        $this->get('/')->assertSee('Da approvare: Teatro');
        $this->get('/moduli/autorizzazioni')->assertSee('Teatro');
        $this->get($url)->assertOk()->assertSee('Non approvare');
        $this->post("$url/decidi", ['esito' => 'respingi', 'motivo_rifiuto' => 'Troppo tardi'])->assertSessionHasNoErrors();

        $this->actingAs($autore->user)->get($url)->assertSee('Troppo tardi');
        $this->post("$url/invia")->assertSessionHasNoErrors();
        $this->actingAs($classe->coordinatore->user)->post("$url/decidi", ['esito' => 'approva'])->assertSessionHasNoErrors();
        $this->get('/moduli/autorizzazioni/soglie')->assertForbidden();

        // Se dopo l'approvazione cambia il giorno, va approvata di nuovo.
        $this->actingAs($autore->user)->put($url, ['dal' => '2026-12-17'] + $dati)->assertSessionHasNoErrors();
        $this->assertNull($a->refresh()->approvata_il);
        $this->assertDatabaseMissing('assenze_docenti', ['autorizzazione_id' => $a->id]);

        $this->come('dirigente');
        $this->get('/moduli/autorizzazioni/soglie')->assertOk();
        $this->put('/moduli/autorizzazioni/soglie', ['giorni' => 1, 'accompagnatori' => 1, 'lunga' => 'dirigente', 'breve_pochi' => 'nessuna', 'breve_molti' => 'dirigenza', 'altro' => 'nessuna'])->assertSessionHasNoErrors();
        $this->actingAs($autore->user)->post("$url/pubblica")->assertSessionHasNoErrors();
        $this->assertNotNull($a->refresh()->pubblicata_il);
    }

    public function test_scambio_orario_copre_le_due_ore(): void
    {
        [$manzi, $benedetti] = [$this->docente('Manzi'), $this->docente('Benedetti')];
        $this->come('docente.italiano');
        $dati = ['dal' => self::VENERDI, 'ora' => 1, 'collega_id' => $benedetti->id, 'rende_il' => self::VENERDI, 'rende_ora' => 5, 'risposte' => ['accordo' => 1]];
        $this->post($this->url('scambio'), ['ora' => 5] + $dati)->assertSessionHasErrors('dal');
        $this->post($this->url('scambio'), ['collega_id' => $this->docente('Donati')->id] + $dati)->assertSessionHasErrors('dal');
        $this->post($this->url('scambio'), ['rende_ora' => 6] + $dati)->assertSessionHasErrors('dal');
        $this->post($this->url('scambio'), ['risposte' => []] + $dati)->assertSessionHasErrors('risposte.accordo');
        $r = $this->chiede('scambio', $dati);
        $this->actingAs(User::find($benedetti->user_id));
        $this->get("/moduli/richieste/{$r->id}")->assertOk()->assertSee('Cede la 1ª ora')->assertDontSee('Dichiaro che');
        $this->decide($r, 'accolta');

        $this->assertDatabaseHas('supplenze_orarie', ['richiesta_id' => $r->id, 'ora' => 1, 'docente_assente_id' => $manzi->id, 'supplente_id' => $benedetti->id]);
        $this->assertDatabaseHas('supplenze_orarie', ['richiesta_id' => $r->id, 'ora' => 5, 'docente_assente_id' => $benedetti->id, 'supplente_id' => $manzi->id]);
        $this->assertSame([], $this->scoperte());
        // Se la copertura salta, resta da sostituire solo quell'ora.
        SupplenzaOraria::where('richiesta_id', $r->id)->where('ora', 1)->first()->delete();
        $this->assertSame([[1, $manzi->id]], $this->scoperte());
        $this->decide($r, 'respinta');
        $this->assertDatabaseMissing('supplenze_orarie', ['richiesta_id' => $r->id]);
        $this->assertSame([], $this->scoperte());
    }

    public function test_scambio_non_accolto_se_il_collega_non_e_piu_libero(): void
    {
        $benedetti = $this->docente('Benedetti');
        $this->come('docente.italiano');
        $r = $this->chiede('scambio', ['dal' => self::VENERDI, 'ora' => 1, 'collega_id' => $benedetti->id, 'risposte' => ['accordo' => 1]]);
        AssenzaDocente::create(['docente_id' => $benedetti->id, 'dal' => self::VENERDI, 'al' => self::VENERDI, 'motivo' => 'malattia']);
        $this->come('dirigente');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta'])->assertSessionHasErrors();
        $this->post('/moduli/richieste/insieme', ['azione' => 'accolta', 'richieste' => [$r->id]])->assertSessionHasErrors();
        $this->assertSame('inviata', $r->fresh()->stato);
        $this->assertDatabaseMissing('supplenze_orarie', ['richiesta_id' => $r->id]);
    }

    public function test_supplente_assente_riapre_l_ora(): void
    {
        [$manzi, $benedetti] = [$this->docente('Manzi'), $this->docente('Benedetti')];
        foreach ([$manzi, $benedetti] as $d) {
            AssenzaDocente::create(['docente_id' => $d->id, 'dal' => self::VENERDI, 'al' => self::VENERDI, 'ora_da' => 1, 'ora_a' => 1, 'motivo' => 'malattia']);
        }
        SupplenzaOraria::create(['data' => self::VENERDI, 'ora' => 1, 'classe_id' => $manzi->cattedre()->whereHas('classe', fn ($q) => $q->where('anno', 5))->first()->classe_id, 'docente_assente_id' => $manzi->id, 'supplente_id' => $benedetti->id, 'tipo' => 'disposizione']);
        $this->assertSame([[1, $manzi->id]], $this->scoperte());
    }
}
