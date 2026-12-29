<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\Impostazione;
use App\Models\Sito\Contenuto;
use App\Models\User;
use App\Services\AccessibilitaSito;
use App\Services\Sito;
use App\Support\TestoFormattato;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AccessibilitaSitoTest extends TestCase
{
    private function notizia(string $testo, array $altro = []): Contenuto
    {
        return Contenuto::create($altro + ['tipo' => 'notizia', 'titolo' => 'Notizia di prova', 'testo' => $testo, 'stato' => 'pubblicato']);
    }

    public function test_ogni_pagina_porta_a_dove_segnalare_un_problema(): void
    {
        app(Sito::class)->attiva(true);
        Impostazione::scrivi('istituto_email', 'scuola@example.org');
        $this->get('/')->assertOk()->assertSee(route('sito.accessibilita'));
        $this->get(route('sito.accessibilita'))->assertOk()->assertSee('mailto:scuola@example.org', false)->assertSee('30 giorni')->assertSee('Difensore civico per il digitale');

        Impostazione::scrivi('sito_accessibilita_email', 'accessibile@example.org');
        $this->get(route('sito.accessibilita'))->assertSee('mailto:accessibile@example.org', false)->assertDontSee('mailto:scuola@example.org?', false);

        app(Sito::class)->attiva(false);
        $this->get(route('sito.accessibilita'))->assertNotFound();
    }

    public function test_il_controllo_trova_cio_che_dipende_da_chi_scrive(): void
    {
        $c = new AccessibilitaSito;
        $this->assertSame([], $c->testo('<h2>Orari</h2><p>Leggi <a href="/orari">gli orari della segreteria</a>.</p><h3>Mattina</h3><table><tr><th>Giorno</th></tr><tr><td>Lunedì</td></tr></table>'));
        $this->assertSame([], $c->testo('<h3>Dentro una scheda</h3>', 2));
        $p = implode(' ', $c->testo('<h3>Orari</h3><p><a href="/x">Clicca qui</a> <a href="/y"></a><img src="/a.jpg" alt="IMG_2031.jpg"></p><table><tr><td>a</td></tr><tr><td>b</td></tr></table>'));
        foreach (['salta un livello: usa "Titolo"', '"Clicca qui" non dice dove porta', 'collegamento senza testo', 'non ha una descrizione', 'non ha le intestazioni'] as $x) {
            $this->assertStringContainsString($x, $p);
        }
    }

    public function test_chi_cura_il_sito_vede_i_contenuti_da_correggere(): void
    {
        $buona = $this->notizia('<p>Tutto a posto.</p>', ['titolo' => 'Notizia in ordine']);
        $this->notizia('<p><a href="/x">qui</a></p>', ['titolo' => 'Notizia da sistemare']);
        $this->notizia('<p><a href="/x">qui</a></p>', ['titolo' => 'Ancora in bozza', 'stato' => 'bozza']);
        $this->actingAs(User::firstWhere('ruolo', Ruolo::Dirigente))->get(route('gestione-sito.accessibilita'))->assertOk()
            ->assertSee('Notizia da sistemare')->assertDontSee($buona->titolo)->assertDontSee('Ancora in bozza');
        $this->get(route('gestione-sito.index'))->assertOk()->assertSee('Un contenuto ha qualcosa da correggere');
        $this->actingAs(User::firstWhere('ruolo', Ruolo::Docente))->get(route('gestione-sito.accessibilita'))->assertForbidden();
    }

    public function test_le_scadenze_di_ogni_anno_si_ricordano(): void
    {
        Impostazione::scrivi('sito_accessibilita', 'https://form.agid.gov.it/view/1');
        Impostazione::scrivi('sito_obiettivi', 'https://form.agid.gov.it/view/2');
        $testi = function (string $giorno) {
            Carbon::setTestNow($giorno);

            return implode(' ', array_column(app(Sito::class)->daCompletare(), 'testo'));
        };
        $this->assertStringContainsString('Entro il 23 settembre', $testi('2026-09-10'));
        $this->assertStringNotContainsString('Entro il 23 settembre', $testi('2026-09-24'));
        $this->assertStringContainsString('Entro il 31 marzo', $testi('2027-03-05'));
        $this->assertStringNotContainsString('Entro il 31 marzo', $testi('2027-04-01'));
        Carbon::setTestNow();
    }

    public function test_i_titoli_vuoti_si_tolgono_dai_testi(): void
    {
        $this->assertSame('<p>Uno</p>', TestoFormattato::pulisci('<h3 style="text-align:center">&nbsp;<br></h3><p>Uno</p>', true));
        $this->assertStringContainsString('<h2>Due</h2>', TestoFormattato::pulisci('<h2>Due</h2><p>Uno</p>', true));
    }

    public function test_senza_altre_pagine_il_pulsante_non_e_un_collegamento(): void
    {
        app(Sito::class)->attiva(true);
        foreach (range(1, 13) as $n) {
            $this->notizia('<p>Testo</p>', ['titolo' => "Notizia numero $n"]);
        }
        $this->get('/novita/notizie')->assertOk()->assertSee('<span class="page-link text" aria-disabled="true">Precedente</span>', false)->assertSee('rel="next"', false)->assertDontSee('href="#" rel', false);
    }
}
