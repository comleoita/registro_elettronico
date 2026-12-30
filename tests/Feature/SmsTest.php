<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Models\PreferenzaNotifiche;
use App\Models\User;
use App\Services\Notifiche;
use App\Services\Sms;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsTest extends TestCase
{
    private const DATI = ['sms_url' => 'https://sms.example.org/invia', 'sms_accesso' => 'bearer', 'sms_formato' => 'json', 'sms_campo_numero' => 'to', 'sms_campo_testo' => 'text', 'sms_mittente' => 'Scuola', 'sms_campo_mittente' => 'from', 'sms_massimo' => 2, 'sms_chiave' => 'segretissima', 'sms_eventi' => ['colloquio']];

    public function test_numeri(): void
    {
        foreach (['333 123 4567' => '+393331234567', '0039 3331234567' => '+393331234567', '+41 79 123 45 67' => '+41791234567', '0425 123456' => null, '+390425123456' => null, '' => null] as $n => $atteso) {
            $this->assertSame($atteso, Sms::normalizza($n), $n);
        }
    }

    public function test_solo_la_dirigenza_configura_e_la_chiave_non_si_rilegge(): void
    {
        $this->come('segreteria');
        $this->put('/impostazioni/notifiche/sms', self::DATI)->assertForbidden();
        $this->come('dirigente');
        $this->put('/impostazioni/notifiche/sms', ['sms_url' => 'http://sms.example.org'] + self::DATI)->assertSessionHasErrors('sms_url');
        $this->put('/impostazioni/notifiche/sms', self::DATI)->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('segretissima', (string) Impostazione::where('chiave', 'sms_chiave')->value('valore'));
        $this->get('/impostazioni/notifiche')->assertOk()->assertDontSee('segretissima')->assertSee('Servizio attivo');
        // Un altro indirizzo senza ripetere la chiave la manderebbe a chi non deve averla.
        $this->put('/impostazioni/notifiche/sms', ['sms_url' => 'https://altro.example.org', 'sms_chiave' => ''] + self::DATI)->assertSessionHasErrors('sms_chiave');
        $this->put('/impostazioni/notifiche/sms', ['spegni' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(app(Sms::class)->attivo());
    }

    public function test_parte_solo_a_chi_lo_chiede_e_senza_il_testo(): void
    {
        Http::fake(['sms.example.org/*' => Http::response(['ok' => true])]);
        $this->come('dirigente');
        $this->put('/impostazioni/notifiche/sms', self::DATI)->assertSessionHasNoErrors();
        $u = User::firstWhere('username', 'genitore1');
        $u->genitore->update(['cellulare' => '333 1234567']);
        $avvisa = fn ($evento = 'colloquio') => app(Notifiche::class)->invia([$u->id], $evento, 'Colloquio annullato con Rossi', 'Dettaglio riservato', '/');
        $avvisa();
        Http::assertNothingSent();
        $this->come('genitore1');
        $this->get('/profilo')->assertOk()->assertSee('finisce con 567');
        $this->put('/profilo/notifiche', ['sms' => ['circolare']])->assertSessionHasErrors('sms.0');
        $this->put('/profilo/notifiche', ['sms' => ['colloquio']])->assertSessionHasNoErrors();
        $this->assertSame(['colloquio'], PreferenzaNotifiche::find($u->id)->sms);
        $avvisa();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['to'] === '+393331234567' && $r['from'] === 'Scuola' && $r->hasHeader('Authorization', 'Bearer segretissima') && str_contains($r['text'], 'Novità sui colloqui') && ! str_contains($r['text'], 'Rossi') && ! str_contains($r['text'], 'riservato'));
        $avvisa('comunicazione');
        Http::assertSentCount(1);
        // Oltre il massimo del giorno non parte più nulla.
        $avvisa();
        $avvisa();
        Http::assertSentCount(2);
    }
}
