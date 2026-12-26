<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Sito\SitoController;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Contratto;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\EventoPresenza;
use App\Models\OrarioLezione;
use App\Models\Riunione;
use App\Models\SupplenzaOraria;
use App\Services\Frequenza;
use App\Services\Sito;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request, Frequenza $frequenza)
    {
        $u = $request->user();
        if (! $u) {
            return app(Sito::class)->attivo() ? app(SitoController::class)->home($request) : redirect()->guest(route('login'));
        }
        $oggi = today()->format('Y-m-d');
        $dati = [
            'circolari' => $u->circolari()->whereNotNull('pubblicata_il')
                ->where(fn ($q) => $q->whereNull('visibile_fino')->orWhere('visibile_fino', '>=', $oggi))
                ->orderByDesc('pubblicata_il')->limit(5)->get(),
            'riunioni' => Riunione::with('aula')->whereIn('stato', ['convocata', 'in_corso'])->where('data', '>=', $oggi)->whereHas('partecipanti', fn ($q) => $q->where('user_id', $u->id))->orderBy('data')->orderBy('inizio')->limit(5)->get(),
            'daFirmare' => Riunione::daFirmare($u)->count(),
            'daLeggere' => $u->circolari()->wherePivotNull('letta_il')->count(),
        ];
        if ($u->famiglia()) {
            $dati['alunni'] = $u->alunniSeguiti()->map(fn ($a) => [
                'alunno' => $a,
                'classe' => $a->classe,
                'frequenza' => $a->classe ? $frequenza->alunno($a, $a->classe) : null,
                'voti' => $a->voti()->with(['materia', 'classe'])->orderByDesc('data')->orderByDesc('id')->limit(5)->get(),
                'agenda' => $a->classe ? EventoAgenda::with('materia')->perAlunno($a, $a->classe)->whereBetween('data', [$oggi, today()->addDays(7)->format('Y-m-d')])->orderBy('data')->get() : collect(),
            ]);

            return view('home.famiglia', $dati);
        }
        if ($u->insegnante()) {
            $cattedre = $u->cattedreAttive();
            $dati += [
                'cattedre' => $cattedre,
                'coordinate' => $u->classiCoordinate(),
                'orario' => OrarioLezione::with(['cattedra.classe', 'cattedra.materia'])->whereIn('cattedra_id', $cattedre->pluck('id'))->where('giorno', today()->dayOfWeekIso)->orderBy('ora')->get(),
                'disposizioni' => $u->docente->disposizioni()->where('giorno', today()->dayOfWeekIso)->orderBy('ora')->pluck('ora'),
                'supplenze' => SupplenzaOraria::with(['classe', 'docenteAssente'])->where('supplente_id', $u->docente->id)->where('data', '>=', $oggi)->orderBy('data')->orderBy('ora')->get(),
            ];
        }
        if ($u->gestione()) {
            $dati += [
                'numeri' => [
                    'Studenti iscritti' => Alunno::whereHas('iscrizioneCorrente', fn ($q) => $q->whereNull('al'))->count(),
                    'Classi' => Classe::correnti()->count(),
                    'Docenti in servizio' => Docente::where('attivo', true)->get()->filter->inServizio()->count(),
                    'Studenti assenti oggi' => EventoPresenza::where('data', $oggi)->where('tipo', 'assenza')->count(),
                ],
                'scadenze' => Contratto::with('docente')->whereBetween('al', [$oggi, today()->addDays(30)->format('Y-m-d')])->orderBy('al')->get(),
            ];
        }

        return view('home.personale', $dati);
    }
}
