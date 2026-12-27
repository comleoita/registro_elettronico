<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Docente;
use App\Services\ClasseVirtuale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Ricerca veloce del personale: studenti, classi e docenti che l'utente può già aprire. */
class CercaController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $u = $request->user();
        $parole = array_slice(preg_split('/\s+/', trim((string) $request->string('q')), -1, PREG_SPLIT_NO_EMPTY), 0, 4);
        if (mb_strlen(implode('', $parole)) < 2) {
            return response()->json([]);
        }
        $persona = function ($q) use ($parole) {
            foreach ($parole as $p) {
                $q->where(fn ($w) => $w->where('cognome', 'like', "%$p%")->orWhere('nome', 'like', "%$p%"));
            }
            $q->orderBy('cognome')->orderBy('nome')->limit(8);
        };
        $mie = $u->gestione() ? null : $u->cattedreAttive()->pluck('classe_id')->merge($u->classiCoordinate()->pluck('id'))->unique();
        $semplice = fn (string $s) => mb_strtolower(preg_replace('/[^\pL\pN]/u', '', str_replace('ª', '', $s)));
        $cercata = $semplice(implode('', $parole));

        $classi = Classe::correnti()->when($mie, fn ($q) => $q->whereIn('id', $mie))->get()
            ->filter(fn ($c) => str_starts_with($semplice($c->nome), $cercata))->take(5)
            ->map(fn ($c) => ['tipo' => 'Classe', 'nome' => $c->nome_completo, 'url' => route('classi.show', $c)]);
        $alunni = Alunno::with('iscrizioneCorrente.classe')->when($mie, fn ($q) => $q->whereHas('iscrizioneCorrente', fn ($i) => $i->whereIn('classe_id', $mie)))->tap($persona)->get()
            ->filter(fn ($a) => $u->vedeAlunno($a))
            ->map(fn ($a) => ['tipo' => 'Studente', 'nome' => $a->nominativo.($a->classe ? ' - '.$a->classe->nome : ''), 'url' => route('alunni.show', $a)]);
        $docenti = $u->gestione() ? Docente::query()->tap($persona)->get()->map(fn ($d) => ['tipo' => 'Docente', 'nome' => $d->nominativo, 'url' => route('docenti.show', $d)]) : collect();

        $corsi = $u->insegnante() && modulo('corsi') ? app(ClasseVirtuale::class)->delDocente($u)->filter(fn ($c) => str_contains($semplice("$c->nome $c->sottotitolo"), $cercata))->take(5)
            ->map(fn ($c) => ['tipo' => 'Corso', 'nome' => "$c->nome - $c->sottotitolo", 'url' => route('corsi.show', $c)]) : collect();

        return response()->json($classi->concat($alunni)->concat($docenti)->concat($corsi)->values());
    }
}
