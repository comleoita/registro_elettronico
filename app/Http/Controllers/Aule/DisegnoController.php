<?php

namespace App\Http\Controllers\Aule;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Aule\Piano;
use App\Models\Aule\Spazio;
use App\Models\Plesso;
use App\Services\Aule\Catasto;
use App\Services\Aule\Disegno;
use App\Services\Aule\Pianta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Disegno della scuola: edifici, piani, spazi e sfondo catastale. */
class DisegnoController extends Controller
{
    public function index()
    {
        return view('aule.disegno', ['edifici' => Edificio::with('piani.spazi.aula')->orderBy('nome')->get(), 'plessi' => Plesso::scelte()]);
    }

    private function validaEdificio(Request $request, ?Edificio $e = null): array
    {
        return $request->validate(['nome' => ['required', 'string', 'max:80', Rule::unique('edifici')->ignore($e?->id)], 'sede' => ['nullable', Rule::in(array_keys(Plesso::scelte($e?->sede)))]]);
    }

    public function creaEdificio(Request $request)
    {
        $dati = $this->validaEdificio($request);
        $dati += $request->validate(['piani' => 'required|integer|between:1,12']);
        $e = DB::transaction(function () use ($dati) {
            $e = Edificio::create(array_diff_key($dati, ['piani' => 1]));
            foreach (range(0, $dati['piani'] - 1) as $l) {
                $e->piani()->create(['livello' => $l, 'nome' => Piano::nomeDi($l)]);
            }

            return $e;
        });

        return $this->fatto('Edificio aggiunto. Ora puoi scegliere lo sfondo o cominciare subito a disegnare.', 'aule.disegno.piano', $e->piani()->first());
    }

    public function aggiornaEdificio(Request $request, Edificio $edificio)
    {
        $edificio->update($this->validaEdificio($request, $edificio));

        return $this->fatto('Edificio salvato.');
    }

    public function eliminaEdificio(Edificio $edificio)
    {
        $edificio->delete();

        return $this->fatto('Edificio eliminato. Le aule restano in elenco.');
    }

    public function creaPiano(Request $request, Edificio $edificio)
    {
        $dati = $request->validate(['livello' => ['required', 'integer', 'between:-5,20', Rule::unique('edifici_piani')->where('edificio_id', $edificio->id)], 'nome' => 'nullable|string|max:60'], ['livello.unique' => 'Questo piano c\'è già.']);

        return $this->fatto('Piano aggiunto.', 'aule.disegno.piano', $edificio->piani()->create(['livello' => $dati['livello'], 'nome' => $dati['nome'] ?? Piano::nomeDi((int) $dati['livello'])]));
    }

    public function aggiornaPiano(Request $request, Piano $piano)
    {
        $piano->update($request->validate(['nome' => 'required|string|max:60']));

        return $this->fatto('Piano salvato.');
    }

    public function eliminaPiano(Piano $piano)
    {
        $piano->delete();

        return $this->fatto('Piano eliminato. Le aule restano in elenco.', 'aule.disegno');
    }

    public function piano(Piano $piano, Disegno $disegno)
    {
        $piano->load(['edificio.piani.edificio', 'spazi']);
        $e = $piano->edificio;
        $altrove = Spazio::whereNotNull('aula_id')->where('piano_id', '!=', $piano->id)->select('aula_id');

        return view('aule.piano', ['piano' => $piano, 'edificio' => $e, 'altri' => Piano::with('edificio')->has('spazi')->whereKeyNot($piano->id)->get(), 'dati' => [
            'versione' => $piano->versione, 'spazi' => $disegno->spazi($piano), 'mappa' => $e->mappa ? ['url' => route('aule.disegno.sfondo', [$e, 'v' => substr(md5($e->mappa['file']), 0, 8)])] + array_intersect_key($e->mappa, array_flip(['lato', 'x', 'y', 'gradi'])) : null,
            'tipi' => collect(Spazio::TIPI)->map(fn ($t, $k) => ['nome' => $t[0], 'aula' => $t[1], 'colore' => Pianta::COLORI[$k]]),
            'aule' => Aula::where('attiva', true)->whereNotIn('id', $altrove)->when($e->sede, fn ($q) => $q->where(fn ($w) => $w->whereNull('sede')->orWhere('sede', $e->sede)))->orderBy('nome')->get(['id', 'nome', 'tipo']),
        ]]);
    }

    public function salva(Request $request, Piano $piano, Disegno $disegno)
    {
        $p = $disegno->salva($piano, $request->only(['versione', 'spazi']));
        if (($e = $p->edificio)->mappa && $request->has('mappa')) {
            $m = $request->validate(['mappa.x' => 'required|numeric|between:-2000,2000', 'mappa.y' => 'required|numeric|between:-2000,2000', 'mappa.gradi' => 'required|numeric|between:-360,360'])['mappa'];
            $e->update(['mappa' => array_merge($e->mappa, array_map(floatval(...), $m))]);
        }

        return response()->json(['versione' => $p->versione, 'spazi' => $disegno->spazi($p), 'aule' => $p->spazi->pluck('aula')->filter()->map->only(['id', 'nome', 'tipo'])->values()]);
    }

    /** Spazi da copiare in un altro piano: senza id e senza aula. */
    public function copia(Piano $piano, Disegno $disegno)
    {
        return response()->json(array_map(fn ($s) => ['id' => null, 'aula' => null] + $s, $disegno->spazi($piano)));
    }

    // --- Sfondo catastale

    public function mappa(Request $request, Edificio $edificio)
    {
        $m = $edificio->mappa;
        $zona = $m ? ['fuso' => $m['fuso'], 'est' => $m['est'], 'nord' => $m['nord'], 'lato' => $m['lato']] : null;
        $errore = null;
        if ($request->filled('dove')) {
            $c = Catasto::coordinate((string) $request->query('dove'));
            $errore = $c ? null : 'Non riconosco queste coordinate. Scrivi latitudine e longitudine di un punto in Italia, per esempio 41,9028 12,4964.';
            $zona = $c ? array_combine(['fuso', 'est', 'nord'], Catasto::metri(...$c)) + ['lato' => 400] : $zona;
        }

        return view('aule.mappa', ['edificio' => $edificio->load('piani'), 'zona' => $zona, 'errore' => $errore, 'dove' => $request->query('dove')]);
    }

    private function zona(Request $request): array
    {
        $z = $request->validate(['fuso' => 'required|integer', 'est' => 'required|numeric', 'nord' => 'required|numeric', 'lato' => 'required|integer']);
        abort_unless(Catasto::valida((int) $z['fuso'], (float) $z['est'], (float) $z['nord'], (int) $z['lato']), 422, 'Zona non valida.');

        return [(int) $z['fuso'], round((float) $z['est'], 1), round((float) $z['nord'], 1), (int) $z['lato']];
    }

    public function vista(Request $request, Catasto $catasto)
    {
        $zona = $this->zona($request);
        try {
            return response($catasto->anteprima(...$zona), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
        } catch (RuntimeException $e) {
            return response($e->getMessage(), 503, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
    }

    public function salvaMappa(Request $request, Edificio $edificio, Catasto $catasto)
    {
        $zona = $this->zona($request);
        abort_if($zona[3] > 800, 422, 'Avvicinati di più: a questa distanza gli edifici non si vedono.');
        try {
            $catasto->conserva($edificio, ...$zona);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $edificio->piani()->exists() ? $this->fatto('Sfondo salvato. Con "Raddrizza" lo allinei ai muri.', 'aule.disegno.piano', $edificio->piani()->first()) : $this->fatto('Sfondo salvato.', 'aule.disegno');
    }

    public function togliMappa(Edificio $edificio)
    {
        $file = $edificio->mappa['file'] ?? null;
        $edificio->update(['mappa' => null]);
        if ($file) {
            Storage::delete($file);
        }

        return $this->fatto('Sfondo tolto. Il disegno non cambia.', 'aule.disegno');
    }

    public function sfondo(Edificio $edificio)
    {
        abort_unless(isset($edificio->mappa['file']) && Storage::exists($edificio->mappa['file']), 404);

        return Storage::response($edificio->mappa['file'], 'mappa.png', ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }
}
