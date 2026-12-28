<?php

namespace Tests\Feature;

use App\Models\Avviso;
use App\Models\Docente;
use App\Models\Impostazione;
use App\Models\Protocollo\Attesa;
use App\Models\User;
use App\Services\PostaProtocollo;
use App\Support\FlussoLimitato;
use RuntimeException;
use Tests\TestCase;

/** Casi trovati nella revisione di sicurezza del codice. */
class RevisioneSicurezzaTest extends TestCase
{
    private function cambia(Docente $d, string $cf)
    {
        return $this->put("/docenti/{$d->id}", ['cognome' => $d->cognome, 'nome' => $d->nome, 'codice_fiscale' => $cf, 'attivo' => 1]);
    }

    public function test_il_codice_fiscale_della_dirigenza_lo_cambia_solo_il_dirigente(): void
    {
        $vicario = Docente::whereRelation('user', 'ruolo', 'vicedirigente')->firstOrFail();
        $prima = $vicario->codice_fiscale;
        $this->come('segreteria');
        $this->cambia($vicario, 'RSSMRA80A01H501U')->assertSessionHasErrors('codice_fiscale');
        $this->assertSame($prima, $vicario->fresh()->codice_fiscale);
        $this->cambia($vicario, (string) $prima)->assertSessionHasNoErrors();
        $this->come('dirigente');
        $this->cambia($vicario, 'RSSMRA80A01H501U')->assertSessionHasNoErrors();
        $this->assertSame('RSSMRA80A01H501U', $vicario->fresh()->codice_fiscale);

        // Per un docente basta la segreteria, ma l'interessato riceve un avviso.
        $docente = Docente::whereRelation('user', 'ruolo', 'docente')->firstOrFail();
        $this->come('segreteria');
        $this->cambia($docente, 'RSSMRA80A01F205X')->assertSessionHasNoErrors();
        $this->assertTrue(Avviso::where('user_id', $docente->user_id)->where('titolo', 'like', '%codice fiscale%')->exists());
    }

    public function test_solo_il_dirigente_configura_gli_accessi_esterni(): void
    {
        $this->actingAs(User::where('ruolo', 'vicedirigente')->firstOrFail());
        foreach (['google', 'spid', 'propria', 'cns'] as $f) {
            $this->put("/impostazioni/accessi/$f", ['spid_emittente' => 'https://altro.example'])->assertForbidden();
        }
        $this->assertNull(Impostazione::leggi('spid_emittente'));
        $this->get('/impostazioni/accessi')->assertOk()->assertDontSee('Client ID');
        $this->come('dirigente');
        $this->get('/impostazioni/accessi')->assertOk()->assertSee('Client ID');
    }

    public function test_una_email_non_si_spaccia_per_pec(): void
    {
        $dentro = "From: Ministero <ufficio@ministero.example>\r\nSubject: Atto urgente\r\nMessage-ID: <finto@example.org>\r\n\r\nTesto";
        $eml = fn ($tipo, $id) => "From: Estraneo <estraneo@example.org>\r\nSubject: Prova\r\nMessage-ID: <$id@example.org>\r\nX-Trasporto: $tipo\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"yy\"\r\n\r\n--yy\r\nContent-Type: text/plain\r\n\r\nBusta\r\n--yy\r\nContent-Type: message/rfc822; name=\"postacert.eml\"\r\nContent-Disposition: attachment; filename=\"postacert.eml\"\r\n\r\n$dentro\r\n--yy--\r\n";
        $posta = app(PostaProtocollo::class);
        $a = $posta->messaggio($eml('posta-certificata', 'uno'), 'peo');
        $this->assertSame(['email', 'Estraneo', 'Email'], [$a->dati['mezzo'], $a->dati['corrispondenti'][0]['nome'], $a->dati['tipo_documento']]);
        $b = $posta->messaggio($eml('posta-certificata', 'due'), 'pec');
        $this->assertSame(['pec', 'Ministero', 'PEC'], [$b->dati['mezzo'], $b->dati['corrispondenti'][0]['nome'], $b->dati['tipo_documento']]);
        $c = $posta->messaggio($eml('errore', 'tre'), 'pec');
        $this->assertSame('email', $c->dati['mezzo']);
        $this->come('dirigente');
        $this->get("/protocollo/attese/{$a->id}/file/0/visualizza")->assertOk()->assertSee('Estraneo')->assertDontSee('ufficio@ministero.example');
        $this->assertSame(3, Attesa::whereKey([$a->id, $b->id, $c->id])->count());
    }

    public function test_un_file_compresso_non_supera_il_limite(): void
    {
        $f = new FlussoLimitato(10);
        $f->write('12345');
        $this->assertSame('12345', (string) $f);
        $this->expectException(RuntimeException::class);
        $f->write('1234567');
    }
}
