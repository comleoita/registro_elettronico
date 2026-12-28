<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Scrutinio;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Chiama ogni rotta riservata, comprese quelle aggiunte in futuro: chi non lavora a scuola non deve entrare. */
class RotteProtetteTest extends TestCase
{
    public static function chi(): array
    {
        return ['estraneo' => [null], 'studente' => ['studente1'], 'genitore' => ['genitore1']];
    }

    #[DataProvider('chi')]
    public function test_rotte_riservate(?string $chi): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Scrutinio::create(['classe_id' => Classe::correnti()->first()->id, 'periodo_id' => anno_corrente()->periodi[0]->id]);
        $aperte = [];
        $provate = 0;
        foreach (Route::getRoutes() as $r) {
            $filtri = array_filter($r->gatherMiddleware(), 'is_string');
            // Per studenti e genitori contano le rotte del personale; per chi è fuori, tutte quelle con l'accesso.
            if (! in_array('auth', $filtri, true) || ($chi && ! preg_grep('/^can:(?!famiglia)/', $filtri))) {
                continue;
            }
            $url = $this->indirizzo($r);
            foreach (array_diff($r->methods(), ['HEAD']) as $metodo) {
                auth()->forgetGuards();
                $this->flushSession();
                if ($chi) {
                    $this->come($chi);
                }
                $x = $this->call($metodo, $url);
                $stato = $x->getStatusCode();
                $provate++;
                if (! in_array($stato, [401, 403, 404, 405], true) && ! ($chi === null && $stato === 302 && str_ends_with((string) $x->headers->get('Location'), '/login'))) {
                    $aperte[] = "$metodo $url: $stato";
                }
            }
        }
        $this->assertSame([], $aperte);
        $this->assertGreaterThan(400, $provate);
    }

    public function test_scrutini_chiusi_a_studenti_e_genitori(): void
    {
        $mio = User::firstWhere('username', 'studente1')->alunno;
        foreach ([[], ['stato' => 'chiuso', 'chiuso_il' => now()]] as $i => $stato) {
            $s = Scrutinio::create(['classe_id' => $mio->classe->id, 'periodo_id' => anno_corrente()->periodi[$i]->id] + $stato);
            foreach (['studente1', 'genitore1'] as $chi) {
                $this->come($chi);
                foreach (['', '/seduta', "/alunni/{$mio->id}", "/pagella/{$mio->id}", '/stampa/tabellone'] as $p) {
                    $this->get("/scrutini/{$s->id}$p")->assertForbidden();
                }
                $this->post("/scrutini/{$s->id}/chiudi")->assertForbidden();
            }
        }
    }

    private function indirizzo(\Illuminate\Routing\Route $r): string
    {
        $modelli = [];
        foreach ($r->signatureParameters(['subClass' => Model::class]) as $p) {
            $modelli[$p->getName()] = $p->getType()->getName();
        }
        $url = $r->uri();
        foreach ($r->parameterNames() as $n) {
            $x = isset($modelli[$n]) ? $modelli[$n]::query()->first() : null;
            $campo = $r->bindingFieldFor($n);
            $regola = $r->wheres[$n] ?? '';
            $v = $x ? ($campo ? $x->{$campo} : $x->getRouteKey()) : (preg_match('/^[a-z_-]+(\|[a-z_-]+)*$/', $regola) ? strtok($regola, '|') : '1');
            $url = preg_replace('/\{'.preg_quote($n, '/').'(:[^}]*)?\??\}/', rawurlencode((string) $v), $url);
        }

        return '/'.ltrim($url, '/');
    }
}
