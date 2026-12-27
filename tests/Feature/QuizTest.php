<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Corso;
use App\Models\Corsi\Domanda;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Griglia;
use App\Models\Corsi\Tentativo;
use App\Models\User;
use App\Services\CorrezioneQuiz;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QuizTest extends TestCase
{
    /** Un quiz con tutti i tipi di domanda. */
    private function quiz(array $regole = [], array $altro = []): Elemento
    {
        $e = Corso::find(1)->elementi()->create($altro + ['tipo' => 'quiz', 'titolo' => 'Prova', 'autore_id' => User::firstWhere('username', 'docente.italiano')->id, 'pubblicato_il' => now()->subHour(), 'annunciato_il' => now(), 'scadenza' => now()->addDay(), 'quiz' => $regole + Elemento::QUIZ]);
        foreach ([
            ['scelta', 1, ['opzioni' => [['id' => 'aaa', 'testo' => 'Roma'], ['id' => 'bbb', 'testo' => 'Milano']], 'giuste' => ['aaa']]],
            ['multipla', 2, ['opzioni' => [['id' => 'm1', 'testo' => 'due'], ['id' => 'm2', 'testo' => 'tre'], ['id' => 'm3', 'testo' => 'quattro'], ['id' => 'm4', 'testo' => 'nove']], 'giuste' => ['m1', 'm2']]],
            ['vf', 1, ['giusta' => 'v']],
            ['breve', 1, ['accettate' => ["L'Infinito", 'Infinito']]],
            ['numerica', 1, ['valore' => 3.14, 'tolleranza' => 0.01]],
            ['abbina', 2, ['sinistra' => [['id' => 's1', 'testo' => 'Dante'], ['id' => 's2', 'testo' => 'Manzoni']], 'destra' => [['id' => 'd1', 'testo' => 'Commedia'], ['id' => 'd2', 'testo' => 'Promessi sposi']], 'giuste' => ['s1' => 'd1', 's2' => 'd2']]],
            ['aperta', 2, []],
        ] as $n => [$tipo, $punti, $dati]) {
            $e->domande()->create(['tipo' => $tipo, 'testo' => "<p>Domanda $tipo</p>", 'dati' => $dati, 'punti' => $punti, 'ordine' => $n, 'spiegazione' => "Spiegazione $tipo"]);
        }

        return $e->fresh();
    }

    private function risposte(Elemento $e, array $per): array
    {
        return $e->domande->mapWithKeys(fn ($d) => [$d->id => $per[$d->tipo] ?? null])->all();
    }

    public function test_correzione_di_ogni_tipo(): void
    {
        $e = $this->quiz();
        $q = app(CorrezioneQuiz::class);
        $d = $e->domande->keyBy('tipo');
        $casi = [['scelta', 'aaa', 1.0], ['scelta', 'bbb', 0.0], ['multipla', ['m1', 'm2'], 2.0], ['multipla', ['m1', 'm3'], 0.0], ['multipla', ['m1'], 1.0], ['multipla', ['m1', 'm2', 'm3', 'm4'], 0.0], ['vf', 'v', 1.0], ['vf', 'f', 0.0],
            ['breve', '  l’INFINITO ', 1.0], ['breve', 'Finito', 0.0], ['numerica', '3,14', 1.0], ['numerica', '3.15', 1.0], ['numerica', '3,16', 0.0], ['numerica', 'boh', 0.0],
            ['abbina', ['s1' => 'd1', 's2' => 'd1'], 1.0], ['abbina', ['s1' => 'd1', 's2' => 'd2'], 2.0], ['aperta', 'Testo', null], ['aperta', null, 0.0]];
        foreach ($casi as [$tipo, $risposta, $punti]) {
            $this->assertSame($punti, $q->punteggio($d[$tipo], $q->pulisci($d[$tipo], $risposta)), $tipo.' '.json_encode($risposta));
        }
        // Risposte inventate non passano.
        foreach ([['scelta', 'zzz'], ['scelta', ['aaa']], ['multipla', ['zzz']], ['vf', 'x'], ['abbina', ['s9' => 'd1']], ['breve', ['a']], ['aperta', '   ']] as [$tipo, $risposta]) {
            $this->assertNull($q->pulisci($d[$tipo], $risposta), $tipo);
        }
        $this->assertSame(1200.5, CorrezioneQuiz::numero('1.200,50'));
    }

    public function test_svolgimento_senza_soluzioni_nel_browser(): void
    {
        $e = $this->quiz(['risultati' => 'mano']);
        $this->come('studente1');
        $prima = $this->get("/corsi/elementi/$e->id")->assertOk()->assertSee('Inizia il quiz')->getContent();
        $this->assertStringNotContainsString('Domanda scelta', $prima);
        $this->post("/corsi/elementi/$e->id/inizia")->assertRedirect();
        $t = Tentativo::latest('id')->first();
        $html = $this->get("/corsi/tentativi/$t->id")->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $this->assertStringContainsString('Milano', $html);
        foreach (['Spiegazione', 'giuste', 'accettate', 'Infinito', '3.14', '3,14', 'tolleranza'] as $segreto) {
            $this->assertStringNotContainsString($segreto, $html, "La pagina non deve contenere $segreto");
        }
        $this->assertArrayNotHasKey('dati', $e->domande->first()->toArray());

        $id = $e->domande->keyBy('tipo')->map->id;
        $r = $this->putJson("/corsi/tentativi/$t->id", ['risposte' => [$id['scelta'] => 'aaa', $id['vf'] => 'inventata', 99999 => 'x']])->assertOk();
        $this->assertSame(['salvato', 'secondi'], array_keys($r->json()));
        $this->assertSame([$id['scelta'] => 'aaa'], $t->fresh()->risposte);
        $this->post("/corsi/elementi/$e->id/inizia")->assertRedirect("/corsi/tentativi/$t->id"); // riprende lo stesso
        $this->assertSame(1, $e->tentativi()->count());

        $this->post("/corsi/tentativi/$t->id", ['risposte' => $this->risposte($e, ['scelta' => 'aaa', 'multipla' => ['m1', 'm2'], 'vf' => 'v', 'breve' => 'infinito', 'numerica' => '3,14', 'abbina' => ['s1' => 'd1', 's2' => 'd2'], 'aperta' => 'La mia risposta'])])->assertRedirect("/corsi/elementi/$e->id");
        $t->refresh();
        $this->assertSame([8.0, false], [$t->punti, $t->corretto()]);
        $this->assertSame('consegnata', Consegna::firstWhere(['elemento_id' => $e->id, 'alunno_id' => 1])->stato);
        // Il docente ha scelto di mostrare i risultati alla restituzione.
        $dopo = $this->get("/corsi/elementi/$e->id")->assertOk()->assertDontSee('Risultato')->assertDontSee('Prova di nuovo')->getContent();
        $this->assertStringNotContainsString('Spiegazione', $dopo);
        $this->putJson("/corsi/tentativi/$t->id", ['risposte' => []])->assertStatus(409);
        $this->post("/corsi/elementi/$e->id/inizia")->assertSessionHasErrors('quiz');
        $this->get("/corsi/tentativi/$t->id")->assertRedirect();

        // Il docente legge l'aperta, assegna i punti e restituisce.
        $url = "/corsi/elementi/$e->id/consegne/1";
        $this->come('docente.italiano');
        $this->get($url)->assertOk()->assertSee('La mia risposta')->assertSee('Da leggere');
        $this->put($url, ['azione' => 'salva', 'tentativo' => $t->id, 'punti' => [$id['aperta'] => 5]])->assertSessionHasErrors('punti');
        $this->put($url, ['azione' => 'salva', 'tentativo' => $t->id, 'punti' => [$id['aperta'] => 1]])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('data-proposta="9"', false); // 9 su 10
        $this->put($url, ['azione' => 'restituisci', 'voto' => '9'])->assertSessionHasNoErrors();
        foreach (['studente1', 'genitore1'] as $chi) {
            $this->come($chi);
            $this->get("/corsi/elementi/$e->id?alunno=1")->assertOk()->assertSee('Risultato');
        }
        $this->come('studente2');
        $this->get("/corsi/elementi/$e->id")->assertOk()->assertDontSee('Risultato')->assertDontSee('Domanda scelta');
        $this->get("/corsi/tentativi/$t->id")->assertForbidden();
        $this->come('genitore2');
        $this->post("/corsi/elementi/$e->id/inizia")->assertForbidden();
    }

    public function test_il_tempo_lo_decide_il_server(): void
    {
        $e = $this->quiz(['durata' => 10, 'risultati' => 'subito']);
        $vf = $e->domande->firstWhere('tipo', 'vf')->id;
        $this->come('studente1');
        $this->post("/corsi/elementi/$e->id/inizia");
        $t = Tentativo::latest('id')->first();
        $this->assertSame('10:10', $t->scade_il->format('H:i'));
        $this->putJson("/corsi/tentativi/$t->id", ['risposte' => [$vf => 'f']])->assertOk()->assertJson(['secondi' => 600]);
        Carbon::setTestNow('2026-12-10 10:11:00');
        // Fuori tempo la risposta nuova non conta: resta quella salvata.
        $this->putJson("/corsi/tentativi/$t->id", ['risposte' => [$vf => 'v']])->assertStatus(409);
        $this->post("/corsi/tentativi/$t->id", ['risposte' => [$vf => 'v']]);
        $t->refresh();
        $this->assertSame('f', $t->risposte[$vf]);
        $this->assertSame('10:10', $t->consegnato_il->format('H:i'));

        // Chi chiude la pagina consegna lo stesso allo scadere, con il lavoro automatico.
        $this->come('studente2');
        $this->post("/corsi/elementi/$e->id/inizia");
        $t2 = Tentativo::latest('id')->first();
        Carbon::setTestNow('2026-12-10 11:00:00');
        $this->artisan('registro:corsi');
        $this->assertNotNull($t2->fresh()->consegnato_il);
        // Senza ritardi il tempo non supera la scadenza.
        $e->update(['ritardi' => false, 'scadenza' => '2026-12-10 11:04:00']);
        $this->come('studente3');
        $this->post("/corsi/elementi/$e->id/inizia");
        $this->assertSame('11:04', Tentativo::latest('id')->first()->scade_il->format('H:i'));
        Carbon::setTestNow('2026-12-10 11:30:00');
        $this->come('studente4');
        $this->post("/corsi/elementi/$e->id/inizia")->assertSessionHasErrors('quiz');
    }

    public function test_tentativi_e_risposte_giuste(): void
    {
        $e = $this->quiz(['tentativi' => 2, 'risultati' => 'subito', 'corrette' => true]);
        $this->come('studente1');
        $svolgi = function (array $r) use ($e) {
            $this->post("/corsi/elementi/$e->id/inizia")->assertSessionHasNoErrors();
            $t = Tentativo::latest('id')->first();
            $this->post("/corsi/tentativi/$t->id", ['risposte' => $this->risposte($e, $r)]);

            return $t->fresh();
        };
        $primo = $svolgi(['scelta' => 'aaa', 'vf' => 'v']);
        // Finché può riprovare vede i punti, non le soluzioni.
        $this->get("/corsi/elementi/$e->id")->assertSee('Risultato')->assertSee('Prova di nuovo')->assertDontSee('Promessi sposi')->assertDontSee('Spiegazione');
        $svolgi(['scelta' => 'bbb']);
        $this->get("/corsi/elementi/$e->id")->assertSee('Promessi sposi')->assertSee('Spiegazione')->assertDontSee('Prova di nuovo');
        $this->assertSame($primo->id, app(CorrezioneQuiz::class)->migliore($e->tentativi()->get())->id);
        $this->post("/corsi/elementi/$e->id/inizia")->assertSessionHasErrors('quiz');
        $this->come('docente.italiano');
        $this->post("/corsi/elementi/$e->id/consegne/1/tentativo")->assertSessionHasNoErrors();
        $this->come('studente1');
        $this->get("/corsi/elementi/$e->id")->assertSee('Prova di nuovo')->assertDontSee('Spiegazione');
        $svolgi([]);
        $this->assertSame(3, $e->tentativi()->count());
        $this->post("/corsi/elementi/$e->id/consegne/1/tentativo")->assertForbidden();
    }

    public function test_ordine_casuale_ma_stabile(): void
    {
        $e = $this->quiz();
        $q = app(CorrezioneQuiz::class);
        $t = new Tentativo(['seme' => 12345]);
        $t->setRelation('elemento', $e);
        $this->assertSame($q->domande($t)->pluck('id')->all(), $q->domande($t)->pluck('id')->all());
        $ordini = collect(range(1, 20))->map(fn ($s) => $q->domande((new Tentativo(['seme' => $s]))->setRelation('elemento', $e))->pluck('id')->join(','))->unique();
        $this->assertGreaterThan(5, $ordini->count());
        $e->quiz = ['casuale' => false] + $e->quiz;
        $this->assertSame($e->domande->pluck('id')->all(), $q->domande($t)->pluck('id')->all());
    }

    public function test_costruzione_del_quiz_e_archivio(): void
    {
        $this->come('docente.italiano');
        $this->post('/corsi/1/elementi', ['tipo' => 'quiz', 'titolo' => 'Nuovo', 'pubblica' => 'ora', 'destinatari' => 'tutti', 'quiz' => ['tentativi' => 1, 'risultati' => 'scadenza']])->assertSessionHasErrors('scadenza');
        $this->post('/corsi/1/elementi', ['tipo' => 'quiz', 'titolo' => 'Nuovo', 'pubblica' => 'ora', 'destinatari' => 'tutti', 'quiz' => ['tentativi' => 1]])->assertSessionHasNoErrors();
        $e = Elemento::latest('id')->first();
        $this->assertNull($e->pubblicato_il, 'Un quiz nasce in bozza');
        $this->post("/corsi/elementi/$e->id/pubblica", ['quando' => 'ora'])->assertSessionHasErrors();
        $url = "/corsi/elementi/$e->id/domande";
        foreach (array_keys(Domanda::TIPI) as $tipo) {
            $this->get("$url/nuova?tipo=$tipo")->assertOk();
        }
        $base = ['testo' => '<p>Quanto fa?</p>', 'punti' => 1];
        foreach ([['tipo' => 'scelta', 'opzioni' => [['testo' => 'a', 'giusta' => 1]]], ['tipo' => 'scelta', 'opzioni' => [['testo' => 'a'], ['testo' => 'b']]], ['tipo' => 'scelta', 'opzioni' => [['testo' => 'a', 'giusta' => 1], ['testo' => 'b', 'giusta' => 1]]], ['tipo' => 'multipla', 'opzioni' => [['testo' => 'a', 'giusta' => 1], ['testo' => 'A']]], ['tipo' => 'vf'], ['tipo' => 'breve'], ['tipo' => 'numerica', 'valore' => 'x'], ['tipo' => 'abbina', 'coppie' => [['sinistra' => 'a', 'destra' => 'b']]]] as $x) {
            $this->post($url, $x + $base)->assertSessionHasErrors('domanda');
        }
        foreach ([['tipo' => 'scelta', 'opzioni' => [['testo' => '4', 'giusta' => 1], ['testo' => '5'], ['testo' => '']], 'in_archivio' => 1], ['tipo' => 'multipla', 'opzioni' => [['testo' => 'a', 'giusta' => 1], ['testo' => 'b', 'giusta' => 1], ['testo' => 'c']]], ['tipo' => 'vf', 'giusta' => 'f'], ['tipo' => 'breve', 'accettate' => "uno\ndue"], ['tipo' => 'numerica', 'valore' => '-2,5', 'tolleranza' => '0,1'], ['tipo' => 'abbina', 'coppie' => [['sinistra' => 'a', 'destra' => 'x'], ['sinistra' => 'b', 'destra' => 'x'], ['sinistra' => 'c', 'destra' => '7']]], ['tipo' => 'aperta']] as $x) {
            $this->post($url, $x + $base)->assertSessionHasNoErrors();
        }
        $domande = $e->domande()->get();
        $this->assertCount(7, $domande);
        $this->assertSame(-2.5, (float) $domande[4]->dati['valore']);
        $this->assertCount(2, $domande[5]->dati['destra']);
        $this->get($url)->assertOk()->assertSee('uno oppure due');
        foreach ($domande as $d) {
            $this->get("/corsi/domande/$d->id")->assertOk();
        }
        $archivio = Domanda::whereNull('elemento_id')->sole();
        $this->post("$url/archivio", ['domande' => [$archivio->id]])->assertSessionHasNoErrors();
        $this->assertSame(8, $e->domande()->count());
        $this->post("/corsi/domande/{$domande[1]->id}/sposta", ['verso' => 'su']);
        $this->assertSame($domande[1]->id, $e->domande()->first()->id);
        $this->delete("/corsi/domande/{$domande[6]->id}")->assertSessionHas('ok');

        // I colleghi vedono solo le domande condivise della loro materia, e non le modificano.
        $collega = $this->come('docente.lettere');
        $this->get("/corsi/domande/$archivio->id")->assertForbidden();
        $this->assertFalse(Domanda::archivio($collega)->whereKey($archivio->id)->exists());
        $archivio->update(['condivisa' => true, 'materia_id' => $collega->cattedreAttive()->first()->materia_id]);
        $this->assertTrue(Domanda::archivio($collega)->whereKey($archivio->id)->exists());
        $this->put("/corsi/domande/$archivio->id", ['punti' => 2, 'testo' => 'x'])->assertForbidden();

        $this->come('studente1');
        $this->get($url)->assertForbidden();
        $this->get("/corsi/domande/$archivio->id")->assertForbidden();
        $this->get('/corsi/domande')->assertForbidden();
        $this->come('docente.italiano');
        $this->post("/corsi/elementi/$e->id/pubblica", ['quando' => 'ora'])->assertSessionHasNoErrors();
        $this->come('studente1');
        $this->post("/corsi/elementi/$e->id/inizia")->assertRedirect();
        $this->come('docente.italiano');
        $this->get($url)->assertOk()->assertSee('non si possono più cambiare');
        $this->post($url, ['tipo' => 'aperta'] + $base)->assertStatus(422);
        $this->delete("/corsi/domande/{$domande[0]->id}")->assertStatus(422);
        $this->post("/corsi/elementi/$e->id/pubblica", ['quando' => 'bozza'])->assertSessionHasErrors();
    }

    public function test_griglie_personali(): void
    {
        $this->come('docente.italiano');
        $dati = ['nome' => 'Esposizione', 'livelli' => [['nome' => 'Basso', 'punti' => 1], ['nome' => 'Alto', 'punti' => 2]], 'criteri' => [['nome' => 'Chiarezza'], ['nome' => '']]];
        $this->post('/corsi/griglie', ['criteri' => [['nome' => '']]] + $dati)->assertSessionHasErrors('criteri');
        $this->post('/corsi/griglie', $dati)->assertSessionHasNoErrors();
        $g = Griglia::latest('id')->first();
        $this->assertCount(1, $g->dati['criteri']);
        $this->get("/corsi/griglie/$g->id")->assertOk();
        $this->come('docente.matematica');
        $this->get("/corsi/griglie/$g->id")->assertForbidden();
        $this->delete("/corsi/griglie/$g->id")->assertForbidden();
        $this->assertSame(12, Alunno::whereHas('iscrizioneCorrente', fn ($q) => $q->where('classe_id', 1))->count());
    }
}
