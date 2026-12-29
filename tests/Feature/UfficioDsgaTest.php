<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\Classe;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\ScadenzaDsga;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\User;
use App\Services\GestoreScrutinio;
use App\Services\UfficioDsga;
use App\Support\VociMenu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Ruolo e pagina di lavoro del DSGA; tabellone degli esiti da affiggere. */
class UfficioDsgaTest extends TestCase
{
    public function test_chi_apre_l_ufficio(): void
    {
        foreach (['dsga' => 200, 'dirigente' => 200, 'vicedirigente' => 200, 'segreteria' => 403, 'docente.arte' => 403, 'studente1' => 403, 'genitore1' => 403] as $chi => $stato) {
            $this->come($chi);
            $this->get('/ufficio-dsga')->assertStatus($stato);
        }
        // Il vicedirigente legge soltanto.
        $this->come('vicedirigente');
        $this->post('/ufficio-dsga/scadenze', ['titolo' => 'Prova', 'scadenza' => '2027-01-10'])->assertForbidden();
        // Chi sostituisce il DSGA lavora al suo posto, anche se è un collaboratore.
        $u = User::firstWhere('username', 'segreteria');
        Incarico::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => 'sostituto_consegnatario', 'user_id' => $u->id, 'dal' => '2026-09-01']);
        $this->come('segreteria');
        $this->get('/ufficio-dsga')->assertOk()->assertSee('Contabile Ada');
        $u->update(['ruolo' => Ruolo::Ata]);
        $this->come('segreteria');
        $this->get('/ufficio-dsga')->assertOk()->assertDontSee(route('utenti.index'));
        $this->get('/utenti')->assertForbidden();
    }

    public function test_il_dsga_ha_i_permessi_della_segreteria_e_tiene_gli_inventari(): void
    {
        $u = $this->come('dsga');
        $this->assertTrue($u->segreteria() && $u->gestione() && $u->tieneInventario() && $u->gestisceProtocollo());
        $this->assertFalse($u->dirigenza());
        $this->assertFalse(User::firstWhere('username', 'segreteria')->tieneInventario());
        $this->assertSame('Ufficio del DSGA', VociMenu::gruppi($u)[0]['nome']);
        $this->get('/')->assertOk();
        foreach (app(UfficioDsga::class)->compiti($u) as $c) {
            foreach ($c['voci'] as $nome => $url) {
                $this->assertSame(200, $this->get($url)->status(), $nome);
            }
        }
        $this->assertSame('Contabile Ada', nome_dsga());
        $this->assertArrayNotHasKey('dsga', Incarico::TIPI);
    }

    public function test_con_i_moduli_spenti_la_pagina_funziona(): void
    {
        foreach (['magazzino', 'protocollo', 'fsl', 'registro'] as $m) {
            Impostazione::scrivi("modulo_$m", '0');
        }
        $u = $this->come('dsga');
        $this->get('/ufficio-dsga')->assertOk()->assertDontSee('/magazzino')->assertDontSee('/protocollo');
        foreach (app(UfficioDsga::class)->compiti($u) as $c) {
            foreach ($c['voci'] as $nome => $url) {
                $this->assertSame(200, $this->get($url)->status(), $nome);
            }
        }
    }

    public function test_creazione_e_nomina(): void
    {
        $dati = ['cognome' => 'Quarantotto', 'nome' => 'Elsa', 'codice_fiscale' => $this->fiscale('Quarantotto', 'Elsa', '1975-02-02', 'F'), 'ruolo' => 'dsga'];
        $this->come('segreteria');
        $this->post('/utenti', $dati)->assertForbidden();
        $this->come('dirigente');
        $this->post('/utenti', $dati)->assertSessionHasNoErrors();
        $this->assertSame(Ruolo::Dsga, User::firstWhere('cognome', 'Quarantotto')->ruolo);
        $segreteria = User::firstWhere('username', 'segreteria');
        $this->post("/utenti/{$segreteria->id}/ruolo", ['ruolo' => 'dsga'])->assertSessionHasNoErrors();
        $this->assertTrue($segreteria->fresh()->dsga());
        $this->post("/utenti/{$segreteria->id}/ruolo", ['ruolo' => 'segreteria']);
        $this->assertFalse($segreteria->fresh()->dsga());
        // Un docente o uno studente non diventano DSGA, e il personale ATA non diventa vicedirigente.
        foreach ([['docente.arte', 'dsga'], ['studente1', 'dsga'], ['segreteria', 'vicedirigente']] as [$chi, $ruolo]) {
            $this->post('/utenti/'.User::firstWhere('username', $chi)->id.'/ruolo', ['ruolo' => $ruolo])->assertStatus(422);
        }
        foreach (['vicedirigente', 'segreteria', 'dsga'] as $chi) {
            $this->come($chi);
            $this->post("/utenti/{$segreteria->id}/ruolo", ['ruolo' => 'dsga'])->assertForbidden();
        }
        // La segreteria non cambia la password del DSGA.
        $this->come('segreteria');
        $this->post('/utenti/'.User::firstWhere('username', 'dsga')->id.'/password')->assertForbidden();
    }

    public function test_scadenze(): void
    {
        $this->come('dsga');
        $aperte = fn () => app(UfficioDsga::class)->scadenze()->whereNull('fatto_il');
        // 10 dicembre 2026: il termine del 30 novembre è passato da poco, il resto è nell'anno che viene.
        $this->assertSame('2026-11-30', $aperte()->first()->scadenza->format('Y-m-d'));
        $this->assertCount(8, $aperte());
        $this->get('/ufficio-dsga')->assertOk()->assertSee('scaduta')->assertSee('Conto consuntivo');
        $this->post('/ufficio-dsga/scadenze/fatta', ['chiave' => 'programma', 'anno' => 2026])->assertSessionHasNoErrors();
        $this->assertCount(7, $aperte());
        $this->post('/ufficio-dsga/scadenze', ['chiave' => 'consuntivo', 'anno' => 2027, 'scadenza' => '2027-04-15', 'note' => 'Nota del Ministero'])->assertSessionHasNoErrors();
        $x = ScadenzaDsga::firstWhere('chiave', 'consuntivo');
        $this->assertSame('2027-04-15', $aperte()->firstWhere('chiave', 'consuntivo')->scadenza->format('Y-m-d'));
        $this->delete("/ufficio-dsga/scadenze/{$x->id}");
        $this->assertSame('2027-03-15', $aperte()->firstWhere('chiave', 'consuntivo')->scadenza->format('Y-m-d'));
        $this->post('/ufficio-dsga/scadenze', ['titolo' => 'Rinnovo assicurazione', 'scadenza' => '2026-12-20'])->assertSessionHasNoErrors();
        $mia = ScadenzaDsga::firstWhere('titolo', 'Rinnovo assicurazione');
        $this->post('/ufficio-dsga/scadenze', ['id' => $mia->id, 'titolo' => 'Rinnovo polizza', 'scadenza' => '2026-12-22']);
        $this->assertSame('Rinnovo polizza', $mia->fresh()->titolo);
        $this->post('/ufficio-dsga/scadenze', ['chiave' => 'inventata', 'anno' => 2027, 'scadenza' => '2027-01-01'])->assertSessionHasErrors('chiave');
        $this->post('/ufficio-dsga/scadenze', ['scadenza' => '2027-01-01'])->assertSessionHasErrors('titolo');
    }

    public function test_chi_aveva_l_incarico_diventa_dsga(): void
    {
        $u = User::firstWhere('username', 'segreteria');
        $id = DB::table('incarichi')->insertGetId(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => 'dsga', 'user_id' => $u->id, 'dal' => '2026-09-01', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('impostazioni')->insert(['chiave' => 'due_fattori_ruoli', 'valore' => 'dirigente,segreteria']);
        Schema::drop('dsga_scadenze');
        (require database_path('migrations/2027_01_23_000100_dsga_come_ruolo.php'))->up();
        $this->assertTrue($u->fresh()->dsga());
        $i = Incarico::find($id);
        $this->assertSame(['altro', 'DSGA', false], [$i->tipo, $i->nome, $i->attivo()]);
        $this->assertSame('dirigente,segreteria,dsga', DB::table('impostazioni')->where('chiave', 'due_fattori_ruoli')->value('valore'));
    }

    public function test_tabellone_degli_esiti_senza_voti(): void
    {
        $finale = anno_corrente()->periodi()->where('finale', true)->firstOrFail();
        $classe = Classe::correnti()->where('anno', 3)->firstOrFail();
        $s = Scrutinio::firstOrCreate(['classe_id' => $classe->id, 'periodo_id' => $finale->id]);
        $alunni = app(GestoreScrutinio::class)->alunni($s)->values();
        foreach (['ammesso', 'non_ammesso', 'sospeso', 'non_validato', 'estero'] as $i => $esito) {
            ScrutinioEsito::updateOrCreate(['scrutinio_id' => $s->id, 'alunno_id' => $alunni[$i]->id], ['esito' => $esito, 'comportamento' => 9, 'credito' => $i ? null : 11]);
        }
        $url = "/scrutini/{$s->id}/stampa/esiti";
        $this->come('dirigente');
        $s->update(['stato' => 'aperto']);
        $this->get($url)->assertStatus(422);
        $s->update(['stato' => 'chiuso', 'chiuso_il' => now()]);
        // Dirigenza, segreteria, DSGA e docenti della classe; non gli altri docenti né le famiglie.
        $docente = $classe->cattedre()->with('docente.user')->get()->pluck('docente.user')->filter()->first();
        foreach (['dirigente', 'vicedirigente', 'segreteria', 'dsga', $docente->username] as $chi) {
            $this->come($chi);
            $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->get("/scrutini/{$s->id}")->assertOk()->assertSee('Tabellone da affiggere');
        }
        $this->come('dirigente');
        $this->get('/scrutini')->assertOk()->assertSee('Esiti da affiggere');
        foreach (['studente1', 'genitore1'] as $chi) {
            $this->come($chi);
            $this->get($url)->assertForbidden();
        }
        $this->come('dirigente');
        $righe = null;
        $finto = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $finto->shouldReceive('download')->andReturn(new Response('ok'));
        Pdf::shouldReceive('loadView')->andReturnUsing(function ($vista, $dati) use (&$righe, $finto) {
            $righe = $dati['righe'];
            $this->assertSame('pdf.esiti', $vista);

            return $finto;
        });
        $this->get($url)->assertOk();
        $this->assertSame(['Ammesso', 'Non ammesso', 'Sospensione del giudizio', 'Non ammesso', 'Valutazione al rientro'], $righe->take(5)->pluck('esito')->all());
        $this->assertSame(['nome', 'esito'], array_keys($righe[0]));
        // Solo dopo la chiusura dello scrutinio differito compare l'esito definitivo.
        ScrutinioEsito::where(['scrutinio_id' => $s->id, 'esito' => 'sospeso'])->update(['esito_integrativo' => 'ammesso']);
        $this->get($url);
        $this->assertSame('Sospensione del giudizio', $righe[2]['esito']);
        $s->update(['integrativo_chiuso_il' => now()]);
        $this->get($url);
        $this->assertSame('Ammesso', $righe[2]['esito']);
    }
}
