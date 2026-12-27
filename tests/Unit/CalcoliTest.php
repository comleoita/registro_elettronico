<?php

namespace Tests\Unit;

use App\Support\CodiceFiscale;
use App\Support\CreditoScolastico;
use App\Support\Valutazione;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CalcoliTest extends TestCase
{
    #[DataProvider('voti')]
    public function test_interpreta_i_voti(string $testo, ?float $atteso): void
    {
        $this->assertSame($atteso, Valutazione::interpreta($testo));
    }

    public static function voti(): array
    {
        return [['7', 7.0], ['7+', 7.25], ['7-', 6.75], ['7½', 7.5], ['7,5', 7.5], ['10', 10.0], ['10+', null], ['0', null], ['11', null], ['abc', null], ['1-', null]];
    }

    public function test_formatta_e_media_pesata(): void
    {
        $this->assertSame('7-', Valutazione::formatta(6.75));
        $this->assertSame('7½', Valutazione::formatta(7.5));
        $this->assertSame('6,3', Valutazione::formatta(6.3));
        $voti = collect([(object) ['valore' => 8.0, 'peso' => 100], (object) ['valore' => 5.0, 'peso' => 50], (object) ['valore' => 2.0, 'peso' => 0], (object) ['valore' => null, 'peso' => 100]]);
        $this->assertSame(7.0, Valutazione::media($voti));
        $this->assertSame(6, Valutazione::arrotonda(5.5));
        $this->assertSame(5, Valutazione::arrotonda(5.49));
    }

    public function test_bande_del_credito(): void
    {
        $this->assertSame([7, 8], CreditoScolastico::banda(3, 6.0));
        $this->assertSame([8, 9], CreditoScolastico::banda(3, 6.01));
        $this->assertSame([11, 12], CreditoScolastico::banda(4, 8.5));
        $this->assertSame([7, 8], CreditoScolastico::banda(5, 5.9));
        $this->assertSame([14, 15], CreditoScolastico::banda(5, 9.5));
        $this->assertNull(CreditoScolastico::banda(3, 5.9));
        $this->assertNull(CreditoScolastico::banda(2, 8.0));
    }

    public function test_massimo_del_credito_solo_con_nove_in_comportamento(): void
    {
        $this->assertSame(9, CreditoScolastico::massimo(3, 6.6, 9));
        $this->assertSame(8, CreditoScolastico::massimo(3, 6.6, 8));
        $this->assertSame(9, CreditoScolastico::proposta(3, 6.6, 9, true));
        $this->assertSame(8, CreditoScolastico::proposta(3, 6.6, 9, false));
        $this->assertSame(8, CreditoScolastico::proposta(3, 6.4, 8, true));
        $this->assertTrue(CreditoScolastico::decimale(6.5));
        $this->assertFalse(CreditoScolastico::decimale(6.49));
    }

    public function test_codice_fiscale(): void
    {
        $this->assertTrue(CodiceFiscale::valido('RSSMRA85T10A562S'));
        $this->assertFalse(CodiceFiscale::valido('RSSMRA85T10A562X'));
        $this->assertFalse(CodiceFiscale::valido('RSSMRA'));
    }
}
