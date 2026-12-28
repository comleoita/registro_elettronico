<?php

namespace App\Http\Controllers;

use App\Models\AppuntoPersonale;
use App\Models\Classe;
use App\Models\Iscrizione;
use App\Models\LogAttivita;
use App\Models\Nota;
use App\Models\Osservazione;
use App\Models\Periodo;
use App\Models\User;
use App\Services\Notifiche;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Osservazioni condivise con la classe e appunti personali del docente. */
class OsservazioneController extends Controller
{
    private function classi(User $u): Collection
    {
        $this->consenti($u->dirigenza() || $u->insegnante());
        $classi = Classe::correnti()->get();

        return $u->dirigenza() ? $classi : $classi->filter(fn ($c) => Osservazione::accede($u, $c))->values();
    }

    private function filtri(Request $request): array
    {
        return $request->validate(['classe' => 'nullable|integer', 'alunno' => 'nullable|integer', 'dal' => 'nullable|date', 'al' => 'nullable|date']) + ['classe' => null, 'alunno' => null, 'dal' => null, 'al' => null];
    }

    private function filtra($query, array $f)
    {
        return $query->when($f['alunno'], fn ($q, $id) => $q->where('alunno_id', $id))
            ->when($f['dal'], fn ($q, $g) => $q->where('data', '>=', date('Y-m-d', strtotime($g))))
            ->when($f['al'], fn ($q, $g) => $q->where('data', '<=', date('Y-m-d', strtotime($g))))
            ->with(['classe', 'alunno'])->orderByDesc('data')->orderByDesc('id')->paginate(25)->withQueryString();
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $classi = $this->classi($u);
        $f = $this->filtri($request);
        $classe = $classi->firstWhere('id', $f['classe']);
        $ids = $classi->pluck('id');
        $query = Osservazione::with('autore')->when($classe, fn ($q) => $q->dellaClasse($classe), fn ($q) => $q->where(fn ($w) => $w->whereIn('classe_id', $ids)
            ->orWhere(fn ($x) => $x->whereIn('alunno_id', Iscrizione::whereIn('classe_id', $ids)->whereNull('al')->select('alunno_id'))->whereHas('classe', fn ($c) => $c->where('anno_scolastico_id', anno_corrente()?->id)))));

        return view('osservazioni.index', ['classi' => $classi, 'classe' => $classe, 'alunni' => $classe?->alunniIl() ?? collect(), 'osservazioni' => $this->filtra($query, $f), 'filtri' => $f]);
    }

    /** Un solo modulo per i due casi: "voce" decide se la nota è condivisa o personale. */
    public function store(Request $request, Notifiche $notifiche)
    {
        $u = $request->user();
        $appunto = $request->input('voce') === 'appunto';
        $this->classi($u);
        $dati = $request->validate([
            'voce' => 'required|in:osservazione,appunto', 'classe_id' => [$appunto ? 'nullable' : 'required', Rule::exists('classi', 'id')->where('anno_scolastico_id', anno_corrente()?->id)],
            'alunno_id' => 'nullable|exists:alunni,id', 'data' => 'required|date|before_or_equal:today', 'testo' => 'required|string|max:3000',
        ]);
        unset($dati['voce']);
        $classe = isset($dati['classe_id']) ? Classe::find($dati['classe_id']) : null;
        if ($classe) {
            $this->consenti(Osservazione::accede($u, $classe));
        }
        if (isset($dati['alunno_id']) && (! $classe || ! $classe->iscrizioni()->where('alunno_id', $dati['alunno_id'])->exists())) {
            throw ValidationException::withMessages(['alunno_id' => 'Lo studente non è in questa classe.']);
        }
        if ($appunto) {
            AppuntoPersonale::create($dati + ['user_id' => $u->id]);

            return $this->fatto('Appunto salvato: lo vedi solo tu.');
        }
        $famiglia = isset($dati['alunno_id']) && $request->boolean('visibile_famiglia');
        $o = Osservazione::create($dati + ['autore_id' => $u->id, 'visibile_famiglia' => $famiglia]);
        if ($famiglia) {
            $this->avvisa($o, $notifiche);
        }

        return $this->fatto($famiglia ? 'Osservazione salvata e visibile alla famiglia.' : 'Osservazione salvata.');
    }

    private function avvisa(Osservazione $o, Notifiche $notifiche): void
    {
        $notifiche->invia($o->alunno->genitori()->with('user')->get()->pluck('user')->filter(), 'osservazione', 'Nuova osservazione di un docente', '', route('famiglia.show', [$o->alunno_id, 'note']));
    }

    public function update(Request $request, Osservazione $osservazione, Notifiche $notifiche)
    {
        $this->consenti($osservazione->autore_id === $request->user()->id && $request->user()->personale());
        $dati = $request->validate(['data' => 'required|date|before_or_equal:today', 'testo' => 'required|string|max:3000']);
        $prima = $osservazione->visibile_famiglia;
        $osservazione->update($dati + ['visibile_famiglia' => $osservazione->alunno_id && $request->boolean('visibile_famiglia')]);
        if (! $prima && $osservazione->visibile_famiglia) {
            $this->avvisa($osservazione, $notifiche);
        }

        return $this->fatto('Osservazione aggiornata.');
    }

    public function destroy(Request $request, Osservazione $osservazione)
    {
        $this->consenti($osservazione->autore_id === $request->user()->id || $request->user()->dirigente());
        $osservazione->delete();

        return $this->fatto('Osservazione eliminata.');
    }

    /* ---------- Appunti personali: ogni interrogazione è limitata a chi li ha scritti ---------- */

    public function appunti(Request $request)
    {
        $u = $request->user();
        $classi = $this->classi($u);
        $f = $this->filtri($request);
        $classe = $classi->firstWhere('id', $f['classe']);

        return view('osservazioni.appunti', ['classi' => $classi, 'classe' => $classe, 'alunni' => $classe?->alunniIl() ?? collect(), 'filtri' => $f,
            'appunti' => $this->filtra(AppuntoPersonale::di($u)->when($classe, fn ($q) => $q->where('classe_id', $classe->id)), $f)]);
    }

    public function aggiornaAppunto(Request $request, int $appunto)
    {
        AppuntoPersonale::di($request->user())->findOrFail($appunto)->update($request->validate(['data' => 'required|date|before_or_equal:today', 'testo' => 'required|string|max:3000']));

        return $this->fatto('Appunto aggiornato.');
    }

    public function eliminaAppunto(Request $request, int $appunto)
    {
        AppuntoPersonale::di($request->user())->findOrFail($appunto)->delete();

        return $this->fatto('Appunto eliminato.');
    }

    /* ---------- Riepilogo per lo scrutinio ---------- */

    private function dati(Request $request, Classe $classe): array
    {
        $this->consenti(Osservazione::accede($request->user(), $classe));
        $periodi = $classe->annoScolastico->periodi->sortBy('inizio')->values();
        $periodo = $periodi->firstWhere('id', $request->integer('periodo')) ?? ($request->has('periodo') ? null : Periodo::per(today()));
        $fra = fn ($q) => $q->when($periodo, fn ($w) => $w->whereBetween('data', [$periodo->inizio->format('Y-m-d'), $periodo->fine->format('Y-m-d')]));

        return [
            'classe' => $classe, 'periodi' => $periodi, 'periodo' => $periodo, 'alunni' => $classe->alunniIl(),
            'osservazioni' => $fra(Osservazione::with('autore')->dellaClasse($classe))->orderBy('data')->get()->groupBy(fn ($o) => $o->alunno_id ?? 0),
            'note' => $fra(Nota::whereIn('classe_id', $classe->dellAnno())->whereIn('alunno_id', $classe->alunniIl()->modelKeys())->whereNull('annullata_il'))->get()->groupBy('alunno_id'),
        ];
    }

    public function riepilogo(Request $request, Classe $classe)
    {
        return view('osservazioni.riepilogo', $this->dati($request, $classe));
    }

    public function stampa(Request $request, Classe $classe)
    {
        $dati = $this->dati($request, $classe);
        LogAttivita::scrivi('esportazione', null, ['elenco' => 'osservazioni', 'classe' => $classe->nome]);

        return Pdf::loadView('pdf.osservazioni', $dati)->download("osservazioni-{$classe->anno}{$classe->sezione}.pdf");
    }
}
