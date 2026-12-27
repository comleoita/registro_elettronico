<?php

namespace Tests\Feature;

use App\Models\Aula;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\TipoRiunione;
use App\Services\Calendario\Impegni;
use Tests\TestCase;

class CalendarioRiunioniTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Riunione::query()->delete(); // Solo le riunioni create dai test.
    }

    private function dati(TipoRiunione $t, array $altri = []): array
    {
        return $altri + ['tipo_id' => $t->id, 'classi' => Classe::correnti()->pluck('classi.id')->all(), 'periodo_id' => anno_corrente()->periodi[0]->id, 'dal' => '2027-01-18', 'al' => '2027-01-29', 'ora_inizio' => '08:00', 'ora_fine' => '19:00', 'durata' => 60, 'insieme' => 5, 'aule' => Aula::where('attiva', true)->pluck('id')->all()];
    }

    private function senzaSovrapposizioni(): void
    {
        $riunioni = Riunione::with('partecipanti')->get();
        foreach ($riunioni as $r) {
            foreach ($riunioni->where('id', '>', $r->id)->where('data', $r->data) as $x) {
                if ($r->inizio < $x->fine && $x->inizio < $r->fine) {
                    $chi = fn ($q) => $q->partecipanti->where('ruolo', '!=', 'dirigente')->pluck('user_id');
                    $this->assertEmpty($chi($r)->intersect($chi($x)));
                    $this->assertNotSame($r->aula_id, $x->aula_id);
                }
            }
            // Nessun docente è a lezione.
            $lezioni = (new Impegni)->carica($r->data, $r->data, riunioni: false);
            foreach ($r->partecipanti->where('ruolo', '!=', 'dirigente') as $p) {
                $this->assertTrue($lezioni->libera($lezioni->persona($p->user_id), $r->data->format('Y-m-d'), Impegni::minuti($r->inizio), Impegni::minuti($r->fine)), "{$p->nome} ha lezione");
            }
        }
    }

    public function test_scrutini_senza_sovrapposizioni_e_visibili_dopo_la_convocazione(): void
    {
        $t = TipoRiunione::where('scrutinio', true)->sole();
        $this->come('docente.arte');
        $this->post('/calendario-riunioni', $this->dati($t))->assertForbidden();
        $this->come('dirigente');
        $this->post('/calendario-riunioni', ['periodo_id' => null] + $this->dati($t))->assertSessionHasErrors('periodo_id');
        $this->post('/calendario-riunioni', $this->dati($t, ['delegato' => 1]))->assertSessionHas('ok')->assertSessionHasNoErrors();
        $this->assertSame(Classe::correnti()->count(), Riunione::count());
        $this->senzaSovrapposizioni();
        // Con la delega presiede il coordinatore e il dirigente resta invitato.
        $r = Riunione::whereHas('classe', fn ($q) => $q->whereNotNull('coordinatore_id'))->with(['partecipanti', 'classe.coordinatore'])->first();
        $this->assertSame($r->classe->coordinatore->user_id, $r->partecipanti->firstWhere('ruolo', 'presidente')->user_id);
        $this->post('/calendario-riunioni', $this->dati($t))->assertSessionHasErrors();
        $this->assertSame(Classe::correnti()->count(), Riunione::count());
        $this->get('/calendario-riunioni?dal=2027-01-01')->assertOk()->assertSee($r->titolo)->assertSee('da convocare');
        $this->get('/calendario-riunioni/stampa?dal=2027-01-01')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->come('docente.arte');
        $this->get('/calendario-riunioni?dal=2027-01-01')->assertOk()->assertDontSee($r->titolo);
        $this->come('dirigente');
        $this->assertSame(0, Scrutinio::count());
        $this->post('/riunioni/convoca', ['riunioni' => [$r->id]])->assertSessionHasNoErrors();
        $this->assertSame([$r->classe_id], Scrutinio::pluck('classe_id')->all());
        $this->come('docente.arte');
        $this->get('/calendario-riunioni?dal=2027-01-01')->assertSee($r->titolo);
        $this->come('dirigente');
        $this->delete('/calendario-riunioni', ['tipo' => $t->id])->assertSessionHas('ok');
        $this->assertSame([$r->id], Riunione::pluck('id')->all());
    }

    public function test_consigli_con_rappresentanti_e_presidenza_del_dirigente(): void
    {
        $this->come('vicedirigente');
        $t = TipoRiunione::firstWhere('nome', 'Consiglio di classe con i rappresentanti');
        $this->post('/calendario-riunioni', $this->dati($t))->assertSessionHas('ok')->assertSessionHasNoErrors();
        $this->senzaSovrapposizioni();
        Riunione::query()->delete();
        // Se presiede il dirigente le riunioni sono una alla volta.
        $this->post('/calendario-riunioni', $this->dati(TipoRiunione::where('scrutinio', true)->sole()))->assertSessionHasNoErrors();
        $r = Riunione::orderBy('data')->orderBy('inizio')->get();
        foreach ($r->skip(1) as $i => $x) {
            $this->assertTrue($r[$i - 1]->data->lt($x->data) || $r[$i - 1]->fine <= $x->inizio);
        }
        // Una riunione di istituto trova da sola il primo orario libero.
        $this->post('/calendario-riunioni', $this->dati(TipoRiunione::firstWhere('nome', 'Collegio dei docenti'), ['aule' => []]))->assertSessionHasNoErrors();
        $this->senzaSovrapposizioni();
    }

    public function test_scrutini_differiti_e_docente_assente(): void
    {
        $t = TipoRiunione::where('scrutinio', true)->sole();
        $finale = anno_corrente()->periodi->firstWhere('finale', true);
        $c = Classe::firstWhere('anno', 3);
        $this->come('dirigente');
        $dati = $this->dati($t, ['integrativo' => 1, 'periodo_id' => $finale->id, 'dal' => '2027-08-30', 'al' => '2027-09-03']);
        $this->post('/calendario-riunioni', $dati)->assertSessionHasErrors();
        $s = Scrutinio::create(['classe_id' => $c->id, 'periodo_id' => $finale->id, 'stato' => 'chiuso', 'chiuso_il' => now()]);
        ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => 13, 'esito' => 'sospeso', 'comportamento' => 8]);
        $d = Docente::whereHas('cattedre', fn ($q) => $q->where('classe_id', $c->id))->first();
        $d->assenze()->create(['dal' => '2027-08-01', 'al' => '2027-09-30', 'motivo' => 'malattia']);
        $this->post('/calendario-riunioni', $dati)->assertSessionHas('ok')->assertSessionHasErrors();
        $r = Riunione::sole();
        $this->assertTrue($r->integrativo);
        $this->assertSame("Scrutinio differito - {$c->nome}", $r->titolo);
        $this->post('/riunioni/convoca', ['riunioni' => [$r->id]]);
        $this->assertSame($r->data->format('Y-m-d'), $s->fresh()->data_integrativo->format('Y-m-d'));
        $this->assertTrue($s->fresh()->chiuso());
        $this->get("/scrutini/{$s->id}/integrativo")->assertOk()->assertSee('vai alla riunione');
    }

    /** Un apostrofo in un ordine del giorno non deve spezzare i dati della pagina. */
    public function test_dati_delle_pagine_leggibili_con_apostrofi(): void
    {
        $this->come('dirigente');
        foreach (['/calendario-riunioni', '/riunioni/nuova'] as $url) {
            preg_match('/data-riunione="([^"]*)"/', $this->get($url)->assertOk()->getContent(), $m);
            $this->assertStringContainsString("'", collect(json_decode(html_entity_decode($m[1], ENT_QUOTES), true))->pluck('odg')->join(' '));
        }
    }
}
