<?php

namespace App\Http\Controllers;

use App\Models\ImportazioneLamp;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Services\Lamp\Analisi;
use App\Services\Lamp\Archivio;
use App\Services\Lamp\Copia;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Trasferimento dei dati da LAMPSchool: si legge, si controlla, si conferma due volte, si copia. */
class LampSchoolController extends Controller
{
    public function index()
    {
        return view('lampschool.index', ['importazioni' => ImportazioneLamp::with('autore')->latest('id')->get(), 'massimo' => ini_get('upload_max_filesize')]);
    }

    public function file(Request $request, Analisi $analisi)
    {
        $d = $request->validate(['file' => 'required|file|extensions:sql,gz,txt', 'prefisso' => ['nullable', 'regex:/^[\w-]{1,30}$/']], ['file.uploaded' => 'Il file supera il limite del server ('.ini_get('upload_max_filesize').'): comprimilo in .gz oppure usa il collegamento al database.']);
        $file = $request->file('file');

        return $this->apri($request, $file->getClientOriginalName(), fn (Archivio $a) => $a->daFile($file->getRealPath(), $d['prefisso'] ?? null), $analisi);
    }

    public function database(Request $request, Analisi $analisi)
    {
        $d = $request->validate([
            'host' => ['required', 'regex:/^[\w.:-]{1,200}$/'], 'porta' => 'required|integer|between:1,65535', 'database' => ['required', 'regex:/^[\w$-]{1,64}$/'],
            'utente' => 'required|string|max:80', 'password' => 'nullable|string|max:200', 'prefisso' => ['nullable', 'regex:/^[\w-]{1,30}$/'],
        ]);

        return $this->apri($request, "{$d['database']} su {$d['host']}", fn (Archivio $a) => $a->daDatabase($d, $d['prefisso'] ?? null), $analisi);
    }

    private function apri(Request $request, string $origine, Closure $leggi, Analisi $analisi)
    {
        set_time_limit(1800);
        $i = ImportazioneLamp::create(['origine' => mb_substr($origine, 0, 150), 'nome_anno' => '-', 'analisi' => [], 'autore_id' => $request->user()->id]);
        try {
            $i->pulisci();
            $archivio = new Archivio($i->percorso());
            $leggi($archivio);
            $dati = $analisi->esegui($archivio);
            $i->update(['analisi' => $dati, 'nome_anno' => $dati['anno'].'/'.($dati['anno'] + 1), 'fino' => $dati['ultima']]);
        } catch (Throwable $e) {
            unset($archivio, $leggi);
            gc_collect_cycles();
            $i->delete();
            throw $e;
        }

        return redirect()->route('lampschool.mostra', $i);
    }

    public function mostra(ImportazioneLamp $importazione)
    {
        $a = $importazione->analisi;

        return view('lampschool.mostra', [
            'i' => $importazione, 'a' => $a, 'materie' => Materia::orderBy('nome')->pluck('nome', 'id'),
            'indirizzi' => Indirizzo::orderBy('id')->get()->groupBy('ordine'), 'nuove' => array_filter($a['materie'] ?? [], fn ($m) => ! $m['uguale']),
            'persone' => array_map(fn ($t) => array_filter($a[$t] ?? [], fn ($p) => ! $p['uguale']), ['docenti' => 'docenti', 'alunni' => 'alunni']),
        ]);
    }

    public function scelte(Request $request, ImportazioneLamp $importazione)
    {
        abort_unless($importazione->stato === 'scelte', 409);
        $anno = $importazione->analisi['anno'];
        $d = $request->validate([
            'fino' => ['required', 'date_format:Y-m-d', "after_or_equal:$anno-09-01", 'before_or_equal:'.min(($anno + 1).'-08-31', today()->format('Y-m-d'))],
            'materie' => 'nullable|array', 'materie.*' => 'nullable|exists:materie,id', 'indirizzi' => 'nullable|array', 'indirizzi.*' => 'nullable|exists:indirizzi,id',
            'esiti' => 'nullable|array', 'esiti.*' => ['nullable', Rule::in(array_keys(config('registro.esiti')))],
            'docenti' => 'nullable|array', 'docenti.*' => 'nullable|integer', 'alunni' => 'nullable|array', 'alunni.*' => 'nullable|integer',
        ], ['fino.*' => "Scegli una data dell'anno scolastico {$importazione->nome_anno}, non futura."]);
        foreach (['docenti', 'alunni'] as $t) {
            $scelti = array_filter($d[$t] ?? []);
            $certi = array_filter(array_column($importazione->analisi[$t], 'uguale'));
            if (count($scelti) !== count(array_unique($scelti)) || array_intersect($scelti, $certi)) {
                throw ValidationException::withMessages([$t => 'Hai abbinato due persone di LAMPSchool alla stessa scheda del registro.']);
            }
        }
        // Gli indirizzi hanno per chiave un nome libero: nella pagina sono numerati.
        $chiavi = array_keys($importazione->analisi['indirizzi']);
        $d['indirizzi'] = collect($d['indirizzi'] ?? [])->mapWithKeys(fn ($v, $n) => [$chiavi[$n] ?? '' => $v])->all();
        $importazione->update(['fino' => $d['fino'], 'scelte' => array_diff_key($d, ['fino' => 1]), 'messaggio' => null]);

        return redirect()->route('lampschool.conferma', $importazione);
    }

    public function conferma(ImportazioneLamp $importazione)
    {
        abort_unless($importazione->stato === 'scelte' && $importazione->scelte !== null, 409);

        return view('lampschool.conferma', ['i' => $importazione, 'togliere' => Copia::daTogliere($importazione), 'automatica' => DB::getDriverName() === 'sqlite']);
    }

    public function avvia(Request $request, ImportazioneLamp $importazione)
    {
        abort_unless($importazione->stato === 'scelte' && $importazione->scelte !== null, 409);
        $request->validate(['capito' => 'accepted', 'copia_fatta' => DB::getDriverName() === 'sqlite' ? 'nullable' : 'accepted', 'data' => ['required', Rule::in([$importazione->fino->format('Y-m-d')])]], [
            'capito.accepted' => 'Conferma di aver capito che cosa si cancella.', 'copia_fatta.accepted' => 'Prima serve una copia del database del registro.', 'data.*' => 'La data non è la stessa scelta prima: scrivila di nuovo.',
        ]);
        abort_if(ImportazioneLamp::where('stato', 'copia')->exists(), 409, 'C\'è già un\'altra importazione in corso.');
        $importazione->update(['stato' => 'copia']);

        return redirect()->route('lampschool.mostra', $importazione);
    }

    public function avanza(ImportazioneLamp $importazione, Copia $copia)
    {
        $fatto = $copia->esegui($importazione);
        $importazione->refresh();

        return response()->json(['inCorso' => $importazione->stato === 'copia', 'aspetta' => ! $fatto, 'stato' => ImportazioneLamp::STATI[$importazione->stato], 'testo' => 'Copia in corso']);
    }

    public function elimina(ImportazioneLamp $importazione)
    {
        abort_if($importazione->stato === 'copia', 409);
        $importazione->delete();

        return $this->fatto('Tolta dall\'elenco. I dati già copiati nel registro restano.', 'lampschool.index');
    }
}
