<?php

namespace App\Http\Controllers\Magazzino;

use App\Enums\Ruolo;
use App\Http\Controllers\Controller;
use App\Models\Avviso;
use App\Models\Incarico;
use App\Models\Inventario\Segnalazione;
use App\Models\Magazzino\Bene;
use App\Models\Plesso;
use App\Models\User;
use App\Services\Notifiche;
use App\Support\Collegamento;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sub-consegnatari: vedono i beni del proprio plesso e segnalano le variazioni al DSGA (art. 30, c. 3). */
class SegnalazioniController extends Controller
{
    /** @return list<string> */
    private function plessi(Request $request): array
    {
        $plessi = $request->user()->plessiConsegnati();
        $this->consenti((bool) $plessi);

        return $plessi;
    }

    private static function beniDi(array $plessi)
    {
        return Bene::with(['aula', 'registro'])->whereNotNull('registro_id')->whereNull('dismesso_il')->whereHas('aula', fn ($a) => $a->whereIn('sede', $plessi));
    }

    public function plesso(Request $request)
    {
        $plessi = $this->plessi($request);
        $q = trim((string) $request->query('q'));

        return view('magazzino.inventario.plesso', [
            'plessi' => $plessi,
            'beni' => self::beniDi($plessi)->when(ctype_digit($q), fn ($w) => $w->where('numero_inventario', (int) $q), fn ($w) => $w->cerca($q))->orderBy('aula_id')->orderBy('numero_inventario')->paginate(50)->withQueryString(),
            'mie' => Segnalazione::with('bene')->where('autore_id', $request->user()->id)->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $plessi = $this->plessi($request);
        $d = $request->validate(['bene_id' => 'nullable|integer', 'sede' => ['required_without:bene_id', 'nullable', Rule::in($plessi)], 'testo' => 'required|string|max:500'], ['testo.required' => 'Scrivi che cosa è successo.', 'sede.required_without' => 'Scegli il plesso.']);
        $bene = null;
        if (! empty($d['bene_id'])) {
            $bene = self::beniDi($plessi)->find($d['bene_id']);
            $this->consenti((bool) $bene);
        }
        $s = Segnalazione::create(['bene_id' => $bene?->id, 'sede' => $bene ? $bene->aula->sede : $d['sede'], 'testo' => $d['testo'], 'autore_id' => $request->user()->id, 'autore' => $request->user()->nominativo]);

        $dsga = User::where('attivo', true)->where(fn ($q) => $q->where('ruolo', Ruolo::Dsga)->orWhereIn('id', Incarico::attivi()->where('tipo', 'sostituto_consegnatario')->select('user_id')))->get();
        app(Notifiche::class)->invia($dsga->isNotEmpty() ? $dsga : User::where('ruolo', 'dirigente')->where('attivo', true)->get(), 'magazzino', "Inventario: segnalazione dal plesso {$s->sede}", ($bene ? "{$bene->nome}: " : '').$s->testo, route('magazzino.inventario.segnalazioni.index'));

        return $this->fatto('Segnalazione inviata al DSGA.');
    }

    public function index(Request $request)
    {
        $mostra = $request->query('mostra', 'da');

        return view('magazzino.inventario.segnalazioni', [
            'segnalazioni' => Segnalazione::with('bene')->when($mostra === 'da', fn ($q) => $q->whereNull('vista_il'))->when($request->query('sede'), fn ($q, $s) => $q->where('sede', $s))->orderByDesc('id')->paginate(30)->withQueryString(),
            'mostra' => $mostra, 'plessi' => Plesso::scelte(),
        ]);
    }

    public function esito(Request $request, Segnalazione $segnalazione)
    {
        $d = $request->validate(['esito' => 'required|string|max:300'], ['esito.required' => 'Scrivi che cosa hai fatto.']);
        $segnalazione->update($d + ['vista_il' => now()]);

        if (Segnalazione::whereNull('vista_il')->doesntExist()) {
            Avviso::where('evento', 'magazzino')->whereNull('letto_il')->where('url', Collegamento::relativo(route('magazzino.inventario.segnalazioni.index')))->update(['letto_il' => now()]);
        }

        return $this->fatto('Risposta registrata.');
    }

    public function prospetto(Request $request)
    {
        $d = $request->validate(['sede' => 'nullable|string|max:80', 'dal' => 'required|date', 'al' => 'required|date|after_or_equal:dal']);
        $elenco = Segnalazione::with('bene')->when($d['sede'] ?? null, fn ($q, $s) => $q->where('sede', $s))->whereDate('created_at', '>=', $d['dal'])->whereDate('created_at', '<=', $d['al'])->orderBy('sede')->orderBy('id')->get();

        return Pdf::loadView('pdf.inventario.segnalazioni', ['elenco' => $elenco, 'sede' => $d['sede'] ?? null, 'dal' => $d['dal'], 'al' => $d['al']])->setPaper('a4', 'landscape')->download('segnalazioni-per-plesso.pdf');
    }
}
