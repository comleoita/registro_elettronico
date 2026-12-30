<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Autorizzazione;
use App\Models\Avviso;
use App\Models\Classe;
use App\Models\Consultazione;
use App\Models\EventoPresenza;
use App\Models\Genitore;
use App\Models\LogAttivita;
use App\Models\Modulo;
use App\Models\Richiesta;
use App\Models\User;
use App\Services\Notifiche;
use App\Support\Campi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FamiglieTest extends TestCase
{
    /** @var list<array{evento: string, titolo: string, utenti: list<string>}> avvisi inviati */
    private array $avvisi = [];

    protected function setUp(): void
    {
        parent::setUp();
        $spia = new class($this->avvisi) extends Notifiche
        {
            public function __construct(private array &$avvisi) {}

            public function invia(iterable $utenti, string $evento, string $titolo, string $testo = '', ?string $url = null): void
            {
                $this->avvisi[] = ['evento' => $evento, 'titolo' => $titolo, 'utenti' => collect($utenti)->pluck('username')->sort()->values()->all()];
            }
        };
        $this->app->instance(Notifiche::class, $spia);
    }

    private function modulo(string $codice): Modulo
    {
        return Modulo::firstWhere('codice', $codice);
    }

    private function classe(int $anno): Classe
    {
        return Classe::firstWhere('anno', $anno);
    }

    /** Aggiunge un secondo genitore con utenza. */
    private function secondoGenitore(int $alunno): User
    {
        $u = User::create(['username' => "altro$alunno", 'cognome' => 'Altro', 'nome' => 'Genitore', 'codice_fiscale' => $this->fiscale('Altro', 'Genitore', '1980-01-01'), 'ruolo' => 'genitore', 'password' => 'x', 'cambio_password' => false]);
        Genitore::create(['cognome' => 'Altro', 'nome' => 'Genitore', 'user_id' => $u->id])->alunni()->attach($alunno, ['parentela' => 'genitore']);

        return $u;
    }

    private function chiede(string $codice, int $alunno, array $dati): ?Richiesta
    {
        $prima = (int) Richiesta::max('id');
        $this->post('/moduli/richieste/nuova/'.$this->modulo($codice)->id, ['alunno_id' => $alunno] + $dati);

        return Richiesta::where('id', '>', $prima)->first();
    }

    public function test_uscita_anticipata_dalla_richiesta_al_registro(): void
    {
        $url = '/moduli/richieste/nuova/'.$this->modulo('uscita')->id;
        $dati = ['alunno_id' => 4, 'dal' => '2026-12-11', 'ora' => 3, 'risposte' => ['motivo' => 'Visita riservata', 'ritiro' => 'Il nonno Ugo']];
        $this->come('genitore4');
        $this->get($url)->assertOk()->assertSee('Dopo la 3ª ora')->assertDontSee('Dopo la 6ª ora');
        $this->post($url, ['alunno_id' => 5] + $dati)->assertSessionHasErrors('alunno_id');
        $this->post($url, ['dal' => '2026-12-09'] + $dati)->assertSessionHasErrors('dal');
        $this->post($url, ['dal' => '2026-12-13'] + $dati)->assertSessionHasErrors('dal');
        $this->post($url, ['dal' => '2026-12-24'] + $dati)->assertSessionHasErrors('dal');
        $this->post($url, ['ora' => 6] + $dati)->assertSessionHasErrors('dal');
        $this->post($url, ['risposte' => []] + $dati)->assertSessionHasErrors('risposte.motivo');
        $this->post($url, $dati)->assertSessionHasNoErrors();
        $r = Richiesta::latest('id')->first();
        $this->assertSame('inviata', $r->stato);
        $this->assertSame($this->classe(1)->id, $r->classe_id);
        $this->assertContains('segreteria', $this->avvisi[0]['utenti']);
        $this->post($url, $dati)->assertSessionHasErrors('dal');
        // Le risposte sono cifrate e non finiscono nel registro delle attività.
        $this->assertStringNotContainsString('riservata', DB::table('richieste')->where('id', $r->id)->value('risposte'));
        $this->assertFalse(LogAttivita::where('oggetto', 'Richiesta')->get()->contains(fn ($l) => str_contains(json_encode($l->dati), 'riservata')));

        // Finché non è accolta non compare nel registro e non si può registrare.
        $c = $this->classe(1)->id;
        $this->come('docente.scienze');
        $this->get("/registro/$c?data=2026-12-11")->assertOk()->assertDontSee('Il nonno Ugo');
        $this->post("/moduli/richieste/{$r->id}/registro/$c", ['data' => '2026-12-11'])->assertStatus(422);
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta'])->assertForbidden();
        $this->get("/moduli/richieste/{$r->id}")->assertForbidden();
        $this->come('docente.italiano');
        $this->get('/')->assertOk()->assertSee('da gestire');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'respinta'])->assertSessionHasErrors('nota');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta'])->assertSessionHasNoErrors();
        $this->assertSame(['genitore4'], end($this->avvisi)['utenti']);

        $this->come('docente.scienze');
        DB::table('chiusure')->insert(['dal' => '2026-12-11', 'al' => '2026-12-11', 'descrizione' => 'Neve']);
        $this->get("/registro/$c?data=2026-12-11")->assertDontSee('Il nonno Ugo');
        DB::table('chiusure')->where('descrizione', 'Neve')->delete();
        Carbon::setTestNow('2026-12-11 10:00:00');
        // Il docente vede chi viene a prendere lo studente, non il motivo.
        $this->get("/registro/$c")->assertOk()->assertSee('Il nonno Ugo')->assertSee('Registra l&#039;uscita', false)->assertDontSee('Visita riservata');
        $this->post("/moduli/richieste/{$r->id}/registro/$c", ['data' => '2026-12-11'])->assertSessionHasNoErrors();
        $e = EventoPresenza::where(['alunno_id' => 4, 'data' => '2026-12-11', 'tipo' => 'uscita'])->sole();
        $this->assertSame([3, User::firstWhere('username', 'genitore4')->id], [$e->ora, $e->giustificata_da]);
        $this->assertTrue($e->giustificata());
        $this->get("/registro/$c")->assertSee('Uscita registrata e giustificata');
        // Usata nel registro: la decisione non cambia più.
        $this->come('dirigente');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'respinta', 'nota' => 'No'])->assertSessionHasErrors();
        $this->come('docente.motoria');
        $this->post("/moduli/richieste/{$r->id}/registro/{$this->classe(5)->id}", ['data' => '2026-12-11'])->assertStatus(422);
    }

    public function test_registrazione_con_assenza_o_ritardo_gia_segnati(): void
    {
        $c = $this->classe(1);
        $this->come('genitore5');
        $r = $this->chiede('entrata', 5, ['dal' => '2026-12-10', 'ora' => 2, 'risposte' => ['motivo' => 'Treno']]);
        $this->assertNull($this->chiede('entrata', 5, ['dal' => '2026-12-11', 'ora' => 1, 'risposte' => ['motivo' => 'Treno']]));
        $this->come('segreteria');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta'])->assertSessionHasNoErrors();
        $this->post("/moduli/richieste/{$r->id}/registro/{$c->id}", ['data' => '2026-12-10'])->assertForbidden();
        $this->come('docente.italiano');
        $assenza = EventoPresenza::create(['alunno_id' => 5, 'classe_id' => $c->id, 'data' => '2026-12-10', 'tipo' => 'assenza']);
        $this->post("/moduli/richieste/{$r->id}/registro/{$c->id}", ['data' => '2026-12-10'])->assertSessionHasErrors();
        $assenza->delete();
        // Il docente aveva già segnato l'entrata alla terza ora: l'ora effettiva resta.
        EventoPresenza::create(['alunno_id' => 5, 'classe_id' => $c->id, 'data' => '2026-12-10', 'tipo' => 'ritardo', 'ora' => 3]);
        $this->post("/moduli/richieste/{$r->id}/registro/{$c->id}", ['data' => '2026-12-10'])->assertSessionHasNoErrors();
        $e = EventoPresenza::where(['alunno_id' => 5, 'data' => '2026-12-10'])->sole();
        $this->assertSame(3, $e->ora);
        $this->assertTrue($e->giustificata());
    }

    public function test_deroga_nei_giorni_previsti_e_nella_scheda(): void
    {
        $this->come('genitore6');
        $dati = ['dal' => '2026-12-10', 'al' => '2027-06-08', 'verso' => 'entrata', 'ora' => 2, 'giorni' => [4], 'risposte' => ['motivo' => 'Autobus', 'impegno' => '1']];
        $this->assertNull($this->chiede('deroga', 6, ['al' => '2026-12-01'] + $dati));
        $this->assertNull($this->chiede('deroga', 6, ['risposte' => ['motivo' => 'Autobus']] + $dati));
        $r = $this->chiede('deroga', 6, $dati);
        // Il coordinatore non gestisce le deroghe.
        $this->come('docente.italiano');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta'])->assertForbidden();
        $this->come('vicedirigente');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta', 'nota' => 'Fino a giugno'])->assertSessionHasNoErrors();
        $this->come('docente.italiano');
        $c = $this->classe(1)->id;
        $this->get("/registro/$c?data=2026-12-10")->assertSee('Entra alla 2ª ora');
        $this->get("/registro/$c?data=2026-12-09")->assertDontSee('Entra alla 2ª ora');
        $this->get("/registro/$c?data=2026-12-11")->assertDontSee('Entra alla 2ª ora');
        $this->get('/studenti/6')->assertOk()->assertSee('Deroghe d&#039;orario', false)->assertSee('giovedì');
        $this->post("/moduli/richieste/{$r->id}/registro/$c", ['data' => '2026-12-11'])->assertStatus(422);
        $this->post("/moduli/richieste/{$r->id}/registro/$c", ['data' => '2026-12-10'])->assertSessionHasNoErrors();
        // Archiviata resta valida; revocata no.
        $this->come('dirigente');
        $this->post("/moduli/richieste/{$r->id}/archivia")->assertSessionHasNoErrors();
        $this->get("/registro/$c?data=2026-12-17")->assertSee('Entra alla 2ª ora');
        $r->update(['stato' => 'accolta']);
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'respinta', 'nota' => 'Orari cambiati'])->assertSessionHasNoErrors();
        $this->get("/registro/$c?data=2026-12-17")->assertDontSee('Entra alla 2ª ora');
        $this->assertSame(['inviata', 'accolta', 'archiviata', 'respinta'], $r->passaggi()->pluck('stato')->all());
    }

    public function test_chi_puo_inviare_e_vedere_le_richieste(): void
    {
        $uscita = $this->modulo('uscita')->id;
        $this->come('studente2');
        $this->get("/moduli/richieste/nuova/$uscita")->assertForbidden();
        $this->post("/moduli/richieste/nuova/$uscita", ['alunno_id' => 2])->assertForbidden();
        $this->assertTrue(Alunno::find(25)->maggiorenne());
        $this->come('studente25');
        $this->get("/moduli/richieste/nuova/$uscita")->assertOk();
        $this->assertNotNull($r = $this->chiede('uscita', 25, ['dal' => '2026-12-14', 'ora' => 4, 'risposte' => ['motivo' => 'Patente']]));
        // Il genitore vede il permesso ma non ciò che il figlio maggiorenne ha scritto; gli altri nulla.
        $this->come('genitore25');
        $this->get("/moduli/richieste/{$r->id}")->assertOk()->assertDontSee('Patente');
        $this->get("/moduli/richieste/{$r->id}/pdf")->assertForbidden();
        $this->post("/moduli/richieste/{$r->id}/annulla")->assertForbidden();
        $generica = Richiesta::where('codice', 'generica')->first();
        $this->get("/moduli/richieste/{$generica->id}")->assertForbidden();
        $this->come('genitore2');
        $this->get("/moduli/richieste/{$r->id}")->assertForbidden();
        $this->come('dirigente');
        $this->get("/moduli/richieste/nuova/$uscita")->assertForbidden();
        $this->come('studente25');
        $this->get("/moduli/richieste/{$r->id}")->assertOk()->assertSee('Patente');
        $this->get("/moduli/richieste/{$r->id}/pdf")->assertOk();
        $this->post("/moduli/richieste/{$r->id}/annulla")->assertSessionHasNoErrors();
        $this->post("/moduli/richieste/{$r->id}/annulla")->assertStatus(422);
        $this->come('dirigente');
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta'])->assertStatus(422);
    }

    public function test_modulo_della_scuola_con_tutti_i_campi_e_copia_nelle_richieste(): void
    {
        Storage::fake();
        $campi = [
            ['tipo' => 'testo', 'etichetta' => 'Nome', 'obbligatorio' => 1], ['tipo' => 'numero', 'etichetta' => 'Quanti'], ['tipo' => 'data', 'etichetta' => 'Quando'], ['tipo' => 'ora', 'etichetta' => 'A che ora'],
            ['tipo' => 'scelta', 'etichetta' => 'Taglia', 'opzioni' => "S\nM\nM\n\nL"], ['tipo' => 'multipla', 'etichetta' => 'Giorni', 'opzioni' => "Lunedì\nMartedì"], ['tipo' => 'sino', 'etichetta' => 'Conferma'], ['tipo' => 'dichiarazione', 'etichetta' => 'Accetto', 'obbligatorio' => 1], ['tipo' => 'testo', 'etichetta' => ''],
        ];
        $dati = ['nome' => 'Noleggio divise', 'invia' => ['genitori'], 'gestisce' => ['segreteria'], 'unica' => 1, 'pratica' => 1, 'attivo' => 1, 'allegati_richiesti' => 'Ricevuta', 'allegati_obbligatori' => 1];
        $this->come('docente.italiano');
        $this->post('/moduli/tipi', $dati + ['campi' => $campi])->assertForbidden();
        $this->come('segreteria');
        $this->post('/moduli/tipi', $dati)->assertSessionHasErrors('campi');
        $this->post('/moduli/tipi', $dati + ['campi' => [['tipo' => 'scelta', 'etichetta' => 'Una', 'opzioni' => 'sola']]])->assertSessionHasErrors('campi');
        $this->post('/moduli/tipi', $dati + ['campi' => $campi])->assertSessionHasNoErrors();
        $m = Modulo::firstWhere('nome', 'Noleggio divise');
        $this->assertCount(8, $m->campi);
        $this->assertSame(['S', 'M', 'L'], $m->campi[4]['opzioni']);
        $id = array_column($m->campi, 'id', 'etichetta');

        $this->come('genitore1');
        $url = "/moduli/richieste/nuova/{$m->id}";
        $this->get($url)->assertOk()->assertSee('Taglia');
        $r = ['alunno_id' => 1, 'risposte' => [$id['Nome'] => '<b>Rossi</b>', $id['Quando'] => '2026-12-20', $id['Taglia'] => 'M', $id['Giorni'] => ['Lunedì'], $id['Conferma'] => 'si', $id['Accetto'] => 1, 'estraneo' => 'x']];
        $this->post($url, $r)->assertSessionHasErrors('allegati');
        $this->post($url, ['allegati' => [UploadedFile::fake()->create('virus.exe', 5)]] + $r)->assertSessionHasErrors('allegati.0');
        $file = fn () => ['allegati' => [UploadedFile::fake()->create('ricevuta.pdf', 20, 'application/pdf')]];
        $errata = $r;
        $errata['risposte'][$id['Taglia']] = 'XXL';
        $this->post($url, $file() + $errata)->assertSessionHasErrors('risposte.'.$id['Taglia']);
        unset($errata['risposte'][$id['Accetto']]);
        $this->post($url, $file() + $errata)->assertSessionHasErrors('risposte.'.$id['Accetto']);
        $this->post($url, $file() + $r)->assertSessionHasNoErrors();
        $x = Richiesta::latest('id')->first();
        $this->assertArrayNotHasKey('estraneo', $x->risposte);
        // Una sola richiesta per studente: per l'altro figlio si può.
        $this->post($url, $file() + $r)->assertSessionHasErrors('dal');
        $this->post($url, $file() + ['alunno_id' => 13] + $r)->assertSessionHasNoErrors();
        $allegato = $x->allegati->first();
        $this->get("/allegati/{$allegato->id}")->assertOk();
        $this->come('genitore2');
        $this->get("/allegati/{$allegato->id}")->assertForbidden();

        // Il modulo cambia, la richiesta già inviata no.
        $this->come('segreteria');
        $nuovi = collect($m->campi)->reject(fn ($c) => $c['etichetta'] === 'Taglia')->map(fn ($c) => ['opzioni' => implode("\n", $c['opzioni'])] + $c)->reverse()->values()->all();
        $this->put("/moduli/tipi/{$m->id}", ['campi' => $nuovi] + $dati)->assertSessionHasNoErrors();
        $this->assertSame($id['Accetto'], $m->fresh()->campi[0]['id']);
        $this->get("/moduli/richieste/{$x->id}")->assertOk()->assertSee('Taglia')->assertSee('&lt;b&gt;Rossi', false);
        $this->delete("/moduli/tipi/{$m->id}")->assertSessionHasErrors();
        $this->delete('/moduli/tipi/'.$this->modulo('uscita')->id)->assertSessionHasErrors();
        $csv = $this->get("/moduli/richieste/esporta/csv?modulo={$m->id}")->assertOk()->streamedContent();
        $this->assertStringContainsString('Taglia', $csv);
        $this->assertStringContainsString('20/12/2026', $csv);
        // Il dirigente gestisce anche i moduli affidati alla sola segreteria, il vicedirigente no.
        $this->come('vicedirigente');
        $this->get("/moduli/richieste/{$x->id}")->assertForbidden();
        $this->get('/moduli/richieste?vista=gestione')->assertOk()->assertDontSee('Noleggio divise</a>', false);
        $this->come('dirigente');
        $this->get("/moduli/richieste/{$x->id}")->assertOk();
    }

    public function test_regole_dei_tipi_pronti(): void
    {
        $this->come('dirigente');
        $m = $this->modulo('uscita');
        $dati = ['nome' => $m->nome, 'gestisce' => ['dirigenza'], 'attivo' => 1, 'campi' => []];
        $this->put("/moduli/tipi/{$m->id}", $dati + ['invia' => ['studenti']])->assertSessionHasErrors('campi');
        $this->put("/moduli/tipi/{$m->id}", $dati + ['invia' => ['genitori']])->assertSessionHasNoErrors();
        $this->assertTrue($m->fresh()->pratica);
        $e = $this->modulo('evacuazione');
        // I campi usati dal riepilogo non si perdono.
        $this->put("/moduli/tipi/{$e->id}", ['nome' => $e->nome, 'invia' => ['docenti'], 'pratica' => 1] + $dati)->assertSessionHasNoErrors();
        $this->assertContains('dispersi', array_column($e->fresh()->campi, 'id'));
        $this->assertFalse($e->fresh()->pratica);
        $g = $this->modulo('generica');
        $this->put("/moduli/tipi/{$g->id}", ['nome' => 'G', 'invia' => ['docenti'], 'gestisce' => ['coordinatore'], 'campi' => [['tipo' => 'testo', 'etichetta' => 'X']]])->assertSessionHasErrors('campi');
        $this->put("/moduli/tipi/{$g->id}", ['nome' => 'G', 'invia' => ['docenti'], 'gestisce' => ['dirigenza'], 'campi' => [['tipo' => 'testo', 'etichetta' => 'X']]])->assertSessionHasNoErrors();
        $this->come('docente.italiano');
        $this->get("/moduli/richieste/nuova/{$g->id}")->assertForbidden();
    }

    public function test_verbale_di_evacuazione_e_classi_mancanti(): void
    {
        $url = '/moduli/richieste/nuova/'.$this->modulo('evacuazione')->id;
        $terza = $this->classe(3)->id;
        $dati = ['classe_id' => $terza, 'dal' => '2026-12-10', 'risposte' => ['allarme' => '09:00', 'arrivo' => '09:04', 'punto' => 'Cortile', 'presenti' => 11, 'dispersi' => 1, 'feriti' => 0, 'nominativi' => 'Rossi']];
        $this->come('genitore1');
        $this->post($url, $dati)->assertForbidden();
        $this->come('docente.supplente');
        $this->get($url)->assertOk()->assertSee('presenti su 12');
        $this->post($url, ['classe_id' => $this->classe(5)->id] + $dati)->assertSessionHasErrors('classe_id');
        $this->post($url, ['dal' => '2026-12-11'] + $dati)->assertSessionHasErrors('dal');
        $this->post($url, $dati)->assertSessionHasNoErrors();
        $r = Richiesta::latest('id')->first();
        $this->post($url, $dati)->assertSessionHasErrors('dal');
        $this->get('/moduli/evacuazione')->assertForbidden();
        $this->come('dirigente');
        $this->get('/moduli/evacuazione?giorno=2026-12-10')->assertOk()->assertSee('Classi che mancano')->assertSee('5ª A (')->assertDontSee('3ª A (')->assertSee('Rizzi Noemi');
        $this->assertStringContainsString('Manca', $this->get('/moduli/evacuazione/esporta/csv?giorno=2026-12-10')->streamedContent());
        $this->post("/moduli/richieste/{$r->id}/decisione", ['esito' => 'accolta'])->assertForbidden();
        $this->post("/moduli/richieste/{$r->id}/archivia")->assertSessionHasNoErrors();
        $this->get("/moduli/richieste/{$r->id}/pdf")->assertOk();
    }

    public function test_decisioni_insieme_solo_sulle_proprie(): void
    {
        $this->come('docente.matematica');
        $della1 = Richiesta::where('codice', 'entrata')->first();
        $this->post('/moduli/richieste/insieme', ['azione' => 'accolta', 'richieste' => [$della1->id]])->assertSessionHas('ok', '0 richieste accolte.');
        $this->assertSame('inviata', $della1->fresh()->stato);
        $this->come('docente.italiano');
        $this->get('/moduli/richieste?vista=gestione')->assertOk()->assertSee('Entrata posticipata');
        $generica = Richiesta::where('codice', 'generica')->first();
        $this->post('/moduli/richieste/insieme', ['azione' => 'accolta', 'richieste' => [$della1->id, $generica->id]])->assertSessionHas('ok', 'Una richiesta accolta.');
        $this->assertSame(['accolta', 'inviata'], [$della1->fresh()->stato, $generica->fresh()->stato]);
    }

    // --- Autorizzazioni

    private function iniziativa(array $dati = []): Autorizzazione
    {
        $this->post('/moduli/autorizzazioni', $dati + ['tipo' => 'uscita', 'titolo' => 'Teatro', 'dal' => '2026-12-18', 'scadenza' => '2026-12-16', 'inizio' => '09:00', 'fine' => '12:00', 'testo' => '<p>Per [alunno], costo [costo]. [data]</p><script>alert(1)</script>', 'costo' => '12.5', 'classi' => [$this->classe(1)->id]])->assertSessionHasNoErrors();

        return Autorizzazione::latest('id')->first();
    }

    public function test_docente_crea_solo_per_le_proprie_classi(): void
    {
        $this->come('docente.supplente');
        $dati = ['tipo' => 'uscita', 'titolo' => 'Teatro', 'dal' => '2026-12-18', 'scadenza' => '2026-12-16', 'testo' => 'Testo', 'classi' => [$this->classe(3)->id]];
        $this->get('/moduli/autorizzazioni/nuova')->assertOk()->assertSee('[accompagnatori]');
        $this->post('/moduli/autorizzazioni', ['classi' => [$this->classe(1)->id]] + $dati)->assertSessionHasErrors('classi.0');
        $this->post('/moduli/autorizzazioni', ['classi' => [], 'singoli' => [1]] + $dati)->assertSessionHasErrors('singoli');
        $this->post('/moduli/autorizzazioni', ['classi' => []] + $dati)->assertSessionHasErrors('classi');
        $this->post('/moduli/autorizzazioni', ['scadenza' => '2026-12-20'] + $dati)->assertSessionHasErrors('scadenza');
        $this->post('/moduli/autorizzazioni', $dati)->assertSessionHasNoErrors();
        $a = Autorizzazione::latest('id')->first();
        $this->assertCount(12, $a->alunni);
        // La bozza la vedono solo l'autore e la gestione.
        $this->come('docente.matematica');
        $this->get("/moduli/autorizzazioni/{$a->id}")->assertForbidden();
        $this->come('genitore13');
        $this->get("/moduli/autorizzazioni/{$a->id}")->assertForbidden();
        $this->post('/moduli/autorizzazioni', $dati)->assertForbidden();
        $this->come('segreteria');
        $this->get("/moduli/autorizzazioni/{$a->id}")->assertOk();
    }

    public function test_risposta_dei_genitori_con_disaccordo_e_storico(): void
    {
        $this->come('docente.arte');
        $a = $this->iniziativa();
        $this->assertStringNotContainsString('script', $a->testo);
        $url = "/moduli/autorizzazioni/{$a->id}";
        $this->post("$url/invia")->assertSessionHasNoErrors();
        $this->come('dirigente');
        $this->post("$url/decidi", ['esito' => 'approva'])->assertSessionHasNoErrors();
        $this->come('docente.arte');
        $this->post("$url/pubblica")->assertSessionHasNoErrors();
        $this->assertCount(12, end($this->avvisi)['utenti']);
        $this->put($url, ['titolo' => 'Altro'])->assertStatus(422);
        $this->delete($url)->assertStatus(422);
        $altro = $this->secondoGenitore(4);

        $this->come('genitore4');
        $this->get('/')->assertSee('Autorizzazione per');
        $this->get($url)->assertOk()->assertSee('Per '.Alunno::find(4)->nominativo)->assertSee('12,50 euro');
        $this->post("$url/risposta", ['alunno_id' => 5, 'esito' => 1])->assertForbidden();
        $this->post("$url/risposta", ['alunno_id' => 4])->assertSessionHasErrors('esito');
        $this->post("$url/risposta", ['alunno_id' => 4, 'esito' => 1, 'nota' => 'Allergia alle noci'])->assertSessionHasNoErrors();
        $esito = fn () => $a->fresh()->esiti()[4];
        $this->assertSame('autorizzato', $esito());
        $this->actingAs($altro);
        $this->post("$url/risposta", ['alunno_id' => 4, 'esito' => 0])->assertSessionHasNoErrors();
        $this->assertSame('contrasto', $esito());
        $this->assertSame('Genitori in disaccordo', end($this->avvisi)['titolo']);
        $this->post("$url/risposta", ['alunno_id' => 4, 'esito' => 1]);
        $this->assertSame('autorizzato', $esito());
        $this->assertSame(3, $a->risposte()->where('alunno_id', 4)->count());
        // Lo studente minorenne legge ma non firma.
        $this->come('studente4');
        $this->get($url)->assertOk()->assertDontSee('Non autorizzo</button>', false);
        $this->post("$url/risposta", ['alunno_id' => 4, 'esito' => 1])->assertForbidden();
        // I docenti della classe vedono l'esito, non la nota; gli altri nulla.
        $this->come('docente.inglese');
        $this->get($url)->assertOk()->assertSee('Autorizzato')->assertDontSee('noci');
        $this->assertStringNotContainsString('noci', $this->get("$url/esporta/csv")->streamedContent());
        $this->get("$url?classe={$this->classe(5)->id}")->assertOk()->assertDontSee(Alunno::find(25)->nominativo);
        $this->get("$url/pdf/4")->assertForbidden();
        $this->post("$url/carta", ['alunno_id' => 5, 'esito' => 1])->assertForbidden();
        $this->get("/registro/{$this->classe(1)->id}?data=2026-12-18")->assertOk()->assertSee('Autorizzato: 1');
        $this->come('docente.supplente');
        $this->get($url)->assertForbidden();
        $this->come('genitore5');
        $this->get("$url/pdf/4")->assertForbidden();
        $this->come('genitore4');
        $this->get("$url/pdf/4")->assertOk();

        // Il promemoria va solo a chi manca, una volta al giorno.
        $this->come('docente.arte');
        $this->get("$url/esporta/pdf")->assertOk();
        $this->get($url)->assertSee('noci');
        $this->post("$url/promemoria")->assertSessionHasNoErrors();
        $this->assertCount(11, end($this->avvisi)['utenti']);
        $this->assertNotContains('genitore4', end($this->avvisi)['utenti']);
        $this->post("$url/promemoria")->assertSessionHasErrors();

        // Dopo il termine le famiglie non cambiano più; la scuola registra il modulo su carta, che sostituisce le risposte precedenti.
        $this->actingAs($altro);
        $this->post("$url/risposta", ['alunno_id' => 4, 'esito' => 0]);
        Carbon::setTestNow('2026-12-17 08:00:00');
        $this->post("$url/risposta", ['alunno_id' => 4, 'esito' => 1])->assertSessionHasErrors();
        $this->assertSame('contrasto', $esito());
        $this->come('docente.arte');
        $this->post("$url/carta", ['alunno_id' => 4, 'esito' => 1])->assertSessionHasNoErrors();
        $this->assertSame('autorizzato', $esito());
        $this->post("$url/duplica")->assertSessionHasNoErrors();
        $this->assertNull(Autorizzazione::latest('id')->first()->pubblicata_il);
        $this->post("$url/annulla")->assertSessionHasNoErrors();
        $this->get("/registro/{$this->classe(1)->id}?data=2026-12-18")->assertDontSee('Autorizzato: 1');
    }

    public function test_lo_studente_maggiorenne_firma_per_se(): void
    {
        $this->come('dirigente');
        $a = $this->iniziativa(['classi' => [], 'singoli' => [25]]);
        $this->post("/moduli/autorizzazioni/{$a->id}/pubblica")->assertSessionHasNoErrors();
        $this->assertSame(['studente25'], end($this->avvisi)['utenti']);
        $this->come('genitore25');
        $this->get("/moduli/autorizzazioni/{$a->id}")->assertOk()->assertSee('risponde personalmente');
        $this->post("/moduli/autorizzazioni/{$a->id}/risposta", ['alunno_id' => 25, 'esito' => 0])->assertForbidden();
        $this->come('studente25');
        $this->post("/moduli/autorizzazioni/{$a->id}/risposta", ['alunno_id' => 25, 'esito' => 1])->assertSessionHasNoErrors();
        $this->assertSame('autorizzato', $a->fresh()->esiti()[25]);
    }

    // --- Consultazioni

    private function consultazione(array $dati = []): Consultazione
    {
        $this->come('segreteria');
        $this->post('/moduli/consultazioni', $dati + ['titolo' => 'Mensa', 'ruoli' => ['genitori'], 'classi' => [$this->classe(1)->id], 'apre' => '2026-12-10', 'chiude' => '2026-12-15', 'anonima' => 1, 'per_classe' => 0, 'domande' => [
            ['tipo' => 'scelta', 'etichetta' => 'Ti piace?', 'opzioni' => "Sì\nNo", 'obbligatorio' => 1], ['tipo' => 'multipla', 'etichetta' => 'Che cosa?', 'opzioni' => "Pasta\nRiso"], ['tipo' => 'scala5', 'etichetta' => 'Voto'], ['tipo' => 'area', 'etichetta' => 'Note'],
        ]])->assertSessionHasNoErrors();

        return Consultazione::latest('id')->first();
    }

    private function risponde(Consultazione $c, string $utente, array $valori)
    {
        $this->come($utente);

        return $this->post("/moduli/consultazioni/{$c->id}/risposta", ['risposte' => array_combine(array_slice(array_column($c->domande, 'id'), 0, count($valori)), $valori)]);
    }

    public function test_consultazione_anonima(): void
    {
        $c = $this->consultazione();
        $url = "/moduli/consultazioni/{$c->id}";
        $this->risponde($c, 'genitore1', ['Sì'])->assertForbidden();
        $this->come('segreteria');
        $this->post("$url/pubblica")->assertSessionHasNoErrors();
        $this->put($url, ['titolo' => 'X'])->assertStatus(422);
        $this->come('genitore1');
        $this->get('/')->assertSee('Consultazione: Mensa');
        $log = LogAttivita::count();
        $this->risponde($c, 'genitore1', ['Forse'])->assertSessionHasErrors();
        $this->risponde($c, 'genitore1', [])->assertSessionHasErrors();
        $this->risponde($c, 'genitore1', ['Sì', ['Pasta', 'Riso'], 5, 'Testo di prova'])->assertSessionHasNoErrors();
        $this->risponde($c, 'genitore1', ['No'])->assertSessionHasErrors();
        $this->risponde($c, 'genitore14', ['No'])->assertForbidden();
        $this->risponde($c, 'studente1', ['No'])->assertForbidden();
        foreach ([2, 3, 4] as $i) {
            $this->risponde($c, "genitore$i", ['No', ['Riso'], 2]);
        }
        // Nessuna traccia che colleghi persona e risposta.
        $this->assertSame($log, LogAttivita::count());
        $this->assertSame(0, DB::table('consultazione_nominali')->where('consultazione_id', $c->id)->count());
        $this->assertSame(['classe_id', 'consultazione_id', 'risposto', 'user_id'], collect((array) DB::table('consultazione_destinatari')->first())->keys()->sort()->values()->all());
        $this->assertSame(['consultazione_id', 'domanda', 'id', 'testo'], collect((array) DB::table('consultazione_testi')->first())->keys()->sort()->values()->all());
        if (DB::getDriverName() === 'sqlite') {
            $this->assertStringContainsStringIgnoringCase('without rowid', DB::table('sqlite_master')->where('name', 'consultazione_testi')->value('sql'));
        }

        // Aperta: niente esiti. Chiusa con quattro risposte: ancora niente.
        $this->come('dirigente');
        $this->get($url)->assertOk()->assertSee('4 su 12')->assertSee('dopo la chiusura')->assertDontSee('Testo di prova');
        $this->get("$url/pdf")->assertStatus(422);
        $this->put('/moduli/consultazioni/soglia', ['soglia' => 3])->assertSessionHasNoErrors();
        $this->assertSame(5, $c->fresh()->soglia, 'la soglia non cambia dopo la pubblicazione');
        $this->travelTo('2026-12-16 09:00:00');
        $this->get($url)->assertOk()->assertSee('meno di 5')->assertDontSee('Testo di prova');
        $this->get("$url/esporta/csv")->assertStatus(422);
        $this->post("$url/proroga", ['chiude' => '2026-12-20'])->assertStatus(422);
        $this->travelTo('2026-12-15 09:00:00');
        $this->risponde($c, 'genitore5', ['Sì']);
        $this->come('segreteria');
        $this->post("$url/chiudi")->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('2 (40%)')->assertSee('3 (60%)')->assertDontSee('Testo di prova')->assertSee('Troppo poche risposte');
        $this->get("$url/pdf")->assertOk();
        $this->assertStringNotContainsString('Testo di prova', $this->get("$url/esporta/csv")->streamedContent());
        $this->get("$url/esporta/csv?nominale=1")->assertStatus(422);
        $this->come('genitore1');
        $this->get($url)->assertOk()->assertDontSee('(60%)');
        $this->get("$url/pdf")->assertForbidden();
    }

    public function test_le_classi_con_poche_risposte_si_uniscono_per_sempre(): void
    {
        // Regola: il gruppo unito non deve ricavarsi per differenza.
        $this->assertSame([3], Consultazione::classiDaUnire([1 => 8, 2 => 9, 3 => 0], 0, 5));
        $this->assertSame([3, 2], Consultazione::classiDaUnire([1 => 9, 2 => 8, 3 => 2], 0, 5));
        $this->assertSame([3, 4], Consultazione::classiDaUnire([1 => 9, 2 => 8, 3 => 2, 4 => 3], 0, 5));
        $this->assertSame([2], Consultazione::classiDaUnire([1 => 9, 2 => 8], 1, 5));
        $this->assertSame([], Consultazione::classiDaUnire([1 => 9, 2 => 8], 0, 5));

        $c = $this->consultazione(['classi' => [], 'per_classe' => 1]);
        $this->post("/moduli/consultazioni/{$c->id}/pubblica");
        foreach ([1, 2, 3, 4, 5, 6, 14, 15, 16, 17, 18, 25] as $i) {
            $this->risponde($c, "genitore$i", [$i === 25 ? 'No' : 'Sì'])->assertSessionHasNoErrors();
        }
        $this->come('dirigente');
        $this->post("/moduli/consultazioni/{$c->id}/chiudi")->assertSessionHasNoErrors();
        // La quinta (una risposta) si unisce alla terza (cinque): resta visibile solo la prima.
        $e = $c->fresh()->esiti()[0];
        $this->assertSame([['1ª A', 6], ['Altri: classi con poche risposte e docenti', 6]], array_map(fn ($x) => [$x[0], $x[1]], $e['classi']));
        $this->assertSame([['Sì', 11, 91.7], ['No', 1, 8.3]], $e['valori']);
        $this->assertSame(0, DB::table('consultazione_conteggi')->where(['consultazione_id' => $c->id, 'domanda' => $c->domande[0]['id'], 'classe_id' => $this->classe(5)->id])->count());
        $this->get("/moduli/consultazioni/{$c->id}")->assertOk()->assertSee('Esiti per classe')->assertDontSee('5ª A</td>', false);
    }

    public function test_consultazione_nominale_e_destinatari(): void
    {
        $c = $this->consultazione(['anonima' => 0, 'esiti_pubblici' => 1, 'ruoli' => ['genitori', 'docenti', 'studenti']]);
        $this->post("/moduli/consultazioni/{$c->id}/pubblica")->assertSessionHasNoErrors();
        $this->assertGreaterThan(24, $c->partecipazione()[1]);
        $this->risponde($c, 'docente.italiano', ['Sì', ['Pasta'], 4, 'Buona'])->assertSessionHasNoErrors();
        $this->come('segreteria');
        $this->get("/moduli/consultazioni/{$c->id}")->assertOk()->assertSee('Buona (Manzi Clara)');
        $this->assertStringContainsString('Manzi Clara', $this->get("/moduli/consultazioni/{$c->id}/esporta/csv?nominale=1")->streamedContent());
        $this->post("/moduli/consultazioni/{$c->id}/promemoria");
        $this->assertNotContains('docente.italiano', end($this->avvisi)['utenti']);
        $this->post("/moduli/consultazioni/{$c->id}/chiudi");
        // Ai destinatari, comunque, mai i nomi e mai sotto la soglia.
        $this->come('docente.italiano');
        $this->get("/moduli/consultazioni/{$c->id}")->assertOk()->assertDontSee('Buona');
        $this->get("/moduli/consultazioni/{$c->id}/esporta/csv?nominale=1")->assertForbidden();
        // Troppo pochi destinatari per un'anonima.
        $c = $this->consultazione();
        DB::table('iscrizioni')->where('classe_id', $this->classe(1)->id)->where('alunno_id', '>', 3)->update(['al' => '2026-12-01']);
        $this->post("/moduli/consultazioni/{$c->id}/pubblica")->assertSessionHasErrors();
        $this->come('vicedirigente');
        $this->put('/moduli/consultazioni/soglia', ['soglia' => 2])->assertSessionHasErrors('soglia');
        $this->come('segreteria');
        $this->put('/moduli/consultazioni/soglia', ['soglia' => 8])->assertForbidden();
    }

    public function test_gli_avvisi_arrivano_nel_registro_senza_dati_riservati_nel_titolo(): void
    {
        $this->app->forgetInstance(Notifiche::class);
        $this->come('genitore4');
        $r = $this->chiede('uscita', 4, ['dal' => '2026-12-11', 'ora' => 3, 'risposte' => ['motivo' => 'Visita riservata']]);
        $avviso = Avviso::where('evento', 'richiesta')->where('user_id', User::firstWhere('username', 'segreteria')->id)->latest('id')->first();
        $this->assertSame('Uscita anticipata', $avviso->titolo);
        $this->assertStringEndsWith("/moduli/richieste/{$r->id}", $avviso->url);
        $this->assertSame(0, Avviso::where('titolo', 'like', '%riservata%')->orWhere('testo', 'like', '%riservata%')->count());
        $this->assertSame('Novità su una richiesta', Notifiche::titoloEsterno($avviso));
    }

    public function test_campi_non_manipolabili(): void
    {
        $attuali = [['id' => 'a', 'tipo' => 'testo', 'etichetta' => 'A', 'fisso' => true], ['id' => 'b', 'tipo' => 'testo', 'etichetta' => 'B']];
        [$campi] = Campi::componi([['id' => 'b', 'tipo' => 'numero', 'etichetta' => 'B2'], ['id' => 'b', 'tipo' => 'testo', 'etichetta' => 'Doppio'], ['id' => 'inventato', 'tipo' => 'testo', 'etichetta' => 'C']], $attuali);
        $this->assertSame('b', $campi[0]['id']);
        $this->assertCount(4, array_unique(array_column($campi, 'id')));
        $this->assertNotContains('inventato', array_column($campi, 'id'));
        $this->assertSame('a', $campi[3]['id']);
    }
}
