<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\Nota;
use App\Models\Scrutinio;
use App\Models\ScrutinioVoto;
use App\Models\User;
use App\Models\Voto;
use App\Services\Azioni\Famiglia;
use App\Services\Frequenza;
use App\Services\GestoreScrutinio;
use App\Services\ImportaAnagrafica;
use App\Services\Pagella;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Chi passa a un'altra classe durante l'anno non perde voti, assenze, note e pagelle. */
class CambioClasseTest extends TestCase
{
    private Alunno $alunno;

    private Classe $prima;

    private Classe $dopo;

    private int $materia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alunno = User::firstWhere('username', 'studente1')->alunno;
        $this->prima = $this->alunno->classe;
        $materie = $this->prima->cattedre()->with('materia')->get()->filter(fn ($c) => $c->materia->tipo === 'ordinaria' || $c->materia->fa_media)->pluck('materia_id');
        $c = Cattedra::whereIn('materia_id', $materie)->whereIn('classe_id', Classe::correnti()->whereKeyNot($this->prima->id)->pluck('id'))->firstOrFail();
        [$this->dopo, $this->materia] = [$c->classe, $c->materia_id];
        Voto::where('alunno_id', $this->alunno->id)->delete();
        EventoPresenza::where('alunno_id', $this->alunno->id)->delete();
        Nota::query()->delete();
        Voto::create(['alunno_id' => $this->alunno->id, 'classe_id' => $this->prima->id, 'materia_id' => $this->materia, 'docente_id' => $c->docente_id, 'data' => '2026-10-07', 'tipo' => 'scritto', 'valore' => 4, 'peso' => 100, 'descrizione' => 'Prova di prima']);
        EventoPresenza::create(['alunno_id' => $this->alunno->id, 'classe_id' => $this->prima->id, 'data' => '2026-10-08', 'tipo' => 'assenza', 'registrata_da' => 1]);
    }

    private function trasferisce(string $dal = '2026-11-02'): void
    {
        ImportaAnagrafica::iscrivi($this->alunno, $this->dopo, null, Carbon::parse($dal));
        $this->alunno = $this->alunno->fresh();
        $this->assertSame($this->dopo->id, $this->alunno->classe->id);
    }

    public function test_medie_e_assenze_contano_anche_la_classe_di_prima(): void
    {
        Lezione::where('data', '2026-10-08')->delete();
        Lezione::create(['classe_id' => $this->prima->id, 'docente_id' => Voto::latest('id')->first()->docente_id, 'materia_id' => $this->materia, 'data' => '2026-10-08', 'ora' => 1, 'tipo' => 'ordinaria']);
        $ore = app(Frequenza::class)->alunno($this->alunno, $this->prima)['ore'];
        $this->assertGreaterThan(0, $ore);
        $this->trasferisce();
        Voto::create(['alunno_id' => $this->alunno->id, 'classe_id' => $this->dopo->id, 'materia_id' => $this->materia, 'docente_id' => Voto::latest('id')->first()->docente_id, 'data' => '2026-11-20', 'tipo' => 'scritto', 'valore' => 8, 'peso' => 100]);

        $f = app(Frequenza::class)->alunno($this->alunno, $this->dopo);
        $this->assertSame([$ore, 1], [$f['ore'], $f['assenze']]);
        $s = app(GestoreScrutinio::class)->apri($this->dopo, anno_corrente()->periodi[0]);
        $this->assertEquals(6, app(GestoreScrutinio::class)->medie($s, $this->materia)[$this->alunno->id]);
        $this->assertGreaterThanOrEqual(1, app(GestoreScrutinio::class)->oreAssenza($s, $this->materia)[$this->alunno->id] ?? 0);

        // Nella classe di prima non compare più, in quella nuova il voto è in fondo e dice da dove viene.
        $this->come('dirigente');
        $cattedra = Cattedra::where(['classe_id' => $this->dopo->id, 'materia_id' => $this->materia])->first();
        $this->get("/voti/{$cattedra->id}")->assertOk()->assertSee('preso in '.$this->prima->nome)->assertSee('prima del trasferimento');
        $this->get("/voti/classe/{$this->dopo->id}")->assertOk();
        // La giustificazione passa ai docenti della nuova classe.
        $this->get("/registro/{$this->dopo->id}?data=2026-12-10")->assertOk()->assertSee('08/10/2026');
    }

    public function test_la_famiglia_vede_tutto_l_anno_ma_solo_le_note_dei_propri_giorni(): void
    {
        $nota = fn (Classe $c, string $data, string $testo, ?int $a = null) => Nota::create(['classe_id' => $c->id, 'alunno_id' => $a, 'data' => $data, 'tipo' => 'disciplinare', 'testo' => $testo, 'autore_id' => 1]);
        $nota($this->prima, '2026-10-05', 'Nota personale di ottobre', $this->alunno->id);
        $nota($this->prima, '2026-10-06', 'Classe di prima, presente');
        $nota($this->prima, '2026-11-10', 'Classe di prima, già andato');
        $nota($this->dopo, '2026-10-06', 'Classe nuova, non ancora arrivato');
        $nota($this->dopo, '2026-11-10', 'Classe nuova, presente');
        $this->trasferisce();
        $this->come('studente1');
        $url = "/famiglia/{$this->alunno->id}";
        $this->get("$url/voti")->assertOk()->assertSee('Prova di prima');
        $this->get("$url/assenze")->assertOk()->assertSee('08/10/2026');
        $this->get("$url/note")->assertOk()->assertSee('Nota personale di ottobre')->assertSee('Classe di prima, presente')->assertSee('Classe nuova, presente')
            ->assertDontSee('già andato')->assertDontSee('non ancora arrivato');
    }

    public function test_la_pagella_del_primo_periodo_resta_quella_della_classe_di_prima(): void
    {
        $g = app(GestoreScrutinio::class);
        [$primo, $finale] = [anno_corrente()->periodi->firstWhere('finale', false), anno_corrente()->periodi->firstWhere('finale', true)];
        foreach ([[$this->prima, 7], [$this->dopo, 9]] as [$classe, $voto]) {
            $s = $g->apri($classe, $primo);
            $s->update(['stato' => 'chiuso', 'pubblicato_il' => now()]);
        }
        $vecchio = Scrutinio::firstWhere(['classe_id' => $this->prima->id, 'periodo_id' => $primo->id]);
        ScrutinioVoto::create(['scrutinio_id' => $vecchio->id, 'alunno_id' => $this->alunno->id, 'materia_id' => $this->materia, 'definitivo' => 7]);
        $this->travelTo(Carbon::parse('2027-03-10 10:00'));
        $this->trasferisce('2027-02-15');
        $this->come('studente1');
        $letture = app(Famiglia::class)->sezione(request()->setUserResolver(fn () => User::firstWhere('username', 'studente1')), $this->alunno, 'scrutini')['letture'];
        $this->assertSame([$vecchio->id], $letture->where('tipo', 'pagella')->pluck('id')->values()->all());

        $p = app(Pagella::class);
        $dati = $p->dati($g->apri($this->dopo, $finale), collect([$this->alunno]));
        $this->assertSame(7, $p->voto($dati['intermedi'][0], $this->alunno, $this->materia)->definitivo);
    }
}
