<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\AccessoAtti;
use App\Models\AccessoAttiEvento;
use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Modello;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\AccessoAtti as Servizio;
use App\Services\Sito;
use App\Support\TerminiAccesso;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/** Richieste di accesso ai documenti: permessi, termini, controinteressati, protocollo e registro pubblico. */
class AccessoAttiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        AccessoAtti::query()->get()->each(fn ($r) => DB::table('accessi_atti')->where('id', $r->id)->delete());
    }

    private function dati(array $altri = []): array
    {
        return $altri + ['tipo' => 'generalizzato', 'richiedente' => 'Verdelli Ottavio', 'oggetto' => 'Spese per il trasporto', 'arrivata_il' => '2026-12-01', 'mezzo' => 'pec'];
    }

    private function registra(array $altri = []): AccessoAtti
    {
        $this->come('segreteria');
        $this->post('/accesso-atti', $this->dati($altri))->assertSessionHasNoErrors();

        return AccessoAtti::latest('id')->first();
    }

    private function giorno(?Carbon $g): ?string
    {
        return $g?->format('Y-m-d');
    }

    public function test_chi_vede_e_chi_decide(): void
    {
        $r = $this->registra();
        $pagine = ['/accesso-atti', '/accesso-atti/nuova', "/accesso-atti/{$r->id}", '/accesso-atti/esporta/csv'];
        foreach (['docente.italiano', 'docente.scienze', 'studente1', 'genitore1'] as $chi) {
            $this->come($chi);
            foreach ($pagine as $p) {
                $this->get($p)->assertForbidden();
            }
            $this->post('/accesso-atti', $this->dati())->assertForbidden();
            $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10'])->assertForbidden();
            $this->get('/')->assertDontSee('Accesso agli atti');
        }
        foreach ([Ruolo::Segreteria, Ruolo::Dsga] as $ruolo) {
            User::firstWhere('username', 'segreteria')->update(['ruolo' => $ruolo]);
            $this->come('segreteria');
            foreach ($pagine as $p) {
                $this->get($p)->assertOk();
            }
            $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10'])->assertForbidden();
            $this->put("/accesso-atti/{$r->id}/riesame", [])->assertForbidden();
            $this->put('/accesso-atti/pubblicazione', ['pubblicato' => 1])->assertForbidden();
        }
        // Un docente con il permesso Protocollo gestisce ma non decide.
        $docente = User::firstWhere('username', 'docente.scienze');
        Incarico::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => 'protocollo', 'user_id' => $docente->id, 'dal' => anno_corrente()->inizio, 'autore_id' => $docente->id]);
        $this->come('docente.scienze');
        $this->get("/accesso-atti/{$r->id}")->assertOk();
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10'])->assertForbidden();
        foreach (['vicedirigente', 'dirigente'] as $chi) {
            $this->come($chi);
            $this->get("/accesso-atti/{$r->id}")->assertOk()->assertSee('Decidi');
        }
    }

    public function test_termini_festivi_fine_mese_e_sabato(): void
    {
        $scadenza = fn (string $da) => $this->giorno(TerminiAccesso::dopo(Carbon::parse($da), 30));
        $this->assertSame('2026-12-31', $scadenza('2026-12-01'));
        $this->assertSame('2027-03-02', $scadenza('2027-01-31')); // febbraio di 28 giorni
        $this->assertSame('2028-03-01', $scadenza('2028-01-31')); // bisestile
        $this->assertSame('2026-12-28', $scadenza('2026-11-26')); // Santo Stefano di sabato, poi domenica
        $this->assertSame('2027-03-30', $scadenza('2027-02-27')); // Pasquetta
        $this->assertSame('2027-10-05', $scadenza('2027-09-04')); // San Francesco, festa dal 2026
        $this->assertSame('2027-01-16', $scadenza('2026-12-17')); // il sabato resta
        $this->assertSame('2027-03-28', $this->giorno(TerminiAccesso::pasqua(2027)));
    }

    public function test_motivazione_solo_dove_dovuta_e_file_cifrati(): void
    {
        $this->come('segreteria');
        $this->post('/accesso-atti', $this->dati(['tipo' => 'documentale']))->assertSessionHasErrors('motivazione');
        $this->post('/accesso-atti', $this->dati(['arrivata_il' => '2027-05-01']))->assertSessionHasErrors('arrivata_il');
        $civico = $this->registra(['motivazione' => 'Curiosità']);
        $this->assertNull($civico->motivazione);

        $r = $this->registra(['tipo' => 'documentale', 'motivazione' => 'Ricorso sul voto', 'alunno_id' => Alunno::first()->id, 'allegati' => [UploadedFile::fake()->createWithContent('istanza.pdf', '%PDF contenuto-segreto')]]);
        $this->assertStringNotContainsString('Ricorso', DB::table('accessi_atti')->where('id', $r->id)->value('motivazione'));
        $a = $r->allegati->sole();
        $this->assertTrue($a->cifrato);
        $this->assertStringNotContainsString('segreto', Storage::get($a->percorso));
        $this->assertStringContainsString('segreto', $this->get("/accesso-atti/{$r->id}/allegati/{$a->id}")->assertOk()->streamedContent());
        $this->get("/accesso-atti/{$civico->id}/allegati/{$a->id}")->assertNotFound();
        $this->get("/allegati/{$a->id}")->assertForbidden(); // la via generale resta chiusa
        $this->come('genitore1');
        $this->get("/accesso-atti/{$r->id}/allegati/{$a->id}")->assertForbidden();
    }

    public function test_protocollo_riservato_e_senza_nomi_nell_oggetto(): void
    {
        $r = $this->registra(['tipo' => 'documentale', 'motivazione' => 'Motivo']);
        $p = Registrazione::where('tipo', 'richiesta_accesso')->where('origine_id', $r->id)->sole();
        $this->assertSame(['entrata', true], [$p->verso, $p->riservata]);
        $this->assertStringNotContainsString('Verdelli', $p->oggetto);
        $this->assertSame('I.4', $p->voce->codice);
        $this->assertNull($p->soggetti->first()->user_id);
        $this->assertFalse($p->vede(User::firstWhere('username', 'docente.italiano')));

        $this->come('dirigente');
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'respinta', 'esito_il' => '2026-12-10'])->assertSessionHasErrors('esito_motivazione');
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'differita', 'esito_il' => '2026-12-10', 'esito_motivazione' => 'Scrutinio in corso'])->assertSessionHasErrors('differita_al');
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'respinta', 'esito_il' => '2026-12-10', 'esito_motivazione' => 'Art. 24, L. 241/1990'])->assertSessionHasNoErrors();
        $this->assertSame('uscita', Registrazione::where('tipo', 'esito_accesso')->sole()->verso);
        $this->assertStringStartsWith('%PDF', $this->get("/accesso-atti/{$r->id}/provvedimento")->assertOk()->getContent());
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10'])->assertSessionHasErrors('esito');
        $this->put("/accesso-atti/{$r->id}/consegna", ['consegnata_il' => '2026-12-10', 'modo_consegna' => 'visione'])->assertSessionHasErrors('consegnata_il');
    }

    public function test_con_il_protocollo_spento_funziona_senza_numero(): void
    {
        Impostazione::scrivi('modulo_protocollo', '0');
        $this->assertFalse(modulo('protocollo'));
        $prima = Registrazione::count();
        $r = $this->registra();
        $this->assertSame('2026-12-31', $this->giorno($r->scadenza()));
        $this->come('dirigente');
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->put("/accesso-atti/{$r->id}/consegna", ['consegnata_il' => '2026-12-10', 'modo_consegna' => 'invio'])->assertSessionHasNoErrors();
        $this->get("/accesso-atti/{$r->id}")->assertOk()->assertDontSee('Prot. n.');
        $this->get("/accesso-atti/{$r->id}/provvedimento")->assertOk();
        $this->assertSame($prima, Registrazione::count());
    }

    public function test_controinteressati_sospendono_solo_il_generalizzato(): void
    {
        $r = $this->registra();
        $this->post("/accesso-atti/{$r->id}/controinteressati", ['nome' => 'Ditta Rossetti'])->assertSessionHasNoErrors();
        $c = $r->controinteressati()->first();
        $this->come('dirigente');
        // Non ancora avvisato: non si può accogliere.
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10'])->assertSessionHasErrors('esito');
        $this->put("/accesso-atti/{$r->id}/controinteressati/{$c->id}", ['nome' => $c->nome, 'avvisato_il' => '2026-12-05', 'ricevuto_il' => '2026-12-07'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-17', $this->giorno($c->fresh()->termine));
        $this->assertSame('2027-01-12', $this->giorno($r->fresh()->scadenza())); // 31 dicembre più 12 giorni
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10'])->assertSessionHasErrors('esito');
        $this->delete("/accesso-atti/{$r->id}/controinteressati/{$c->id}")->assertSessionHasErrors();

        // Due periodi sovrapposti si contano una volta sola.
        $r->controinteressati()->create(['nome' => 'Ditta Bianchetti', 'avvisato_il' => '2026-12-09']);
        $this->assertSame('2027-01-14', $this->giorno($r->fresh()->scadenza())); // dal 5 al 19 dicembre: 14 giorni
        $r->controinteressati()->where('avvisato_il', '2026-12-09')->delete();

        $this->put("/accesso-atti/{$r->id}/controinteressati/{$c->id}", ['nome' => $c->nome, 'avvisato_il' => '2026-12-05', 'ricevuto_il' => '2026-12-07', 'opposizione_il' => '2026-12-09', 'opposizione' => 'Segreto commerciale'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-04', $this->giorno($r->fresh()->scadenza()));
        $this->assertStringStartsWith('%PDF', $this->get("/accesso-atti/{$r->id}/controinteressati/{$c->id}/avviso")->assertOk()->getContent());

        // Accolta contro l'opposizione: consegna non prima di quindici giorni dalla comunicazione.
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10'])->assertSessionHasNoErrors();
        $consegna = ['consegnata_il' => '2026-12-10', 'modo_consegna' => 'invio'];
        $this->put("/accesso-atti/{$r->id}/consegna", $consegna)->assertSessionHasErrors('consegnata_il');
        $this->put("/accesso-atti/{$r->id}/controinteressati/{$c->id}", ['nome' => $c->nome, 'avvisato_il' => '2026-12-05', 'opposizione_il' => '2026-12-09', 'esito_comunicato_il' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->put("/accesso-atti/{$r->id}/consegna", $consegna)->assertSessionHasErrors('consegnata_il');
        Carbon::setTestNow('2026-12-28 10:00');
        $this->put("/accesso-atti/{$r->id}/consegna", ['consegnata_il' => '2026-12-25', 'modo_consegna' => 'invio'])->assertSessionHasNoErrors();

        // Nel documentale l'avviso non sposta la scadenza; nel semplice non ci sono controinteressati.
        $d = $this->registra(['tipo' => 'documentale', 'motivazione' => 'M']);
        $d->controinteressati()->create(['nome' => 'Altra persona', 'avvisato_il' => '2026-12-05']);
        $this->assertSame('2026-12-31', $this->giorno($d->fresh()->scadenza()));
        $s = $this->registra(['tipo' => 'semplice']);
        $this->post("/accesso-atti/{$s->id}/controinteressati", ['nome' => 'X'])->assertNotFound();
    }

    public function test_precisazioni_proroga_silenzio_e_riesame(): void
    {
        $r = $this->registra(['tipo' => 'documentale', 'motivazione' => 'M']);
        $this->put("/accesso-atti/{$r->id}/integrazione", ['integrazione_chiesta_il' => '2026-12-09'])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->scadenza());
        $this->assertSame('attesa', $r->fresh()->stato());
        $this->put("/accesso-atti/{$r->id}/integrazione", ['integrazione_chiesta_il' => '2026-12-09', 'integrazione_ricevuta_il' => '2026-12-10']);
        $this->assertSame('2027-01-09', $this->giorno($r->fresh()->scadenza()));

        // Chiesta dopo dieci giorni, o in un accesso civico: il termine non si ferma.
        $tardi = $this->registra(['tipo' => 'documentale', 'motivazione' => 'M', 'arrivata_il' => '2026-11-20']);
        $this->put("/accesso-atti/{$tardi->id}/integrazione", ['integrazione_chiesta_il' => '2026-12-09']);
        $this->assertSame('2026-12-21', $this->giorno($tardi->fresh()->scadenza())); // il 20 è domenica
        $civico = $this->registra();
        $this->put("/accesso-atti/{$civico->id}/integrazione", ['integrazione_chiesta_il' => '2026-12-02']);
        $this->assertSame('2026-12-31', $this->giorno($civico->fresh()->scadenza()));
        $this->put("/accesso-atti/{$civico->id}/proroga", ['proroga_al' => '2027-01-20'])->assertSessionHasErrors('proroga_motivo');
        $this->put("/accesso-atti/{$civico->id}/proroga", ['proroga_al' => '2026-12-15', 'proroga_motivo' => 'x'])->assertSessionHasErrors('proroga_al');
        $this->put("/accesso-atti/{$civico->id}/proroga", ['proroga_al' => '2027-01-20', 'proroga_motivo' => 'Norma speciale'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-20', $this->giorno($civico->fresh()->scadenza()));

        Carbon::setTestNow('2027-02-01 10:00');
        $this->assertSame('silenzio', $tardi->fresh()->stato());
        $this->assertSame('passata', $civico->fresh()->allarme());
        $this->come('dirigente');
        $this->put("/accesso-atti/{$tardi->id}/riesame", ['riesame_il' => '2027-01-11', 'riesame_a' => 'rpct'])->assertSessionHasErrors('riesame_a');
        $this->put("/accesso-atti/{$tardi->id}/riesame", ['riesame_il' => '2027-01-11', 'riesame_a' => 'commissione'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-10', $this->giorno($tardi->fresh()->scadenzaRiesame()));

        // Riesame civico: venti giorni, sospesi per il parere del Garante al massimo dieci.
        $this->put("/accesso-atti/{$civico->id}/riesame", ['riesame_il' => '2027-01-11', 'riesame_a' => 'rpct', 'garante_chiesto_il' => '2027-01-15'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-10', $this->giorno($civico->fresh()->scadenzaRiesame())); // 31 gennaio più 10
        $this->put("/accesso-atti/{$civico->id}/riesame", ['riesame_il' => '2027-01-11', 'riesame_a' => 'rpct', 'garante_chiesto_il' => '2027-01-15', 'garante_risposto_il' => '2027-01-18']);
        $this->assertSame('2027-02-03', $this->giorno($civico->fresh()->scadenzaRiesame()));
        $this->put("/accesso-atti/{$civico->id}/riesame", ['riesame_il' => '2027-01-11', 'riesame_a' => 'rpct', 'riesame_deciso_il' => '2027-01-28'])->assertSessionHasErrors('riesame_esito');
    }

    public function test_avvisi_di_scadenza_una_volta_sola_e_senza_nomi(): void
    {
        $r = $this->registra();
        Avviso::query()->delete();
        $servizio = app(Servizio::class);
        $this->assertSame(0, $servizio->avvisa());
        Carbon::setTestNow('2026-12-27 07:00');
        $this->assertSame(1, $servizio->avvisa());
        $this->assertSame(0, $servizio->avvisa());
        Carbon::setTestNow('2027-01-02 07:00');
        $this->artisan('registro:accesso-atti')->assertSuccessful();
        $this->assertSame('passata:2026-12-31', $r->fresh()->avvisata);
        $avvisi = Avviso::all();
        $this->assertNotEmpty($avvisi);
        $this->assertFalse($avvisi->contains(fn ($a) => str_contains($a->titolo.$a->testo, 'Verdelli')));
        $this->assertFalse($avvisi->pluck('user_id')->contains(User::firstWhere('username', 'docente.italiano')->id));
    }

    public function test_annullamento_senza_cancellare(): void
    {
        $r = $this->registra();
        $this->post("/accesso-atti/{$r->id}/annulla")->assertSessionHasErrors('motivo');
        $this->post("/accesso-atti/{$r->id}/annulla", ['motivo' => 'Doppione'])->assertSessionHasNoErrors();
        $this->assertSame('annullata', $r->fresh()->stato());
        $this->assertSame('Doppione', $r->fresh()->annullata_motivo);
        $this->put("/accesso-atti/{$r->id}", $this->dati())->assertSessionHasErrors('richiesta');
        $this->assertTrue($r->eventi()->where('cosa', 'Richiesta annullata')->exists());

        try {
            $r->delete();
            $this->fail('La richiesta si è cancellata');
        } catch (LogicException) {
            $this->assertNotNull($r->fresh());
        }
        $this->expectException(LogicException::class);
        AccessoAttiEvento::first()->delete();
    }

    public function test_dopo_la_decisione_annulla_solo_la_dirigenza(): void
    {
        $r = $this->registra();
        $this->come('dirigente');
        $this->put("/accesso-atti/{$r->id}/esito", ['esito' => 'accolta', 'esito_il' => '2026-12-10']);
        $this->come('segreteria');
        $this->post("/accesso-atti/{$r->id}/annulla", ['motivo' => 'x'])->assertForbidden();
    }

    public function test_registro_pubblico_senza_dati_personali(): void
    {
        $alunno = Alunno::first();
        app(Sito::class)->attiva(true);
        $r = $this->registra(['alunno_id' => $alunno->id]);
        $r->controinteressati()->create(['nome' => 'Rossetti Ubaldo']);
        $this->registra(['oggetto' => 'Senza testo pubblico']);
        $doc = $this->registra(['tipo' => 'documentale', 'motivazione' => 'M']);

        $this->get('/registro-degli-accessi')->assertNotFound(); // la scuola non ha scelto di pubblicarlo
        foreach (['Atti di Verdelli', 'Contratto Rossetti', "Voti di {$alunno->cognome}", 'Scrivere a tizio@example.org', 'CF RSSMRA80A01H501U'] as $testo) {
            $this->put("/accesso-atti/{$r->id}/testo-pubblico", ['oggetto_pubblico' => $testo])->assertSessionHasErrors('oggetto_pubblico');
        }
        $this->put("/accesso-atti/{$r->id}/testo-pubblico", ['oggetto_pubblico' => 'Costi del servizio di trasporto'])->assertSessionHasNoErrors();
        $this->put("/accesso-atti/{$doc->id}/testo-pubblico", ['oggetto_pubblico' => 'Atti di uno scrutinio'])->assertSessionHasNoErrors();
        $this->come('dirigente');
        $this->put('/accesso-atti/pubblicazione', ['pubblicato' => 1])->assertSessionHasNoErrors();

        $csv = $this->get('/accesso-atti/esporta/csv?pubblico=1')->assertOk()->streamedContent();
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $pagina = $this->get('/registro-degli-accessi')->assertOk()->getContent();
        foreach ([$csv, $pagina] as $testo) {
            $this->assertStringContainsString('Costi del servizio di trasporto', $testo);
            foreach (['Verdelli', 'Rossetti', $alunno->cognome, 'Spese per il trasporto', 'Senza testo pubblico', 'Atti di uno scrutinio'] as $vietato) {
                $this->assertStringNotContainsString($vietato, $testo);
            }
        }
        $this->come('dirigente');
        $this->put('/accesso-atti/pubblicazione', ['pubblicato' => 1, 'documentale' => 1]);
        $this->get('/registro-degli-accessi')->assertSee('Atti di uno scrutinio');
        $this->get('/amministrazione-trasparente/accesso-civico')->assertOk()->assertSee('Registro degli accessi');
        $this->assertStringContainsString('Verdelli', $this->get('/accesso-atti/esporta/csv')->streamedContent());
    }

    public function test_il_manuale_nuovo_non_sovrascrive_quello_modificato(): void
    {
        $m = Modello::predefinito('manuale_protocollo');
        $this->assertStringContainsString('Accesso agli atti', $m->testo);
        $this->assertStringContainsString('procedura di scarto', $m->testo);
        $migrazione = require database_path('migrations/2027_02_20_000200_completa_manuale_gestione.php');

        DB::table('modelli')->where('id', $m->id)->update(['testo' => '<p>Vecchio</p>', 'originale' => '<p>Vecchio</p>']);
        $migrazione->up();
        $this->assertStringContainsString('Accesso agli atti', $m->fresh()->testo);

        DB::table('modelli')->where('id', $m->id)->update(['testo' => '<p>Il nostro manuale</p>', 'originale' => '<p>Vecchio</p>']);
        $migrazione->up();
        $this->assertSame('<p>Il nostro manuale</p>', $m->fresh()->testo);
        $this->assertStringContainsString('Accesso agli atti', $m->fresh()->originale);

        $this->come('dirigente');
        DB::table('modelli')->where('id', $m->id)->update(['testo' => $m->fresh()->originale]);
        $this->assertStringStartsWith('%PDF', $this->get('/protocollo/impostazioni/manuale')->assertOk()->getContent());
    }
}
