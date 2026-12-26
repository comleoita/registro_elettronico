<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Impostazione;
use App\Models\User;
use App\Support\VociMenu;
use Tests\TestCase;

class InterfacciaTest extends TestCase
{
    private function utente(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    public function test_il_menu_a_gruppi_contiene_tutte_le_voci(): void
    {
        foreach (['dirigente', 'vicedirigente', 'segreteria', 'docente.matematica', 'studente1', 'genitore1'] as $n) {
            $u = $this->utente($n);
            $tutte = collect(VociMenu::per($u))->flatMap(fn ($v) => $v['url'] ? [$v['url']] : array_values($v['voci']))->sort()->values()->all();
            $gruppi = collect(VociMenu::gruppi($u));
            $raccolte = $gruppi->flatMap(fn ($g) => $g['url'] ? [$g['url']] : collect($g['colonne'])->flatMap(fn ($c) => array_values($c['voci'])))->sort()->values()->all();
            $this->assertSame($tutte, $raccolte, $n);
            $this->assertLessThanOrEqual(7, $gruppi->count(), $n);
            $this->assertNotEmpty(VociMenu::scorciatoie($u));
        }
    }

    public function test_la_ricerca_mostra_solo_cio_che_si_puo_aprire(): void
    {
        $this->actingAs($this->utente('segreteria'))->getJson('/cerca?q=vol')->assertOk()->assertJsonFragment(['tipo' => 'Docente']);
        $this->actingAs($this->utente('segreteria'))->getJson('/cerca?q=1a')->assertOk()->assertJsonFragment(['tipo' => 'Classe']);
        $this->actingAs($this->utente('segreteria'))->getJson('/cerca?q=a')->assertOk()->assertExactJson([]);

        $docente = $this->utente('docente.matematica');
        $this->actingAs($docente)->getJson('/cerca?q=vol')->assertOk()->assertJsonMissing(['tipo' => 'Docente']);

        // La supplente insegna solo in terza: trova i suoi studenti e non quelli della prima.
        $supplente = $this->utente('docente.supplente');
        foreach ([1 => false, 3 => true] as $anno => $trovato) {
            $alunno = Alunno::get()->first(fn ($a) => $a->classe?->anno === $anno);
            $esito = $this->actingAs($supplente)->getJson('/cerca?q='.urlencode($alunno->nominativo))->assertOk();
            $this->assertSame($trovato, collect($esito->json())->contains('url', route('alunni.show', $alunno)));
        }
        $this->actingAs($this->utente('genitore1'))->getJson('/cerca?q=vol')->assertForbidden();
    }

    public function test_una_pagina_inesistente_risponde_404(): void
    {
        foreach (['bootstrap-italia', 'tema-non-installato'] as $tema) {
            Impostazione::updateOrCreate(['chiave' => 'tema'], ['valore' => $tema]);
            cache()->flush();
            $this->get('/pagina-che-non-esiste')->assertNotFound()->assertSee('Pagina non trovata');
        }
    }
}
