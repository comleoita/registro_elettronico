<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Protocollo\Registrazione;
use App\Services\Pubblicazioni;
use App\Services\Segnatura;
use App\Services\Sito;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Albo online e Amministrazione trasparente, a partire dagli atti protocollati. */
class PubblicazioneController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $dove = $request->query('dove');

        return view('protocollo.pubblicazioni', ['q' => $q, 'dove' => $dove, 'attivo' => app(Sito::class)->attivo(), 'pubblicazioni' => Pubblicazione::with('registrazione')
            ->when(isset(Pubblicazione::DOVE[$dove]), fn ($x) => $x->where('dove', $dove))->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('titolo', 'like', "%$q%")->orWhere('voce', 'like', "%$q%")->orWhere('numero', (int) $q)))
            ->latest('id')->paginate(25)->withQueryString()]);
    }

    public function store(Request $request, Registrazione $registrazione, Pubblicazioni $servizio)
    {
        $r = $registrazione->load('documenti');
        $this->consenti($r->apre($request->user()));
        abort_if($r->annullata_il || $r->eRiservata(), 422, 'Un atto annullato o riservato non si può pubblicare.');
        $d = $request->validate(['posto' => 'required|string|max:200', 'titolo' => 'required|string|max:300', 'dal' => 'required|date|after_or_equal:today', 'al' => 'nullable|date|after_or_equal:dal', 'documenti' => 'required|array', 'documenti.*' => [Rule::in($r->documenti->modelKeys())]], ['documenti.required' => 'Scegli almeno un file da pubblicare.', 'posto.required' => 'Scegli dove pubblicarlo.']);
        [$dove, $voce] = [...explode(':', $d['posto'], 2), ''];
        if (! isset(Pubblicazione::DOVE[$dove]) || ! in_array($voce, Pubblicazioni::voci($dove), true)) {
            throw ValidationException::withMessages(['posto' => 'Scegli dove pubblicarlo.']);
        }
        $p = $servizio->pubblica($r, $dove, $voce, $d['titolo'], array_map('intval', $d['documenti']), Carbon::parse($d['dal']), empty($d['al']) ? null : Carbon::parse($d['al']), $request->user());

        return $this->fatto(($p->numero ? "Pubblicato all'albo con il numero {$p->numero_albo}" : 'Pubblicato in Amministrazione trasparente').", fino al {$p->al->format('d/m/Y')}.");
    }

    public function annulla(Request $request, Pubblicazione $pubblicazione)
    {
        abort_if($pubblicazione->annullata_il, 422);
        $pubblicazione->update(['annullata_il' => now(), 'motivo' => $request->validate(['motivo' => 'required|string|max:300'])['motivo']]);

        return $this->fatto($pubblicazione->numero ? "Atto {$pubblicazione->numero_albo} annullato: resta all'albo con il motivo, fino alla scadenza." : 'Atto tolto da Amministrazione trasparente.');
    }

    /** File pubblico: la copia con il timbro, da leggere nel browser o da scaricare. Nei motori di ricerca vanno solo gli atti di trasparenza in corso. */
    public function file(Request $request, Pubblicazione $pubblicazione, Documento $documento, Segnatura $segnatura)
    {
        abort_unless($pubblicazione->vede($request->user()) && $documento->registrazione_id === $pubblicazione->registrazione_id && in_array($documento->id, $pubblicazione->documenti, true), 404);
        $contenuto = $segnatura->timbra($documento) ?? $documento->contenuto();
        $apri = $documento->pdf() && ! $request->boolean('scarica');
        $nome = str_replace(['"', '/', '\\', '%'], '', Str::ascii($documento->nome));

        return response($contenuto, 200, ['Content-Type' => $documento->pdf() ? 'application/pdf' : 'application/octet-stream', 'Content-Disposition' => ($apri ? 'inline' : 'attachment')."; filename=\"$nome\""] + ($pubblicazione->dove === 'trasparenza' && $pubblicazione->al >= today() ? [] : ['X-Robots-Tag' => 'noindex']));
    }
}
