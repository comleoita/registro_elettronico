<?php

namespace App\Http\Controllers;

use App\Models\Delibera;
use App\Models\Riunione;
use App\Models\Votazione;
use App\Services\CopieProtocollate;
use App\Services\EsportaTabella;
use App\Services\Riunioni;
use App\Support\TestoFormattato;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Votazioni in tempo reale e delibere. */
class VotazioneController extends Controller
{
    private function conduce(Request $request, Riunione $r): void
    {
        $this->consenti($r->conduce($request->user()));
        abort_unless($r->stato === 'in_corso', 422, 'La riunione non è in corso.');
    }

    /** Riquadro aggiornato di continuo nella pagina della riunione. */
    public function stato(Request $request, Riunione $riunione)
    {
        $this->consenti($riunione->vede($request->user()));

        return view('riunioni.votazioni', ['r' => $riunione->load(['votazioni.opzioni', 'votazioni.punto', 'partecipanti', 'delibere']), 'io' => $riunione->partecipazione($request->user()), 'conduce' => $riunione->conduce($request->user())]);
    }

    public function store(Request $request, Riunione $riunione)
    {
        $this->conduce($request, $riunione);
        $dati = $request->validate(['domanda' => 'required|string|max:500', 'punto_id' => ['nullable', Rule::exists('riunione_punti', 'id')->where('riunione_id', $riunione->id)], 'minuti' => 'nullable|integer|between:1,120', 'modo' => ['nullable', Rule::in(array_keys(Votazione::MODI))], 'opzioni' => 'nullable|string|max:1000']);
        $opzioni = array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim($o), 0, 100), explode("\n", $dati['opzioni'] ?? '')))));
        if (count($opzioni) === 1 || count($opzioni) > 20) {
            return back()->withErrors('Scrivi da 2 a 20 risposte, una per riga.')->withInput();
        }
        $v = $riunione->votazioni()->create(['modo' => $dati['modo'] ?? 'online'] + array_diff_key($dati, ['opzioni' => 1]) + ['segreta' => $request->boolean('segreta')]);
        $v->opzioni()->createMany(array_map(fn ($o) => ['nome' => $o], $opzioni ?: ['Favorevole', 'Contrario', 'Astenuto']));

        return $this->fatto($v->dalPresidente() ? 'Votazione pronta: registra i voti espressi in aula.' : 'Votazione pronta: avviala quando tutti sono pronti.');
    }

    public function avvia(Request $request, Votazione $votazione)
    {
        $this->conduce($request, $votazione->riunione);
        abort_if($votazione->aperta_il, 422, 'Votazione già avviata.');
        abort_if($votazione->dalPresidente(), 422, 'I voti di questa votazione li registra il presidente.');
        $diritto = $this->aventi($votazione->riunione)->count();
        if (! $diritto) {
            return back()->withErrors('Prima registra le presenze: votano i presenti con diritto di voto.');
        }
        $votazione->update(['aperta_il' => now(), 'scade_il' => $votazione->minuti ? now()->addMinutes($votazione->minuti) : null, 'aventi_diritto' => $diritto]);

        return $this->fatto('Votazione avviata.');
    }

    /** Presenti con diritto di voto, anche senza accesso al registro. */
    private function aventi(Riunione $r): Collection
    {
        return $r->partecipanti->filter(fn ($p) => $p->vota && $p->presente())->keyBy('id');
    }

    /**
     * Il presidente registra i voti espressi in aula: i soli totali oppure, se il voto è palese, nome per nome.
     * In una votazione online palese già avviata può aggiungere il voto di chi non riesce a votare dal registro.
     */
    public function registra(Request $request, Votazione $votazione)
    {
        $r = $votazione->riunione;
        $this->conduce($request, $r);
        $opzioni = $votazione->opzioni->pluck('id');
        $dati = $request->validate(['totali' => 'nullable|array', 'totali.*' => 'nullable|integer|between:0,1000', 'nomi' => 'nullable|array', 'nomi.*' => ['nullable', Rule::in($opzioni)]]);
        $aventi = $this->aventi($r);
        if ($aventi->isEmpty()) {
            return back()->withErrors('Prima registra le presenze: votano i presenti con diritto di voto.');
        }
        $nomi = $votazione->segreta ? [] : array_map('intval', array_intersect_key(array_filter($dati['nomi'] ?? []), $aventi->all()));
        if ($votazione->aperta_il && ! $votazione->dalPresidente()) {
            abort_unless($votazione->inCorso() && ! $votazione->segreta, 422, 'La votazione online è già conclusa o segreta.');
            $n = 0;
            foreach ($nomi as $p => $o) {
                $n += (int) $votazione->vota($aventi[$p], $votazione->opzioni->firstWhere('id', $o));
            }

            return $this->fatto("Voti aggiunti: $n.");
        }
        $totali = array_intersect_key(array_map('intval', $dati['totali'] ?? []), $opzioni->flip()->all());
        if (! $nomi && ! array_sum($totali)) {
            return back()->withErrors('Inserisci i voti: i totali oppure la scelta di ciascuno.');
        }
        if (! $nomi && array_sum($totali) > $aventi->count()) {
            return back()->withErrors('I voti ('.array_sum($totali).') sono più dei presenti con diritto di voto ('.$aventi->count().').');
        }
        $votazione->registra($totali, $nomi, $aventi->count());

        return $this->fatto('Voti registrati.');
    }

    public function vota(Request $request, Votazione $votazione)
    {
        $r = $votazione->riunione;
        $io = $r->partecipazione($request->user());
        $this->consenti($io && $io->vota && $io->presente());
        $dati = $request->validate(['opzione' => ['required', Rule::exists('votazione_opzioni', 'id')->where('votazione_id', $votazione->id)]], ['opzione.required' => 'Scegli una risposta.']);
        if ($r->stato !== 'in_corso' || ! $votazione->inCorso()) {
            return back()->withErrors('La votazione non è aperta.');
        }

        return $votazione->vota($io, $votazione->opzioni->firstWhere('id', (int) $dati['opzione'])) ? $this->fatto('Voto registrato.') : back()->withErrors('Hai già votato: il voto non si può cambiare.');
    }

    public function chiudi(Request $request, Votazione $votazione)
    {
        $this->conduce($request, $votazione->riunione);
        abort_unless($votazione->inCorso(), 422);
        $votazione->update(['chiusa_il' => now()]);

        return $this->fatto('Votazione chiusa.');
    }

    public function destroy(Request $request, Votazione $votazione)
    {
        $this->conduce($request, $votazione->riunione);
        abort_if($votazione->aperta_il, 422, 'Una votazione avviata resta agli atti.');
        $votazione->delete();

        return $this->fatto('Votazione eliminata.');
    }

    // --- Delibere

    public function delibere(Request $request)
    {
        return view('riunioni.delibere', ['delibere' => $this->elenco($request)->with('protocolli')->paginate(30)->withQueryString()]);
    }

    private function elenco(Request $request)
    {
        $u = $request->user();

        return Delibera::with('riunione.classe')->whereHas('riunione', fn ($q) => $q->where('stato', 'terminata')->where('anno_scolastico_id', anno_corrente()?->id)->visibiliA($u))
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('oggetto', 'like', "%$t%")->orWhere('testo', 'like', "%$t%")->orWhere('numero', $t)))->orderByDesc('id');
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Elenco delle delibere', ['N.', 'Data', 'Riunione', 'Oggetto', 'Favorevoli', 'Contrari', 'Astenuti', 'Esito'],
            $this->elenco($request)->get()->map(fn ($d) => [$d->numero, $d->riunione->data->format('d/m/Y'), $d->riunione->titolo, $d->oggetto, $d->favorevoli, $d->contrari, $d->astenuti, $d->approvata ? 'Approvata' : 'Respinta']));
    }

    private function valida(Request $request, Riunione $r): array
    {
        return $request->validate([
            'oggetto' => 'required|string|max:300', 'testo' => ['required', 'string', 'max:100000', fn ($a, $v, $no) => TestoFormattato::vuoto($v) ? $no('Scrivi il testo della delibera.') : null],
            'punto_id' => ['nullable', Rule::exists('riunione_punti', 'id')->where('riunione_id', $r->id)], 'favorevoli' => 'required|integer|between:0,1000', 'contrari' => 'required|integer|between:0,1000', 'astenuti' => 'required|integer|between:0,1000',
        ]) + ['approvata' => (int) $request->input('favorevoli') > (int) $request->input('contrari')];
    }

    public function creaDelibera(Request $request, Riunione $riunione)
    {
        $this->conduce($request, $riunione);
        $dati = $this->valida($request, $riunione);
        $v = $request->input('votazione_id') ? $riunione->votazioni->firstWhere('id', (int) $request->input('votazione_id')) : null;
        abort_if($v && ! $v->conclusa(), 422, 'La votazione è ancora aperta.');
        DB::transaction(function () use ($riunione, $dati, $v) {
            // Numerazione per anno e organo: ogni classe ha la propria.
            $numero = 1 + (int) Delibera::whereHas('riunione', fn ($q) => $q->where(['anno_scolastico_id' => $riunione->anno_scolastico_id, 'tipo_id' => $riunione->tipo_id, 'classe_id' => $riunione->classe_id, 'materia_id' => $riunione->materia_id]))->lockForUpdate()->max('numero');
            $riunione->delibere()->create($dati + ['numero' => $numero, 'votazione_id' => $v?->id]);
        });

        return $this->fatto('Delibera registrata.');
    }

    public function aggiornaDelibera(Request $request, Delibera $delibera)
    {
        $this->conduce($request, $delibera->riunione);
        $delibera->update($this->valida($request, $delibera->riunione));

        return $this->fatto('Delibera aggiornata.');
    }

    public function eliminaDelibera(Request $request, Delibera $delibera)
    {
        $this->conduce($request, $delibera->riunione);
        if (Delibera::where('id', '>', $delibera->id)->where('numero', '>', $delibera->numero)->whereHas('riunione', fn ($q) => $q->where(['tipo_id' => $delibera->riunione->tipo_id, 'classe_id' => $delibera->riunione->classe_id, 'materia_id' => $delibera->riunione->materia_id, 'anno_scolastico_id' => $delibera->riunione->anno_scolastico_id]))->exists()) {
            return back()->withErrors('Si può eliminare solo l\'ultima delibera, per non lasciare buchi nella numerazione.');
        }
        $delibera->delete();

        return $this->fatto('Delibera eliminata.');
    }

    public function pdfDelibera(Request $request, Delibera $delibera, Riunioni $riunioni)
    {
        $r = $delibera->riunione;
        $this->consenti($r->conduce($request->user()) || ($r->stato === 'terminata' && $r->vede($request->user())) || ($r->stato === 'in_firma' && $r->partecipazione($request->user())?->deve_firmare));

        $nome = "delibera-{$delibera->numero}.pdf";
        $bozza = fn () => Pdf::loadView('pdf.delibera', ['d' => $delibera, 'r' => $r, 'testo' => $riunioni->delibera($delibera)])->download($nome);

        return $r->stato === 'terminata' ? app(CopieProtocollate::class)->scarica('delibera', $delibera, $nome, $bozza) : $bozza();
    }
}
