<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\CertificazioneCompetenze;
use App\Models\Classe;
use App\Models\Scrutinio;
use App\Services\Competenze;
use App\Services\CopieProtocollate;
use App\Services\GestoreScrutinio;
use App\Services\Notifiche;
use App\Services\Protocollo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Certificazione delle competenze: si compila nello scrutinio finale e si rilascia con la pubblicazione. */
class CompetenzeController extends Controller
{
    public function __construct(private Competenze $competenze, private GestoreScrutinio $gestore) {}

    public function classi(Request $request)
    {
        $u = $request->user();
        $classi = Classe::correnti()->get()->filter(fn ($c) => Competenze::modello($c) && ($u->gestione() || $u->coordina($c) || $u->insegnaIn($c)));
        $scrutini = Scrutinio::whereIn('classe_id', $classi->pluck('id'))->whereHas('periodo', fn ($q) => $q->where('finale', true))->get()->keyBy('classe_id');

        return view('competenze.classi', ['classi' => $classi, 'scrutini' => $scrutini, 'salvate' => CertificazioneCompetenze::whereIn('scrutinio_id', $scrutini->pluck('id'))->get()->groupBy('scrutinio_id')->map(fn ($g) => $g->filter(fn ($c) => ! $this->competenze->mancanti($c))->count())]);
    }

    public function apri(Request $request, Classe $classe)
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $u->coordina($classe) || $u->insegnaIn($classe));
        $finale = $classe->annoScolastico->periodi->firstWhere('finale', true);
        abort_unless($finale && Competenze::modello($classe), 404, 'Per questa classe non è prevista la certificazione delle competenze.');

        return ($s = $this->gestore->aperto($classe, $finale)) ? redirect()->route('competenze.index', $s)
            : redirect()->route('competenze.classi')->withErrors("Le certificazioni della {$classe->nome} si compilano quando lo scrutinio finale è aperto.");
    }

    /** Alunni dello scrutinio, dopo aver controllato accesso e classe. */
    private function alunni(Request $request, Scrutinio $s): Collection
    {
        $s->loadMissing(['classe.annoScolastico', 'periodo']);
        $this->consenti($request->user()->vedeScrutinio($s));
        abort_unless(Competenze::prevista($s), 404, 'Per questo scrutinio non è prevista la certificazione delle competenze.');

        return $this->gestore->alunni($s);
    }

    public function index(Request $request, Scrutinio $scrutinio)
    {
        $alunni = $this->alunni($request, $scrutinio);
        $elenco = $this->competenze->elenco($scrutinio, $alunni);

        return view('competenze.index', ['s' => $scrutinio, 'alunni' => $alunni, 'certificazioni' => $elenco, 'modello' => Competenze::modello($scrutinio->classe),
            'mancanti' => $elenco->map(fn ($c) => $this->competenze->mancanti($c)), 'modifica' => $this->competenze->modifica($request->user(), $scrutinio), 'rilascia' => $this->rilascia($request, $scrutinio)]);
    }

    private function modificabile(Request $request, Scrutinio $s): void
    {
        abort_if($s->pubblicato_il !== null && $request->user()->gestisceScrutinio($s), 422, 'Lo scrutinio è pubblicato: la dirigenza deve prima revocare la pubblicazione.');
        $this->consenti($this->competenze->modifica($request->user(), $s));
    }

    public function proponi(Request $request, Scrutinio $scrutinio)
    {
        $this->alunni($request, $scrutinio);
        $this->modificabile($request, $scrutinio);
        $n = DB::transaction(fn () => $this->competenze->completa($scrutinio));

        return $this->fatto($n ? "Livelli proposti inseriti dove mancavano, per $n studenti. Il consiglio di classe li conferma o li cambia." : 'Nessun livello da proporre: mancano i voti di scrutinio o è già tutto compilato.');
    }

    public function edit(Request $request, Scrutinio $scrutinio, Alunno $alunno)
    {
        $alunni = $this->alunni($request, $scrutinio);
        $elenco = $alunni->pluck('id')->values();
        $pos = $elenco->search($alunno->id);
        abort_if($pos === false, 404);
        $uno = $alunni->where('id', $alunno->id);

        return view('competenze.alunno', ['s' => $scrutinio, 'alunno' => $alunno, 'c' => $this->competenze->elenco($scrutinio, $uno)[$alunno->id], 'modello' => config('competenze.modelli.'.Competenze::modello($scrutinio->classe)),
            'proposte' => $this->competenze->proposte($scrutinio, $uno)[$alunno->id], 'modifica' => $this->competenze->modifica($request->user(), $scrutinio),
            'precedente' => $elenco[$pos - 1] ?? null, 'successivo' => $elenco[$pos + 1] ?? null]);
    }

    public function update(Request $request, Scrutinio $scrutinio, Alunno $alunno)
    {
        abort_unless($this->alunni($request, $scrutinio)->contains('id', $alunno->id), 404);
        $this->modificabile($request, $scrutinio);
        $righe = Competenze::righe(Competenze::modello($scrutinio->classe));
        $dati = $request->validate([
            'livelli' => 'nullable|array:'.implode(',', array_keys($righe)), 'livelli.*' => ['nullable', Rule::in(array_keys(config('competenze.livelli')))],
            'lingue' => 'nullable|array:'.implode(',', array_keys(array_filter($righe, fn ($r) => isset($r['lingua'])))), 'lingue.*' => 'nullable|string|max:40',
            'altre_competenze' => 'nullable|string|max:1000', 'nota' => 'nullable|string|max:3000',
        ]);
        $c = CertificazioneCompetenze::firstOrNew(['scrutinio_id' => $scrutinio->id, 'alunno_id' => $alunno->id], $this->competenze->nuova($scrutinio, $alunno)->only(['modello', 'da_rilasciare']));
        $c->fill(['livelli' => array_filter($dati['livelli'] ?? []), 'lingue' => array_filter($dati['lingue'] ?? []), 'altre_competenze' => $dati['altre_competenze'] ?? null, 'nota' => $dati['nota'] ?? null])->save();
        $manca = $this->competenze->mancanti($c);

        return $this->fatto('Certificazione salvata.'.($manca ? ' Da completare: '.Str::lower(implode(', ', $manca)).'.' : ''));
    }

    private function rilascia(Request $request, Scrutinio $s): bool
    {
        return $s->chiuso() && $request->user()->gestisceScrutinio($s);
    }

    /** A chi si rilascia: dopo l'esame per il primo ciclo, a richiesta per il primo anno di superiori. */
    public function rilascio(Request $request, Scrutinio $scrutinio, Notifiche $notifiche)
    {
        $alunni = $this->alunni($request, $scrutinio);
        $this->consenti($this->rilascia($request, $scrutinio));
        $scelti = array_map('intval', $request->validate(['alunni' => 'nullable|array', 'alunni.*' => 'integer'])['alunni'] ?? []);
        $nuovi = collect();
        foreach ($this->competenze->elenco($scrutinio, $alunni) as $id => $c) {
            $si = in_array($id, $scelti, true);
            if ($c->da_rilasciare !== $si) {
                $c->fill(['da_rilasciare' => $si])->save();
                if ($si && $scrutinio->chiuso()) {
                    app(Protocollo::class)->evento('competenze', $c, '', inCoda: true);
                }
                if ($si && $this->competenze->visibileAllaFamiglia($c->setRelation('scrutinio', $scrutinio))) {
                    $nuovi->push($id);
                }
            }
        }
        if ($nuovi->isNotEmpty()) {
            $utenti = $alunni->whereIn('id', $nuovi)->load(['user', 'genitori.user'])->flatMap(fn ($a) => [$a->user, ...$a->genitori->pluck('user')])->filter()->unique('id');
            $notifiche->invia($utenti, 'documento', 'Certificazione delle competenze disponibile', '', route('home'));
        }

        return $this->fatto('Elenco dei rilasci aggiornato.');
    }

    /** I permessi li controlla chi lo chiede. */
    public function documento(Scrutinio $s, Collection $alunni)
    {
        $elenco = $this->competenze->elenco($s, $alunni);

        return Pdf::loadView('pdf.competenze', ['s' => $s, 'alunni' => $alunni, 'certificazioni' => $elenco, 'modello' => config('competenze.modelli.'.Competenze::modello($s->classe)), 'bozza' => $elenco->map(fn ($c) => ! $s->chiuso() || $this->competenze->mancanti($c) !== [])]);
    }

    public function stampa(Request $request, Scrutinio $scrutinio)
    {
        $alunni = $this->alunni($request, $scrutinio);
        abort_if($alunni->isEmpty(), 404);

        return $this->documento($scrutinio, $alunni)->download("competenze-{$scrutinio->classe->anno}{$scrutinio->classe->sezione}.pdf");
    }

    public function pdf(Request $request, Scrutinio $scrutinio, Alunno $alunno)
    {
        $u = $request->user();
        if ($u->famiglia()) {
            $c = CertificazioneCompetenze::with('scrutinio')->where(['scrutinio_id' => $scrutinio->id, 'alunno_id' => $alunno->id])->first();
            $this->consenti($u->vedeAlunno($alunno) && $c && $this->competenze->visibileAllaFamiglia($c));
            $scrutinio->loadMissing(['classe.annoScolastico', 'periodo']);
            $uno = collect([$alunno]);
        } else {
            $uno = $this->alunni($request, $scrutinio)->where('id', $alunno->id)->values();
        }
        abort_if($uno->isEmpty(), 404);

        $nome = 'competenze-'.Str::slug($alunno->nominativo).'.pdf';
        $bozza = fn () => $this->documento($scrutinio, $uno)->download($nome);
        $c = CertificazioneCompetenze::where(['scrutinio_id' => $scrutinio->id, 'alunno_id' => $alunno->id, 'da_rilasciare' => true])->first();

        return $c && $scrutinio->chiuso() ? app(CopieProtocollate::class)->scarica('competenze', $c, $nome, $bozza) : $bozza();
    }
}
