<?php

namespace Tests\Feature;

use App\Models\FormazioneLavoro;
use App\Models\Fsl\Percorso;
use Tests\ApiTestCase;

class ApiFormazioneTest extends ApiTestCase
{
    private const DATI = ['titolo' => 'Visita al laboratorio', 'tipo' => 'interna', 'dal' => '2026-11-02', 'al' => '2026-11-03', 'ore' => 5.5];

    public function test_ore_della_classe_con_gli_stessi_permessi_del_sito(): void
    {
        foreach (['docente.scienze', 'segreteria', 'docente.matematica', 'studente25', 'genitore25'] as $chi) {
            $this->errore($this->api($chi, 'POST', 'scuola-lavoro/classi/3/ore', self::DATI + ['alunni' => [25]]), 403, 'non_consentito');
        }
        $this->errore($this->api('docente.matematica', 'GET', 'scuola-lavoro/classi/3'), 403, 'non_consentito');
        $this->errore($this->api('docente.inglese', 'POST', 'scuola-lavoro/classi/3/ore', self::DATI + ['alunni' => [25, 13]]), 422, 'operazione_non_possibile');
        $prima = (int) FormazioneLavoro::where('alunno_id', 25)->sum('minuti');
        $this->api('docente.inglese', 'POST', 'scuola-lavoro/classi/3/ore', self::DATI + ['alunni' => [25, 26]])->assertOk()->assertJsonPath('dati.messaggio', 'Ore registrate per 2 studenti.');
        $this->assertSame($prima + 330, (int) FormazioneLavoro::where('alunno_id', 25)->sum('minuti'));

        $this->assertNotEmpty($this->api('docente.inglese', 'GET', 'scuola-lavoro/classi')->assertOk()->json('dati'));
        $this->assertNotEmpty($this->api('docente.inglese', 'GET', 'scuola-lavoro/classi/3')->assertOk()->json('dati'));
        foreach (['studente25', 'genitore25'] as $chi) {
            $dati = $this->api($chi, 'GET', 'scuola-lavoro/studenti/25')->assertOk()->json('dati');
            $this->assertContains('Visita al laboratorio', array_column($dati['attivita'], 'titolo'));
            $this->errore($this->api($chi, 'GET', 'scuola-lavoro/studenti/13'), 403, 'non_consentito');
        }
    }

    public function test_presenze_proposte_e_convalidate(): void
    {
        $p = Percorso::firstOrFail();
        $p->giornate()->delete();
        $p->update(['chiuso_il' => null]);
        $this->assertTrue((bool) $p->fresh()->firmata, 'Il percorso di esempio ha il patto firmato.');
        $url = "scuola-lavoro/percorsi/$p->id";
        $giorno = ['data' => min(today(), $p->al)->format('Y-m-d'), 'dalle' => '14:00', 'alle' => '18:00'];
        $altro = $p->alunno_id === 13 ? 'studente14' : 'studente13';
        $this->errore($this->api($altro, 'POST', "$url/giornate", $giorno), 403, 'non_consentito');
        $this->api("studente$p->alunno_id", 'POST', "$url/giornate", $giorno)->assertOk();
        $this->errore($this->api("studente$p->alunno_id", 'POST', "$url/giornate", $giorno), 422, 'operazione_non_possibile');
        $this->errore($this->api("studente$p->alunno_id", 'POST', "$url/convalida"), 403, 'non_consentito');
        $this->assertNull($p->giornate()->first()->convalidata_il);
        $this->api('dirigente', 'POST', "$url/convalida")->assertOk()->assertJsonPath('dati.messaggio', 'Una presenza convalidata.');
        $this->assertNotNull($p->giornate()->first()->convalidata_il);
    }
}
