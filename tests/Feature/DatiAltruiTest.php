<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\EventoPresenza;
use App\Models\Impostazione;
use App\Models\Modulo;
use App\Models\Nota;
use App\Models\Richiesta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ApiTestCase;
use Tests\Support\DatiVittima;

/** Chi cambia un identificativo nell'indirizzo o nel corpo non arriva ai dati di un altro studente; il proprietario sì. */
class DatiAltruiTest extends ApiTestCase
{
    private DatiVittima $v;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::fake();
        Storage::persistentFake();
        // Come in una scuola vera: la pagina d'errore dello sviluppo elenca le query, anche quelle che creano la vittima.
        config(['app.debug' => false]);
        $this->v = DatiVittima::crea();
        Cache::flush();
    }

    private function testo(TestResponse $r): string
    {
        return $r->headers.(string) ($r->baseResponse->getContent() ?: $r->streamedContent());
    }

    public static function aggressori(): array
    {
        return ['studente' => ['studente1'], 'genitore' => ['genitore1'], 'docente di altre classi' => ['elio.estraneo']];
    }

    /** Ogni rotta di lettura con un identificativo, comprese PDF, allegati, esportazioni e quelle aggiunte in futuro. */
    #[DataProvider('aggressori')]
    public function test_nessun_indirizzo_mostra_dati_altrui(string $chi): void
    {
        $this->come($chi);
        $guasti = [];
        $provate = 0;
        foreach (Route::getRoutes() as $r) {
            if (! in_array('GET', $r->methods(), true) || ! $r->parameterNames() || str_starts_with($r->uri(), 'api/')) {
                continue;
            }
            $x = $this->get($url = $this->conVittima($r));
            $provate++;
            // I file dei dati dimostrativi possono mancare: li cancellano gli altri test.
            $manca = str_contains((string) $x->exception?->getMessage(), "non si trova più nell'archivio");
            if (($x->getStatusCode() >= 500 && ! $manca) || str_contains($this->testo($x), DatiVittima::SEGRETO)) {
                $guasti[] = "$url: ".$x->getStatusCode();
            }
        }
        $this->assertSame([], $guasti);
        $this->assertGreaterThan(250, $provate);
    }

    public function test_gli_stessi_indirizzi_si_aprono_al_proprietario(): void
    {
        $r = $this->v->righe;
        $id = fn ($k) => $r[$k]->id;
        $pagine = ["/certificati/{$id('certificato')}/pdf", "/pagelline/{$id('pagellina')}/studenti/2", "/scrutini/{$id('scrutinio')}/pagella/2", "/moduli/richieste/{$id('richiesta')}", "/moduli/richieste/{$id('richiesta')}/pdf",
            "/allegati/{$id('allegato_richiesta')}", "/allegati/{$id('allegato_consegna')}", "/mensa/diete/{$id('dieta')}/certificato", "/scuola-lavoro/percorsi/{$id('percorso')}", "/scuola-lavoro/documenti/{$id('fsl_documento')}", "/erasmus/documenti/{$id('erasmus_documento')}",
            '/famiglia/2/voti', '/famiglia/2/assenze', '/famiglia/2/note', '/famiglia/2/documenti', '/famiglia/2/scrutini'];
        foreach ($pagine as $p) {
            $this->come($this->v->genitore->username);
            $this->assertSame(200, $this->get($p)->getStatusCode(), $p);
            foreach (['studente1', 'genitore1', 'elio.estraneo'] as $chi) {
                $this->come($chi);
                $this->assertSame(403, $this->get($p)->getStatusCode(), "$chi $p");
            }
        }
    }

    public function test_api_con_il_token_di_un_altro(): void
    {
        $id = fn ($k) => $this->v->righe[$k]->id;
        $lettura = ["pagelle/{$id('scrutinio')}/2/pdf", "pagelline/{$id('pagellina')}/2/pdf", "certificati/{$id('certificato')}/pdf", "richieste/{$id('richiesta')}", "allegati/{$id('allegato_richiesta')}"];
        foreach (['agenda', 'assenze', 'colloqui', 'documenti', 'lezioni', 'note', 'scrutini', 'sostegno', 'voti'] as $s) {
            $lettura[] = "alunni/2/$s";
        }
        $scrittura = [['POST', "assenze/{$id('assenza')}/giustifica", ['motivazione' => 'X']], ['DELETE', "colloqui/prenotazioni/{$id('prenotazione')}"], ['POST', "richieste/{$id('richiesta')}/annulla"],
            ['PUT', "voti/{$id('voto')}", ['valore' => 10]], ['DELETE', "voti/{$id('voto')}"], ['POST', "registro/note/{$id('nota')}/annulla"], ['POST', "registro/eventi/{$id('assenza')}/giustifica", ['motivazione' => 'X']],
            ['POST', 'registro/1/note', ['data' => '2026-12-10', 'tipo' => 'didattica', 'testo' => 'X', 'alunni' => [2]]], ['POST', 'registro/1/presenze', ['data' => '2026-12-10', 'alunni' => [2], 'stato' => 'presente']]];
        $prima = [$this->v->righe['voto']->fresh()->toArray(), EventoPresenza::count(), Nota::count(), Richiesta::pluck('stato')->all()];
        foreach (['studente1', 'genitore1', 'elio.estraneo'] as $chi) {
            foreach ($lettura as $p) {
                $this->assertSame(403, $this->api($chi, 'GET', $p)->getStatusCode(), "$chi $p");
            }
            foreach ($scrittura as $x) {
                [$metodo, $p, $dati] = $x + [2 => []];
                $this->assertSame(403, $this->api($chi, $metodo, $p, $dati)->getStatusCode(), "$chi $metodo $p");
            }
        }
        $this->assertSame($prima, [$this->v->righe['voto']->fresh()->toArray(), EventoPresenza::count(), Nota::count(), Richiesta::pluck('stato')->all()]);
        foreach ($lettura as $p) {
            $this->assertSame(200, $this->api($this->v->genitore->username, 'GET', $p)->getStatusCode(), $p);
        }
        $this->api($this->v->genitore->username, 'POST', "assenze/{$id('assenza')}/giustifica", ['motivazione' => 'Visita'])->assertOk();
    }

    public function test_identificativi_altrui_nel_corpo(): void
    {
        $modulo = Modulo::firstWhere('codice', 'uscita');
        $dati = fn (int $alunno) => ['alunno_id' => $alunno, 'dal' => '2026-12-14', 'ora' => 4, 'risposte' => collect($modulo->campi)->mapWithKeys(fn ($c, $i) => [$c['id'] ?? $i => 'Visita'])->all()];
        $conta = fn () => Richiesta::where('alunno_id', 2)->count();
        $prima = $conta();
        $this->come('genitore1');
        $this->post("/moduli/richieste/nuova/{$modulo->id}", $dati(2))->assertSessionHasErrors('alunno_id');
        $this->post("/moduli/richieste/nuova/{$modulo->id}", ['alunno_id' => 1, 'figlio' => 2] + $dati(1));
        $this->assertSame($prima, $conta());
        $this->post('/accesso/profili', ['utente' => $this->v->genitore->id, 'password' => 'Registro2026'])->assertStatus(403);
        $this->come($this->v->genitore->username);
        $this->post("/moduli/richieste/nuova/{$modulo->id}", $dati(2))->assertSessionHasNoErrors();
        $this->assertSame($prima + 1, $conta());
    }

    /** La sostituzione libera, se la scuola la spegne, chiude anche la firma nelle classi di altri. */
    public function test_docente_e_registro_di_un_altra_classe(): void
    {
        Impostazione::scrivi('firma_sostituzione_libera', '0');
        $this->actingAs($this->v->estraneo);
        $g = '2026-12-10';
        $this->post('/registro/1/note', ['data' => $g, 'tipo' => 'didattica', 'testo' => 'X', 'alunni' => [2]])->assertForbidden();
        $this->post('/registro/1/presenza', ['data' => $g, 'alunni' => [2], 'stato' => 'presente'])->assertForbidden();
        $this->post('/registro/1/presenza-ora', ['data' => $g, 'ora' => 1, 'alunno_id' => 2, 'stato_ora' => 'assente'])->assertForbidden();
        $this->post('/registro/1/firma', ['data' => $g, 'ora' => 6, 'ore' => 1, 'tipo' => 'sostituzione'])->assertForbidden();
    }

    /** Indirizzo con le righe della vittima; per gli archivi senza una sua riga, la prima che c'è. */
    private function conVittima(\Illuminate\Routing\Route $r): string
    {
        $url = $r->uri();
        $modelli = [];
        foreach ($r->signatureParameters(['subClass' => Model::class]) as $p) {
            $modelli[$p->getName()] = $p->getType()->getName();
        }
        foreach ($r->parameterNames() as $n) {
            $classe = $modelli[$n] ?? null;
            $x = $classe === Alunno::class ? $this->v->alunno : ($classe ? collect($this->v->righe)->first(fn ($m) => $m::class === $classe) ?? $classe::query()->first() : null);
            $regola = $r->wheres[$n] ?? '';
            $valore = $x ? ($x->{$r->bindingFieldFor($n) ?? $x->getRouteKeyName()}) : ($n === 'alunno' ? 2 : (preg_match('/^[a-z_-]+(\|[a-z_-]+)*$/', $regola) ? strtok($regola, '|') : 1));
            $url = preg_replace('/\{'.preg_quote($n, '/').'(:[^}]*)?\??\}/', rawurlencode((string) $valore), $url);
        }

        return '/'.ltrim($url, '/');
    }
}
