<?php

namespace App\Http\Controllers;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Voto;
use App\Services\Azioni\Voti;
use App\Services\EsportaTabella;
use App\Support\Valutazione;
use Illuminate\Http\Request;

class VotoController extends Controller
{
    public function __construct(private Voti $azioni) {}

    public function index(Request $request)
    {
        return view('voti.index', $this->azioni->index($request));
    }

    public function show(Request $request, Cattedra $cattedra)
    {
        return view('voti.show', $this->azioni->show($request, $cattedra));
    }

    public function esporta(Request $request, Cattedra $cattedra, string $formato, EsportaTabella $esporta)
    {
        $this->azioni->accesso($request, $cattedra);
        $p = $this->azioni->periodo($request);
        $voti = $this->azioni->voti($cattedra, $p);

        return $esporta->risposta($formato, "Voti {$cattedra->classe->nome} {$cattedra->materia_gruppo} {$p->nome}", ['Studente', 'Voti', 'Media'],
            $cattedra->alunniIl()->map(function ($a) use ($voti, $cattedra) {
                $v = $voti[$a->id] ?? collect();

                return [$a->nominativo, $v->map(fn ($x) => $x->testo.' ('.$x->data->format('d/m').')')->join('; '), Valutazione::mediaTesto(Valutazione::media($v), $cattedra->classe->ordine, $cattedra->materia->tipo)];
            }));
    }

    public function store(Request $request, Cattedra $cattedra)
    {
        return $this->prosegui($this->azioni->store($request, $cattedra));
    }

    public function edit(Request $request, Voto $voto)
    {
        $this->azioni->modificabile($request, $voto);

        return view('voti.form', ['voto' => $voto]);
    }

    public function update(Request $request, Voto $voto)
    {
        return $this->prosegui($this->azioni->update($request, $voto));
    }

    public function destroy(Request $request, Voto $voto)
    {
        return $this->prosegui($this->azioni->destroy($request, $voto));
    }

    /** Quadro delle medie per coordinatore e dirigenza. */
    public function classe(Request $request, Classe $classe)
    {
        return view('voti.classe', $this->azioni->classe($request, $classe));
    }
}
