<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\Protocollo\RigaScarto;
use App\Models\Protocollo\Scarto;
use App\Services\Scarti;
use Illuminate\Http\Request;
use RuntimeException;

/** Scarto dei documenti scaduti: la segreteria prepara, la dirigenza decide. */
class ScartoController extends Controller
{
    public function __construct(private Scarti $scarti) {}

    public function index()
    {
        return view('protocollo.impostazioni.scarti', ['scarti' => Scarto::withCount(['righe', 'righe as incluse_count' => fn ($q) => $q->incluse()])->with('verbale')->latest('id')->get()]);
    }

    public function store(Request $request)
    {
        abort_if(Scarto::aperti()->exists(), 422, 'C\'è già una proposta di scarto aperta: prima va conclusa o annullata.');
        $d = $request->validate(['fino_a' => 'required|integer|between:1950,'.(now()->year - 1)], [], ['fino_a' => 'anno']);
        try {
            $s = $this->scarti->proponi((int) $d['fino_a'], $request->user());
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['fino_a' => $e->getMessage()]);
        }

        return $this->fatto('Proposta preparata: controlla l\'elenco e togli ciò che va ancora conservato.', 'protocollo.impostazioni.scarti.show', $s);
    }

    public function show(Scarto $scarto)
    {
        return view('protocollo.impostazioni.scarto', ['s' => $scarto->load('verbale'), 'incluse' => $scarto->righe()->incluse()->count(), 'righe' => $scarto->righe()->with(['registrazione.voce', 'registrazione.assegnazioni', 'registrazione.soggetti', 'registrazione.origine'])->orderByRaw('esclusa is null')->orderBy('registrazione_id')->paginate(50)]);
    }

    public function riga(Request $request, RigaScarto $riga)
    {
        abort_unless($riga->scarto->stato === 'proposta', 422, 'L\'elenco è già stato inviato e non si cambia.');
        $riga->update(['esclusa' => $request->boolean('rimetti') ? null : $request->validate(['motivo' => 'required|string|max:300'])['motivo']]);

        return $this->fatto($riga->esclusa ? 'Documento tolto dall\'elenco: si conserva ancora.' : 'Documento rimesso nell\'elenco.');
    }

    public function elenco(Scarto $scarto)
    {
        $pdf = $this->scarti->elenco($scarto);

        return response()->streamDownload(fn () => print ($pdf), "elenco-scarto-{$scarto->id}.pdf", ['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private']);
    }

    public function avanza(Request $request, Scarto $scarto, string $azione)
    {
        $this->consenti($request->user()->dirigenza());
        $da = ['invia' => ['proposta'], 'autorizza' => ['inviata'], 'annulla' => ['proposta', 'inviata', 'autorizzata'], 'esegui' => ['autorizzata']][$azione];
        abort_unless(in_array($scarto->stato, $da, true), 422, 'Questo passaggio non è possibile ora.');
        switch ($azione) {
            case 'invia':
                abort_unless($scarto->righe()->incluse()->exists(), 422, 'L\'elenco è vuoto.');
                $scarto->update(['stato' => 'inviata'] + $request->validate(['inviata_il' => 'required|date|before_or_equal:today'], [], ['inviata_il' => 'data']));

                return $this->fatto('Richiesta annotata. Ora si aspetta l\'autorizzazione della Soprintendenza.');
            case 'autorizza':
                $scarto->update(['stato' => 'autorizzata'] + $request->validate(['autorizzazione' => 'required|string|min:3|max:300', 'autorizzata_il' => 'required|date|before_or_equal:today|after_or_equal:'.$scarto->inviata_il->format('Y-m-d')], ['autorizzata_il.after_or_equal' => 'La data non può essere prima della richiesta.'], ['autorizzata_il' => 'data']));

                return $this->fatto('Autorizzazione annotata: ora i file si possono eliminare.');
            case 'annulla':
                $scarto->update(['stato' => 'annullata']);

                return $this->fatto('Proposta annullata: nessun documento è stato toccato.');
        }
        $d = $request->validate(['modalita' => 'required|string|min:3|max:500', 'conferma' => 'accepted'], ['conferma.accepted' => 'Conferma che i file vanno eliminati per sempre.']);
        set_time_limit(600);
        try {
            $verbale = $this->scarti->esegui($scarto, $d['modalita'], $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['modalita' => $e->getMessage()]);
        }

        return $this->fatto("Scarto eseguito. Il verbale ha il protocollo n. {$verbale->numero_completo}: va firmato dal dirigente.", 'protocollo.show', $verbale);
    }
}
