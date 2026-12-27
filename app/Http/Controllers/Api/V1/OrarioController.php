<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Settimana;
use App\Models\Classe;
use App\Services\Azioni\OrarioConsultazione;
use Illuminate\Http\Request;

class OrarioController extends ApiController
{
    public function __construct(private OrarioConsultazione $azioni) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $s = $this->azioni->soggetti();
        $classe = $u->famiglia() ? $u->alunniSeguiti()->first()?->classe : null;
        $proprio = match (true) {
            $classe !== null => ['tipo' => 'classe', 'id' => $classe->id, 'gruppo_id' => $this->azioni->proprioGruppo($request, $classe)],
            $u->docente && isset($s['docente'][$u->docente->id]) => ['tipo' => 'docente', 'id' => $u->docente->id, 'gruppo_id' => null],
            default => null,
        };

        return $this->dati(['proprio' => $proprio, 'classi' => Settimana::voci($s['classe']), 'docenti' => Settimana::voci($s['docente']), 'aule' => Settimana::voci($s['aula'])]);
    }

    public function show(Request $request, string $tipo, int $id)
    {
        $nome = $this->azioni->soggetti()[$tipo][$id] ?? abort(404);
        $gruppi = $tipo === 'classe' ? Classe::with('gruppi')->findOrFail($id)->gruppi : collect();
        $lezioni = $this->azioni->filtra($this->azioni->lezioni()->with(['cattedra.docente', 'cattedra.classe.aula', 'cattedra.gruppo', 'cattedra.materia', 'aulaAssegnata', 'cattedra.sostituzioni' => fn ($q) => $q->valideIl()->with('supplente')]), $tipo, $id)->orderBy('giorno')->orderBy('ora')->get();
        $lezioni = $this->azioni->delGruppo($lezioni, $gruppi->firstWhere('id', $request->integer('gruppo')));

        return $this->dati(['tipo' => $tipo, 'id' => $id, 'nome' => $nome, 'gruppi' => self::tutte($gruppi, fn ($g) => ['id' => $g->id, 'nome' => $g->nome]), 'lezioni' => self::tutte($lezioni, Settimana::lezione(...)),
            'disposizioni' => $tipo === 'docente' ? Settimana::disposizioni($this->azioni->disposizioni($id)->first()) : []]);
    }
}
