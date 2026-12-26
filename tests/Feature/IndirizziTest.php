<?php

namespace Tests\Feature;

use App\Models\Cattedra;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Impostazione;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Models\Voto;
use App\Services\CaricaIndirizzi;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndirizziTest extends TestCase
{
    public function test_le_materie_cambiano_con_l_anno_di_corso(): void
    {
        $sca = Indirizzo::firstWhere('codice', 'LI-SCA');
        $prima = $sca->quadro(1)->pluck('materia');
        $terza = $sca->quadro(3)->pluck('materia');
        $this->assertContains('Storia e geografia', $prima);
        $this->assertNotContains('Storia', $prima);
        $this->assertNotContains('Storia e geografia', $terza);
        $this->assertContains('Filosofia', $terza);
        $this->assertSame(['A-41', 'A-40'], $sca->quadro(1)->firstWhere('materia', 'Informatica')->codici());
        $this->assertSame(27, $sca->oreAnno(1));
        $this->assertSame(30, $sca->oreAnno(3));
    }

    public function test_i_quadri_senza_avviso_tornano_con_il_totale(): void
    {
        foreach (Indirizzo::with('materie')->where('gruppo', 'not like', '%professionali%')->where('ordine', '!=', 'primaria')->get() as $i) {
            foreach (range(1, $i->durata()) as $a) {
                if ($i->daVerificare($a)) {
                    continue;
                }
                $ore = $i->materie->sum(fn ($m) => (int) $m->ore($a)) + (int) (explode(' ', (string) $i->autonomia)[$a - 1] ?? 0);
                $this->assertSame($i->oreAnno($a), $ore, "{$i->codice} anno $a");
            }
        }
    }

    public function test_la_classe_sceglie_l_indirizzo_dall_elenco(): void
    {
        $this->come('segreteria');
        $dati = ['anno' => 1, 'sezione' => 'B', 'ordine' => 'secondo_grado', 'ore_settimanali' => 27];
        $this->post('/classi', $dati)->assertSessionHasErrors('indirizzo_id');
        // Le prime del 2026/27 seguono il nuovo ordinamento dei tecnici, le seconde quello precedente.
        $vecchio = Indirizzo::firstWhere('codice', 'TT-INF');
        $nuovo = Indirizzo::firstWhere('codice', 'NT-INF');
        $this->post('/classi', $dati + ['indirizzo_id' => $vecchio->id])->assertSessionHasErrors('indirizzo_id');
        $this->post('/classi', $dati + ['indirizzo_id' => $nuovo->id])->assertSessionHasNoErrors();
        $this->post('/classi', ['anno' => 2] + $dati + ['indirizzo_id' => $nuovo->id])->assertSessionHasErrors('indirizzo_id');
        $this->post('/classi', ['anno' => 2] + $dati + ['indirizzo_id' => $vecchio->id])->assertSessionHasNoErrors();
        $this->assertSame(2, Classe::where('sezione', 'B')->count());
        $this->assertTrue(Materia::where('nome', 'Informatica e reti di comunicazione')->exists());
        $this->get('/classi/'.Classe::where('sezione', 'B')->value('id'))->assertOk()->assertSee('Da assegnare');
    }

    public function test_la_cattedra_rispetta_il_quadro_orario(): void
    {
        $this->come('segreteria');
        [$prima, $terza] = [Classe::firstWhere('anno', 1), Classe::firstWhere('anno', 3)];
        $d = Docente::firstWhere('cognome', 'Ferri');
        $dati = fn ($materia, $classe) => ['docente_id' => $d->id, 'materia_id' => Materia::firstWhere('nome', $materia)->id, 'classi' => [$classe->id], 'tipo' => 'titolare', 'ore_settimanali' => 2];
        $this->post('/cattedre', $dati('Storia', $prima))->assertSessionHasErrors('materia_id');
        $this->post('/cattedre', $dati('Storia e geografia', $terza))->assertSessionHasErrors('materia_id');
        $this->post('/cattedre', $dati('Educazione civica', $prima))->assertSessionHasNoErrors();
        // Classe di concorso non prevista: si assegna, ma con un avviso.
        $this->post('/cattedre', $dati('Matematica', $terza))->assertSessionHas('ok', fn ($m) => str_contains($m, 'non è tra quelle ammesse'));
    }

    public function test_la_scuola_adatta_il_quadro_e_l_aggiornamento_lo_conserva(): void
    {
        $this->come('segreteria');
        $i = Indirizzo::firstWhere('codice', 'LI-SCI');
        $riga = fn ($m, $o, $c) => ['materia' => $m, 'ore' => array_combine(range(1, 5), array_map('strval', $o)), 'classi' => $c];
        $this->put("/indirizzi/{$i->id}", ['nome' => $i->nome, 'righe' => [$riga('Matematica', [5, 5, 4, 4, 4], 'A-27, Z-99')]])->assertSessionHasErrors('righe');
        $this->put("/indirizzi/{$i->id}", ['nome' => $i->nome, 'righe' => [$riga('Matematica', [5, 5, 4, 4, 4], 'a-27'), $riga('Robotica', [2, '', '', '', ''], 'A-41')]])->assertSessionHasNoErrors();
        (new CaricaIndirizzi)->esegui();
        $this->assertSame(['Matematica', 'Robotica'], $i->fresh()->materie->pluck('materia')->all());
        $this->assertTrue(Materia::where('nome', 'Robotica')->exists());
        $this->come('docente.italiano');
        $this->get('/indirizzi')->assertForbidden();
    }

    public static function temi(): array
    {
        return [['bootstrap-italia'], ['tema-non-installato']];
    }

    #[DataProvider('temi')]
    public function test_le_pagine_principali_si_aprono_anche_se_manca_il_tema_scelto(string $tema): void
    {
        Impostazione::scrivi('tema', $tema);
        $this->get('/login')->assertOk()->assertDontSee('SQLSTATE');
        foreach (['dirigente' => ['/', '/registro/1', '/agenda', '/classi/1', '/cattedre', '/indirizzi', '/impostazioni/temi'], 'docente.matematica' => ['/', '/voti', '/voti/'.Cattedra::whereRelation('materia', 'sigla', 'MAT')->value('id')], 'genitore1' => ['/', '/circolari']] as $utente => $pagine) {
            $this->come($utente);
            foreach ($pagine as $p) {
                $this->get($p)->assertOk();
            }
        }
    }

    public function test_termine_per_modificare_i_voti(): void
    {
        $voto = Voto::whereRelation('materia', 'sigla', 'MAT')->where('created_at', '>', now()->subDay())->firstOrFail();
        $dati = ['data' => $voto->data->format('Y-m-d'), 'tipo' => $voto->tipo, 'voto' => '7', 'peso' => 100];
        $this->come('docente.matematica');
        $this->put("/voti/voce/{$voto->id}", $dati)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(7, $voto->fresh()->valore);
        $this->travel(16)->days();
        $this->put("/voti/voce/{$voto->id}", ['voto' => '8'] + $dati)->assertSessionHasErrors();
        $this->assertEquals(7, $voto->fresh()->valore);
        $this->come('dirigente');
        $this->put("/voti/voce/{$voto->id}", ['voto' => '9'] + $dati)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(9, $voto->fresh()->valore);
        Impostazione::scrivi('voti_giorni_modifica', '30');
        $this->come('docente.matematica');
        $this->put("/voti/voce/{$voto->id}", ['voto' => '6'] + $dati)->assertSessionHasNoErrors()->assertRedirect();
        $this->come('docente.inglese');
        $this->put("/voti/voce/{$voto->id}", $dati)->assertForbidden();
    }

    public function test_testo_formattato_senza_codice(): void
    {
        $this->come('dirigente');
        $this->post('/circolari', ['tipo' => 'circolare', 'titolo' => 'Prova', 'testo' => '<p style="text-align:center;position:fixed"><strong>Avviso</strong><script>alert(1)</script><img src=x onerror=alert(1)></p>', 'destinatari' => ['docenti'], 'azione' => 'bozza'])->assertSessionHasNoErrors();
        $testo = Circolare::firstWhere('titolo', 'Prova')->testo;
        $this->assertStringContainsString('<strong>Avviso</strong>', $testo);
        $this->assertStringContainsString('text-align: center', $testo);
        foreach (['script', 'onerror', 'position', '<img'] as $vietato) {
            $this->assertStringNotContainsString($vietato, $testo);
        }
        $this->post('/circolari', ['tipo' => 'circolare', 'titolo' => 'Vuota', 'testo' => '<p>&nbsp;</p>', 'destinatari' => ['docenti']])->assertSessionHasErrors('testo');
    }
}
