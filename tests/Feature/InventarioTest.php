<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Models\Inventario\Registro;
use App\Models\Inventario\Variazione;
use App\Models\User;
use App\Services\Inventario;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class InventarioTest extends TestCase
{
    private function servizio(): Inventario
    {
        return app(Inventario::class);
    }

    private function dirigente(): User
    {
        $u = User::firstWhere('username', 'dirigente');
        $this->actingAs($u);

        return $u;
    }

    private function iscrivi(float $valore = 500, int $quanti = 1, string $data = '2026-01-10')
    {
        return $this->servizio()->iscrivi($this->servizio()->registro('mobili', [], '2026-01-01'), ['nome' => 'Proiettore', 'categoria' => 'Informatica', 'valore' => $valore, 'provenienza' => 'acquisto', 'titolo_provenienza' => 'Fattura 12', 'acquistato_il' => '2024-01-10'], $data, $quanti);
    }

    private function rifiutata(callable $fai, string $testo): void
    {
        try {
            $fai();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($testo, implode(' ', $e->validator->errors()->all()));

            return;
        }
        $this->fail("Doveva essere rifiutata: $testo");
    }

    public function test_numeri_senza_salti_soglia_e_ordine_di_data(): void
    {
        $this->dirigente();
        $this->assertSame([1, 2, 3], $this->iscrivi(quanti: 3)->pluck('numero_inventario')->all());
        $this->rifiutata(fn () => $this->iscrivi(200), 'Fino a 200 euro');
        $this->rifiutata(fn () => $this->iscrivi(data: '2026-01-09'), 'in ordine di data');
        $this->rifiutata(fn () => $this->iscrivi(data: '2099-01-01'), 'futura');
        $this->assertSame([4], $this->iscrivi()->pluck('numero_inventario')->all());
        $this->assertSame(4, Registro::first()->ultimo_numero);
    }

    public function test_i_dati_inventariati_e_le_scritture_non_si_toccano_di_nascosto(): void
    {
        $this->dirigente();
        $b = $this->iscrivi()->first();
        foreach ([fn () => $b->update(['valore' => 1]), fn () => $b->fresh()->delete(), fn () => Variazione::first()->update(['valore' => 1]), fn () => Variazione::first()->delete()] as $fai) {
            try {
                $fai();
                $this->fail('Doveva essere vietato.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        $b = $b->fresh();
        $b->update(['posto' => 'Armadio 3']);
        $this->servizio()->correggi($b, ['valore' => 450, 'nome' => 'Proiettore'], 'prezzo sbagliato', '2026-02-01');
        $this->assertSame(['450.00', '-50.00'], [$b->fresh()->valore, Variazione::latest('id')->first()->variazione]);
    }

    public function test_discarico_per_furto_solo_completo_e_solo_dal_dirigente(): void
    {
        $u = $this->dirigente();
        $b = $this->iscrivi()->first();
        $d = $this->servizio()->preparaDiscarico(collect([$b]), 'furto');
        $this->rifiutata(fn () => $this->servizio()->emettiDiscarico($d, '5', '2026-03-01', $u), 'denuncia');
        $d->update(['motivazione' => 'Furto nella notte', 'responsabilita' => 'esclusa', 'responsabilita_testo' => 'Porte chiuse', 'denuncia' => 'Carabinieri, n. 3', 'relazione_dsga' => 'Relazione']);
        $this->assertSame(['La copia della denuncia fra gli allegati'], $this->servizio()->mancaAlDiscarico($d->fresh()));
        $d->allegati()->create(['nome' => 'denuncia.pdf', 'percorso' => 'x', 'mime' => 'application/pdf', 'dimensione' => 1]);
        $this->servizio()->emettiDiscarico($d->fresh(), '5', '2026-03-01', $u);
        $this->assertNotNull($b->fresh()->dismesso_il);
        $s = $this->servizio()->situazione('2026-02-01', '2026-12-31')->first();
        $this->assertSame([500.0, 0.0, 500.0, 0.0, 0], [$s['inizio'], $s['aumenti'], $s['diminuzioni'], $s['fine'], $s['beni']]);
        $this->assertSame([2], $this->iscrivi(data: '2026-04-01')->pluck('numero_inventario')->all()); // il numero 1 non si riusa
    }

    public function test_rinnovo_apre_un_nuovo_inventario_con_i_valori_ammortizzati(): void
    {
        $this->dirigente();
        $beni = $this->iscrivi(quanti: 2);
        Impostazione::scrivi('inventario_ammortamenti', json_encode(['Informatica' => 20]));
        $this->assertSame(300.0, Inventario::valoreAmmortizzato($beni[0]->fresh(), Carbon::parse('2026-06-01')));
        $x = $this->servizio()->apriRicognizione('rinnovo', ['dal' => '2026-06-01']);
        $this->rifiutata(fn () => $this->servizio()->chiudiRicognizione($x, '2026-06-10'), '2 beni da controllare');
        $x->rilievi()->get()->each->update(['esito' => 'trovato', 'valore_nuovo' => 300]);
        $x->update(['commissione' => ['A', 'B', 'C']]);
        $this->servizio()->chiudiRicognizione($x, '2026-06-10');
        [$vecchio, $nuovo] = Registro::orderBy('id')->get()->all();
        $this->assertNotNull($vecchio->chiuso_il);
        $this->assertSame([$vecchio->id, 2], [$nuovo->precedente_id, $nuovo->ultimo_numero]);
        $s = $this->servizio()->situazione('2026-01-01', '2026-12-31');
        $this->assertSame([[0.0, 0], [600.0, 2]], $s->map(fn ($r) => [$r['fine'], $r['beni']])->all());
        $this->assertSame('2036-06-10', $this->servizio()->scadenze()['rinnovo']->format('Y-m-d'));
    }
}
