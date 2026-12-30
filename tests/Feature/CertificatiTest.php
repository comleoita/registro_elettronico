<?php

namespace Tests\Feature;

use App\Mail\Lettera;
use App\Models\Alunno;
use App\Models\Certificato;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\EsameStato;
use App\Models\Impostazione;
use App\Models\Protocollo\Registrazione;
use App\Models\Scrutinio;
use App\Models\User;
use App\Services\Certificati;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Certificati della segreteria: registro numerato, diciture di legge, esami di Stato. */
class CertificatiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function studente(): Alunno
    {
        $a = User::firstWhere('username', 'studente1')->alunno;
        $a->update(['data_nascita' => '2010-05-03', 'luogo_nascita' => 'Forlì', 'provincia_nascita' => 'FC', 'sesso' => 'F', 'codice_fiscale' => 'RSSMRA10E43D704D']);

        return $a;
    }

    private function dati(array $altri = []): array
    {
        return $altri + ['tipo' => 'frequenza', 'testo' => '<p>Si certifica che frequenta.</p><script>x()</script>', 'uso' => 'privato', 'bollo' => 'esente', 'bollo_note' => 'art. 7, c. 5, L. 405/1990', 'gettone' => (string) Str::uuid(), 'visibile' => 1];
    }

    public function test_emissione_con_numero_protocollo_fascicolo_e_famiglia(): void
    {
        $a = $this->studente();
        $this->come('segreteria');
        $this->get('/certificati')->assertOk();
        $this->get('/certificati/nuovo?q='.urlencode($a->cognome))->assertOk()->assertSee('RSSMRA10E43D704D');
        $this->get("/certificati/nuovo?alunno={$a->id}&tipo=frequenza")->assertOk()->assertSee('nata a Forlì (FC) il 03/05/2010')->assertSee('è iscritta')->assertSee('RSSMRA10E43D704D');

        $d = $this->dati(['alunno' => $a->id]);
        $this->post('/certificati', $d)->assertSessionHasNoErrors();
        $this->post('/certificati', $d)->assertSessionHasNoErrors(); // doppio invio
        $c = Certificato::sole();
        $this->assertSame(['studio', 2026, 1, $a->nominativo], [$c->registro, $c->anno, $c->numero, $c->intestatario]);
        $this->assertStringNotContainsString('script', $c->testo);
        $this->assertStringNotContainsString('certifica', DB::table('certificati')->value('testo'), 'Il testo è cifrato');
        $r = Registrazione::where('tipo', 'certificato')->sole();
        $this->assertSame('uscita', $r->verso);
        $this->assertSame('V.4', $r->voce->codice);
        $this->assertTrue($r->fascicoli->contains('chiave', "studente:{$a->id}"));

        $vista = view('pdf.certificato', ['c' => $c])->render();
        $this->assertStringContainsString('Il presente certificato non può essere prodotto agli organi della pubblica amministrazione o ai privati gestori di pubblici servizi', $vista);
        $this->assertStringContainsString($r->estremi, $vista);
        $this->assertStringStartsWith('%PDF', $this->get("/certificati/{$c->id}/pdf")->assertOk()->getContent());
        $this->get('/certificati')->assertSee('RSSMRA10E43D704D')->assertSee('1/2026');
        $this->get('/certificati/esporta/csv')->assertOk();

        $this->come('studente1');
        $this->get("/famiglia/{$a->id}/documenti")->assertOk()->assertSee('Certificato di iscrizione e frequenza');
        $this->get("/certificati/{$c->id}/pdf")->assertOk();
        $this->get('/certificati')->assertForbidden();
        $this->come('docente.italiano');
        $this->get("/certificati/{$c->id}/pdf")->assertForbidden();
        $this->post('/certificati', $d)->assertForbidden();

        $this->come('segreteria');
        $this->post("/certificati/{$c->id}/annulla", ['motivo' => 'Dati sbagliati'])->assertSessionHasNoErrors();
        $this->assertNotNull($r->fresh()->annullata_il);
        $this->get("/certificati/{$c->id}/pdf")->assertOk();
        $this->post('/certificati', $this->dati(['alunno' => $a->id, 'uso' => 'estero']))->assertSessionHasNoErrors();
        $nuovo = Certificato::latest('id')->first();
        $this->assertSame(2, $nuovo->numero, 'Il numero annullato non si riusa');
        $this->assertStringContainsString('rilasciato solo per l\'estero', html_entity_decode(view('pdf.certificato', ['c' => $nuovo])->render(), ENT_QUOTES));
        $this->come('studente1');
        $this->get("/certificati/{$c->id}/pdf")->assertForbidden();

        Carbon::setTestNow('2027-01-08 10:00:00');
        $this->come('segreteria');
        $this->post('/certificati', $this->dati(['alunno' => $a->id]))->assertSessionHasNoErrors();
        $this->assertSame('1/2027', Certificato::latest('id')->first()->numero_completo);
    }

    public function test_dati_mancanti_bollo_e_anteprima(): void
    {
        $a = $this->studente();
        $this->come('segreteria');
        $this->post('/certificati', $this->dati(['alunno' => $a->id, 'testo' => '<p>nata a … il 3 maggio</p>']))->assertSessionHasErrors('testo');
        $this->post('/certificati', $this->dati(['alunno' => $a->id, 'testo' => '<p>nata a [luogo]</p>']))->assertSessionHasErrors('testo');
        $this->post('/certificati', $this->dati(['alunno' => $a->id, 'bollo' => 'assolto', 'bollo_note' => 'boh']))->assertSessionHasErrors('bollo_note');
        $this->post('/certificati', $this->dati(['alunno' => $a->id, 'tipo' => 'servizio']))->assertSessionHasErrors('tipo');
        $this->assertStringStartsWith('%PDF', $this->post('/certificati/anteprima', $this->dati(['alunno' => $a->id]))->assertOk()->getContent());
        $this->assertSame(0, Certificato::count(), 'L\'anteprima non prende numeri');
    }

    public function test_servizio_ha_un_registro_suo(): void
    {
        $d = Docente::whereNotNull('user_id')->where('tempo_determinato', true)->whereHas('contratti')->first();
        $k = $d->contratti()->orderBy('dal')->first();
        $this->come('segreteria');
        $this->get("/certificati/nuovo?docente={$d->id}")->assertOk()->assertSee("dal {$k->dal->format('d/m/Y')} al {$k->al->format('d/m/Y')}");
        $this->post('/certificati', $this->dati(['docente' => $d->id, 'tipo' => 'servizio', 'bollo' => 'assolto', 'bollo_note' => '01234567890123']))->assertSessionHasNoErrors();
        $c = Certificato::sole();
        $this->assertSame(['servizio', 1], [$c->registro, $c->numero]);
        $r = Registrazione::where('tipo', 'certificato')->sole();
        $this->assertSame('VII.2', $r->voce->codice);
        $this->assertTrue($r->fascicoli->contains('chiave', "personale:{$d->user_id}"));
        $u = User::where('ruolo', 'segreteria')->first();
        $this->get("/certificati/nuovo?utente={$u->id}")->assertOk()->assertSee('Certificato di servizio');

        // Chi non è in anagrafica: numero e protocollo, senza fascicolo.
        $this->get('/certificati/nuovo?esterno=1&tipo=esame')->assertOk();
        $this->post('/certificati', $this->dati(['esterno' => 1, 'tipo' => 'esame', 'intestatario' => 'Verdi Anna', 'codice_fiscale' => 'vrdnna70a41h501f']))->assertSessionHasNoErrors();
        $c = Certificato::latest('id')->first();
        $this->assertSame(['studio', 1, 'VRDNNA70A41H501F', false], [$c->registro, $c->numero, $c->codice_fiscale, $c->visibile]);
    }

    public function test_esame_di_stato_e_certificato_sostitutivo(): void
    {
        $a = $this->studente();
        $this->come('segreteria');
        $this->get("/certificati/nuovo?alunno={$a->id}&tipo=esame")->assertOk()->assertSee('Mancano i dati dell');
        $e = ['ordine' => 'secondo_grado', 'anno_scolastico' => '2025/2026', 'indirizzo' => 'Liceo scientifico', 'voto' => 101, 'lode' => 1];
        $this->put("/certificati/esami/studente/{$a->id}", $e)->assertSessionHasErrors('voto');
        $this->put("/certificati/esami/studente/{$a->id}", ['voto' => 100] + $e)->assertSessionHasNoErrors();
        $this->get("/certificati/nuovo?alunno={$a->id}&tipo=esame")->assertOk()->assertSee('100/100 e lode')->assertSee('esame di maturità');
        $this->put("/certificati/esami/studente/{$a->id}", ['voto' => 80] + $e)->assertSessionHasNoErrors();
        $this->assertFalse(EsameStato::sole()->lode, 'La lode vale solo con il voto massimo');
        $this->assertStringContainsString('esame di Stato', (new EsameStato(['ordine' => 'secondo_grado', 'anno_scolastico' => '2020/2021']))->nome);

        // Il sostitutivo esiste solo per il primo ciclo e non porta la dicitura dell'art. 40.
        $classe = Classe::first();
        Classe::where('ordine', 'primo_grado')->update(['ordine' => 'primaria']);
        $this->post('/certificati', $this->dati(['alunno' => $a->id, 'tipo' => 'sostitutivo']))->assertSessionHasErrors('tipo');
        Classe::create(['anno_scolastico_id' => $classe->anno_scolastico_id, 'anno' => 3, 'sezione' => 'ZZ', 'ordine' => 'primo_grado']);
        $this->post('/certificati', $this->dati(['alunno' => $a->id, 'tipo' => 'sostitutivo', 'uso' => 'privato']))->assertSessionHasNoErrors();
        $c = Certificato::sole();
        $this->assertNull($c->dicitura);
        $this->assertStringNotContainsString('non può essere prodotto', view('pdf.certificato', ['c' => $c])->render());
    }

    public function test_risultati_di_una_classe_terminale(): void
    {
        $a = $this->studente();
        $classe = $a->classe;
        $classe->update(['anno' => 5, 'sezione' => 'ZZ']);
        $this->come('segreteria');
        $this->get("/certificati/esami?classe={$classe->id}")->assertOk()->assertSee($a->nominativo);
        $altro = Alunno::whereDoesntHave('iscrizioni', fn ($q) => $q->where('classe_id', $classe->id))->first();
        $this->put("/certificati/esami/classe/{$classe->id}", ['commissione' => 'FOLI01001', 'data' => '2027-07-10', 'esami' => [$a->id => ['voto' => 85, 'diploma' => 'A12'], $altro->id => ['voto' => 90]]])->assertSessionHasNoErrors();
        $e = EsameStato::sole();
        $this->assertSame([$a->id, 85, 'A12', 'FOLI01001'], [$e->alunno_id, $e->voto, $e->diploma, $e->commissione]);
        $this->put("/certificati/esami/classe/{$classe->id}", ['esami' => [$a->id => ['voto' => 5]]])->assertSessionHasErrors();
        $this->put("/certificati/esami/classe/{$classe->id}", ['esami' => [$a->id => ['voto' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(0, EsameStato::count());
        EsameStato::create(['alunno_id' => $a->id, 'ordine' => $classe->ordine, 'anno_scolastico' => '2024/2025', 'voto' => 70]);
        $this->put("/certificati/esami/classe/{$classe->id}", ['esami' => [$a->id => ['voto' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(1, EsameStato::count(), 'L\'esame di un altro anno non si tocca');
    }

    public function test_voti_solo_da_uno_scrutinio_pubblicato(): void
    {
        $a = $this->studente();
        $i = $a->iscrizioneCorrente;
        $p = $i->classe->annoScolastico->periodi()->where('finale', true)->first();
        $s = Scrutinio::updateOrCreate(['classe_id' => $i->classe_id, 'periodo_id' => $p->id], ['stato' => 'chiuso', 'pubblicato_il' => null]);
        $m = $i->classe->materie()->reject->aGiudizio()->first();
        $s->voti()->updateOrCreate(['alunno_id' => $a->id, 'materia_id' => $m->id], ['definitivo' => 8]);
        $s->esiti()->updateOrCreate(['alunno_id' => $a->id], ['esito' => 'ammesso', 'comportamento' => 9, 'credito' => 11]);
        $x = app(Certificati::class);
        $this->assertStringContainsString('…', $x->bozza('esito', $a, $i));
        $s->update(['pubblicato_il' => now()]);
        $t = $x->bozza('esito', $a, $i);
        $this->assertStringNotContainsString('…', $t);
        foreach ([e($m->nome), '8 - otto', 'Ammesso alla classe successiva', '11'] as $v) {
            $this->assertStringContainsString($v, $t);
        }
    }

    public function test_invio_per_email_protocollato(): void
    {
        Mail::fake();
        Impostazione::scrivi('posta_host', 'smtp.scuola.it');
        Impostazione::scrivi('posta_mittente', 'posta@scuola.it');
        Once::flush();
        $a = $this->studente();
        $this->come('segreteria');
        $this->post('/certificati', $this->dati(['alunno' => $a->id]));
        $c = Certificato::sole();
        $this->post("/certificati/{$c->id}/invia", ['casella' => 'peo', 'a' => 'mario@example.org', 'messaggio' => "In allegato.\n<b>x</b>"])->assertSessionHasNoErrors();
        $r = Registrazione::latest('id')->first();
        $this->assertCount(2, $r->documenti);
        $this->assertSame($c->nome_file, $r->documenti->firstWhere('principale', false)->nome);
        $this->assertTrue($r->fascicoli->contains('chiave', "studente:{$a->id}"));
        Mail::assertSent(Lettera::class, fn ($m) => $m->hasTo('mario@example.org'));
    }
}
