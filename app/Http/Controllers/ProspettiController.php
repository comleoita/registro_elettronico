<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Periodo;
use App\Services\EsportaTabella;
use App\Services\ProspettiClasse;
use App\Support\Valutazione;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Prospetto delle assenze, stampe del coordinatore e pagellina di una classe. */
class ProspettiController extends Controller
{
    public function __construct(private ProspettiClasse $prospetti) {}

    /** Le presenze di una classe le vedono i suoi docenti, il coordinatore, la dirigenza e la segreteria. */
    private function accesso(Request $request, Classe $classe): void
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $u->insegnaIn($classe) || $u->coordina($classe));
    }

    public function index(Request $request, Classe $classe)
    {
        $this->accesso($request, $classe);
        $voti = $request->user()->vedeVotiClasse($classe);

        return view('prospetti.index', ['classe' => $classe, 'voti' => $voti,
            'periodi' => $classe->annoScolastico->periodi, 'corrente' => Periodo::per(today())?->id,
            'alunni' => $voti ? $classe->alunniIl($this->prospetti->nellAnno($classe, today())) : collect()]);
    }

    private function settimanaOMese(Request $request, Classe $classe): array
    {
        $this->accesso($request, $classe);
        $dati = $request->validate(['vista' => 'nullable|in:settimana,mese', 'data' => 'nullable|date']);
        $vista = $dati['vista'] ?? 'settimana';
        $giorno = $this->prospetti->nellAnno($classe, isset($dati['data']) ? Carbon::parse($dati['data']) : today());
        [$dal, $al] = $vista === 'mese' ? [$giorno->copy()->startOfMonth(), $giorno->copy()->endOfMonth()->startOfDay()] : [$giorno->copy()->startOfWeek(), $giorno->copy()->startOfWeek()->addDays(6)];
        [$inizio, $fine] = $this->prospetti->anno($classe);
        $titolo = $vista === 'mese' ? ucfirst($giorno->translatedFormat('F Y')) : 'Settimana dal '.$dal->format('d/m/Y').' al '.$al->format('d/m/Y');

        return $this->prospetti->griglia($request->user(), $classe, $dal->copy()->max($inizio), $al->copy()->min($fine)) + [
            'classe' => $classe, 'vista' => $vista, 'giorno' => $giorno, 'titolo' => $titolo, 'legenda' => $this->prospetti->legenda(),
            'prima' => $dal->gt($inizio) ? $dal->copy()->subDay() : null, 'dopo' => $al->lt($fine) ? $al->copy()->addDay() : null,
        ];
    }

    public function assenze(Request $request, Classe $classe)
    {
        return view('prospetti.assenze', $this->settimanaOMese($request, $classe));
    }

    public function esportaAssenze(Request $request, Classe $classe, string $formato, EsportaTabella $esporta)
    {
        $d = $this->settimanaOMese($request, $classe);
        $titolo = 'Assenze '.$classe->nome.' - '.$d['titolo'];
        if ($formato === 'pdf') {
            return Pdf::loadView('pdf.prospetti.assenze', $d)->setPaper('a4', 'landscape')->download(Str::slug($titolo).'.pdf');
        }
        $colonne = ['Studente', ...$d['giorni']->map(fn ($g) => $g['data']->format('d/m'))->values(), ...array_values(config('registro.tipi_presenza'))];

        return $esporta->risposta($formato, $titolo, $colonne, $d['righe']->map(fn ($r) => [$r['alunno']->nominativo, ...$r['celle']->values(), ...array_values($r['totali'])]));
    }

    private function intervallo(Request $request, Classe $classe): array
    {
        $this->accesso($request, $classe);
        $dati = $request->validate(['dal' => 'nullable|date', 'al' => 'nullable|date|after_or_equal:dal'], ['al.after_or_equal' => 'La data finale non può precedere quella iniziale.']);
        $al = $this->prospetti->nellAnno($classe, isset($dati['al']) ? Carbon::parse($dati['al']) : today());
        $dal = isset($dati['dal']) ? Carbon::parse($dati['dal']) : (Periodo::per($al)?->inizio ?? $this->prospetti->anno($classe)[0]);
        $dal = $this->prospetti->nellAnno($classe, $dal)->min($al);

        return $this->prospetti->assenze($request->user(), $classe, $dal, $al) + ['classe' => $classe, 'dal' => $dal, 'al' => $al];
    }

    public function periodo(Request $request, Classe $classe)
    {
        return view('prospetti.periodo', $this->intervallo($request, $classe) + ['periodi' => $classe->annoScolastico->periodi]);
    }

    public function esportaPeriodo(Request $request, Classe $classe, string $formato, EsportaTabella $esporta)
    {
        $d = $this->intervallo($request, $classe);
        $titolo = 'Assenze '.$classe->nome.' dal '.$d['dal']->format('d-m-Y').' al '.$d['al']->format('d-m-Y');
        if ($formato === 'pdf') {
            return Pdf::loadView('pdf.prospetti.periodo', $d)->setPaper('a4', 'landscape')->download(Str::slug($titolo).'.pdf');
        }
        $conteggi = ProspettiClasse::conteggi();
        $colonne = ['Studente', ...array_values($conteggi), 'Da giustificare', 'Ore di assenza', 'Ore conteggiate (senza deroghe)', 'Ore di lezione', '% di assenza'];
        foreach ($d['materie'] as $m) {
            array_push($colonne, "$m->nome: ore di assenza", "$m->nome: ore di lezione", "$m->nome: %");
        }
        $numero = fn (?float $v) => $v === null ? '' : Valutazione::numero($v, 1);
        $righe = $d['alunni']->map(function ($a) use ($d, $numero, $conteggi) {
            $f = $d['totali'][$a->id];
            $r = [$a->nominativo, ...array_map(fn ($k) => $f[$k] ?? 0, array_keys($conteggi)), $f['da_giustificare'], $f['ore'], $f['ore_conteggiate'], $d['dovute'][$a->id], $numero(ProspettiClasse::percentuale($f['ore_conteggiate'], $d['dovute'][$a->id]))];
            foreach ($d['materie'] as $m) {
                $ass = $d['perMateria'][$m->id]['assenze'][$a->id] ?? 0;
                $svolte = $d['perMateria'][$m->id]['svolte'][$a->id] ?? 0;
                array_push($r, $ass, $svolte, $numero(ProspettiClasse::percentuale($ass, $svolte)));
            }

            return $r;
        });

        return $esporta->risposta($formato, $titolo, $colonne, $righe);
    }

    /** Voti e presenze fino a oggi, di uno studente o di tutta la classe: solo coordinatore e dirigenza. */
    public function pagellina(Request $request, Classe $classe)
    {
        $u = $request->user();
        $this->consenti($u->vedeVotiClasse($classe));
        $dati = $request->validate(['periodo' => 'nullable|integer', 'alunno' => 'nullable|integer']);
        $periodi = $classe->annoScolastico->periodi;
        abort_if($periodi->isEmpty(), 422, 'Definire i periodi dell\'anno scolastico.');
        $periodo = isset($dati['periodo']) ? $periodi->firstWhere('id', (int) $dati['periodo']) : (Periodo::per(today()) ?? $periodi->filter(fn ($p) => $p->inizio->lte(today()))->last() ?? $periodi->first());
        abort_unless($periodo, 404);
        abort_if($periodo->inizio->gt(today()), 422, 'Il periodo scelto non è ancora cominciato.');
        $al = $periodo->fine->copy()->min(today());

        // L'elenco è quello di chi è in classe adesso; il periodo decide solo voti e presenze.
        $alunni = $classe->alunniIl($this->prospetti->nellAnno($classe, today()));
        if (! empty($dati['alunno'])) {
            $alunni = $alunni->where('id', (int) $dati['alunno'])->values();
            abort_if($alunni->isEmpty(), 404);
        }
        abort_if($alunni->isEmpty(), 422, 'Nessuno studente nella classe.');

        $nome = Str::slug('pagellina '.$classe->nome.' '.(empty($dati['alunno']) ? 'classe' : $alunni[0]->nominativo));

        return Pdf::loadView('pdf.prospetti.pagellina', ['classe' => $classe, 'periodo' => $periodo, 'al' => $al,
            'schede' => $this->prospetti->pagelline($classe, $alunni, $periodo->inizio, $al)])->setPaper('a4')->download("$nome.pdf");
    }
}
