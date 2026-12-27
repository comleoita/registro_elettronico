<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Models\User;
use App\Support\Icone;
use App\Support\VociMenu;
use Tests\TestCase;

class IconeTest extends TestCase
{
    private function registro(): array
    {
        return Icone::simboli('svg/registro.svg', 'reg-');
    }

    private function assertEsiste(array $nomi): void
    {
        $this->assertNotEmpty($nomi);
        $this->assertSame([], array_values(array_diff($nomi, $this->registro())), 'Icone mancanti in svg/registro.svg');
    }

    public function test_le_icone_della_mappa_esistono(): void
    {
        $this->assertEsiste(Icone::usate());
    }

    public function test_le_icone_di_menu_e_scorciatoie_esistono(): void
    {
        foreach (['dirigente', 'docente.italiano', 'genitore1'] as $nome) {
            $u = User::where('username', $nome)->firstOrFail();
            $voci = [...VociMenu::per($u), ...VociMenu::scorciatoie($u)];
            $this->assertEsiste(array_column($voci, 'icona'));
            foreach ($voci as $v) {
                $this->assertEsiste([Icone::per($v['nome'], $v['icona']), ...array_map(Icone::per(...), array_keys($v['voci'] ?? []))]);
            }
        }
    }

    public function test_lo_sprite_e_valido_e_senza_colori_fissi(): void
    {
        $file = file_get_contents(public_path('svg/registro.svg'));
        $this->assertNotFalse(simplexml_load_string($file));
        $this->assertDoesNotMatchRegularExpression('/(fill|stroke|style)=/', $file);
    }

    public function test_le_icone_arrivano_dall_insieme_giusto(): void
    {
        $this->assertMatchesRegularExpression('~/svg/registro\.svg\?v=[0-9a-f]+#reg-studenti$~', Icone::indirizzo('studenti'));
        $this->assertMatchesRegularExpression('~/themes/bootstrap-italia/svg/sprites\.svg\?v=[0-9a-f]+#it-search$~', Icone::indirizzo('search'));
        Impostazione::scrivi('tema', 'tema-non-installato');
        $this->assertMatchesRegularExpression('~/svg/registro\.svg\?v=[0-9a-f]+#reg-studenti$~', Icone::indirizzo('studenti'));
    }

    public function test_home_menu_e_titoli_mostrano_le_icone(): void
    {
        $u = User::where('username', 'dirigente')->firstOrFail();
        $this->actingAs($u)->get('/')->assertOk()->assertSee('#reg-studenti', false)->assertSee('#reg-docenti', false)->assertDontSee('#it-card', false);
        $this->actingAs($u)->get(route('cattedre.index'))->assertOk()->assertSee('icona-titolo', false)->assertSee('#reg-cattedre', false);
    }
}
