<?php

namespace Tests\Feature;

use App\Http\Api\Contratto;
use App\Http\Api\OpenApi;
use App\Models\Impostazione;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\ExpectationFailedException;
use Tests\ApiTestCase;

class ApiContrattoTest extends ApiTestCase
{
    private const RUOLI = ['dirigente', 'segreteria', 'docente.italiano', 'docente.scienze', 'genitore1', 'studente1'];

    public function test_ogni_rotta_e_descritta_e_ogni_descrizione_ha_la_sua_rotta(): void
    {
        $rotte = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1'))->flatMap(fn ($r) => array_map(fn ($m) => $m.' '.substr($r->uri(), 6), array_diff($r->methods(), ['HEAD'])))->sort()->values()->all();
        $documento = $this->getJson('/api/openapi.json')->assertOk()->json();
        $descritte = collect($documento['paths'])->flatMap(fn ($metodi, $percorso) => array_map(fn ($m) => strtoupper($m).' '.$percorso, array_keys($metodi)))->sort()->values()->all();
        $this->assertSame($rotte, $descritte);
        $this->assertSame('3.1.0', $documento['openapi']);

        $operazioni = collect($documento['paths'])->flatMap(fn ($m) => array_values($m));
        $this->assertSame($operazioni->count(), $operazioni->pluck('operationId')->unique()->count(), 'Ogni operazione ha un nome diverso.');
        foreach ($operazioni as $o) {
            $this->assertNotEmpty($o['summary']);
            $this->assertNotEmpty($o['tags']);
        }
        // I riferimenti portano tutti a uno schema che esiste.
        preg_match_all('~"\$ref":"#/components/(\w+)/(\w+)"~', json_encode($documento, JSON_UNESCAPED_SLASHES), $m, PREG_SET_ORDER);
        foreach ($m as [, $tipo, $nome]) {
            $this->assertArrayHasKey($nome, $documento['components'][$tipo]);
        }
        $usati = array_unique(array_column($m, 2));
        $this->assertSame([], array_values(array_diff(array_keys($documento['components']['schemas']), $usati)), 'Schemi mai usati.');
    }

    public function test_la_guida_elenca_tutte_le_funzioni(): void
    {
        preg_match_all('~^\| `((?:GET|POST|PUT|DELETE) [^`]+)`~m', file_get_contents(base_path('api.md')), $m);
        $rotte = array_map(fn ($r) => $r['metodo'].' '.$r['percorso'], Contratto::rotte());
        $this->assertEqualsCanonicalizing($rotte, $m[1]);
    }

    public function test_contratto_ben_scritto(): void
    {
        $nomi = [];
        foreach (Contratto::gruppi() as $file => $g) {
            foreach ($g['schemi'] ?? [] as $nome => $campi) {
                $this->assertNotContains($nome, $nomi, "Schema \"$nome\" ripetuto in $file.");
                $nomi[] = $nome;
                array_map(Contratto::schema(...), $campi);
            }
        }
        foreach (Contratto::rotte() as $r) {
            $rotta = Route::getRoutes()->getByName($r['nome']);
            $this->assertNotNull($rotta, $r['nome']);
            $this->assertTrue($r['risposta'] !== null || $r['scarica'] !== null, $r['nome'].': manca la risposta.');
            $middleware = $rotta->gatherMiddleware();
            $this->assertNotContains(StartSession::class, app('router')->gatherRouteMiddleware($rotta), 'Le API non hanno sessione.');
            $this->assertSame($r['permesso'] !== 'tutti', in_array('can:'.$r['permesso'], $middleware, true), $r['nome']);
            array_map(Contratto::schema(...), $r['query'] + $r['corpo']);
        }
        $this->assertArrayHasKey('registro', OpenApi::documento()['components']['securitySchemes']['accesso']['flows']['authorizationCode']['scopes']);
    }

    /** Legge tutto ciò che si può leggere, con ogni ruolo: mai un errore interno e solo i campi dichiarati. */
    public function test_letture_di_ogni_ruolo(): void
    {
        Impostazione::scrivi('api_attive', '1');
        $lette = $guasti = [];
        foreach (self::RUOLI as $chi) {
            foreach (Contratto::rotte() as $r) {
                if ($r['metodo'] !== 'GET' || $r['scarica']) {
                    continue;
                }
                foreach ($this->percorsi($r) as $percorso) {
                    $this->travel(1)->seconds();
                    try {
                        $x = $this->api($chi, 'GET', $percorso);
                    } catch (ExpectationFailedException $e) {
                        $guasti[] = "$chi: ".$e->getMessage();

                        continue;
                    }
                    if (str_contains((string) $x->exception?->getMessage(), 'più nell\'archivio')) {
                        continue; // I file dei dati di esempio non ci sono durante le prove.
                    }
                    if (! in_array($x->status(), [200, 403, 404], true)) {
                        $guasti[] = "$chi $percorso: ".($x->exception ? $x->exception->getMessage().' '.basename($x->exception->getFile()).':'.$x->exception->getLine() : $x->getContent());
                    }
                    if ($x->isOk()) {
                        $lette[$r['nome']] = true;
                    }
                }
            }
        }
        $this->assertSame([], $guasti);
        $previste = collect(Contratto::rotte())->filter(fn ($r) => $r['metodo'] === 'GET' && ! $r['scarica'])->pluck('nome')->all();
        $this->assertSame([], array_values(array_diff($previste, array_keys($lette))), 'Rotte mai lette da nessuno.');
    }

    /** Scritture senza dati e file di chiunque: si risponde sempre con un errore scritto, mai con un guasto. */
    public function test_scritture_vuote_e_file(): void
    {
        $guasti = [];
        foreach (self::RUOLI as $chi) {
            foreach (Contratto::rotte() as $r) {
                if (($r['metodo'] === 'GET' && ! $r['scarica']) || str_starts_with($r['percorso'], 'io/')) {
                    continue;
                }
                foreach (array_slice($this->percorsi($r), 0, 2) as $percorso) {
                    $this->travel(2)->seconds();
                    $x = $this->api($chi, $r['metodo'], $percorso);
                    if (str_contains((string) $x->exception?->getMessage(), 'più nell\'archivio')) {
                        continue; // I file dei dati di esempio non ci sono durante le prove.
                    }
                    if (! in_array($x->status(), [200, 403, 404, 422], true) || (! $x->isOk() && ! is_string($x->json('errore.messaggio')))) {
                        $guasti[] = "$chi {$r['metodo']} $percorso {$x->status()}: ".($x->exception ? $x->exception->getMessage().' '.basename($x->exception->getFile()).':'.$x->exception->getLine() : '');
                    }
                }
            }
        }
        $this->assertSame([], $guasti);
    }

    /** @return list<string> percorsi con numeri veri: i primi elementi di ogni tabella */
    private function percorsi(array $r): array
    {
        $rotta = Route::getRoutes()->getByName($r['nome']);
        $modelli = collect($rotta->signatureParameters(['subClass' => UrlRoutable::class]))->mapWithKeys(fn ($p) => [$p->getName() => $p->getType()->getName()]);
        $percorsi = [$r['percorso']];
        preg_match_all('/\{(\w+)\}/', $r['percorso'], $m);
        foreach ($m[1] as $p) {
            $valori = $r['testi'][$p] ?? (isset($modelli[$p]) ? DB::table((new $modelli[$p])->getTable())->orderBy('id')->limit(4)->pluck('id')->all() : [1, 2]);
            $percorsi = array_merge([], ...array_map(fn ($x) => array_map(fn ($v) => str_replace("{{$p}}", (string) $v, $x), $valori), $percorsi));
        }

        return array_slice($percorsi, 0, 8);
    }
}
