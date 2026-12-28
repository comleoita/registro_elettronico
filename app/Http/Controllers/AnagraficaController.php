<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Services\FotoPersone;
use App\Services\SchedePersone;
use App\Support\CodiceFiscale;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Finestra con l'anagrafica completa di una persona: dirigenza e segreteria. */
class AnagraficaController extends Controller
{
    public function __construct(private SchedePersone $schede) {}

    public function show(Request $request, string $tipo, int $id)
    {
        $p = $this->schede->trova($tipo, $id);
        if ($p instanceof Alunno) {
            $p->load('genitori.user', 'iscrizioneCorrente.classe');
        }
        $dati = ['p' => $p, 'tipo' => SchedePersone::tipo($p), 'modifica' => $this->schede->modifica($request->user(), $p), 'derivati' => CodiceFiscale::dati($p->codice_fiscale, $p::etaMinima())];

        return response()->view($request->ajax() ? 'anagrafica.scheda' : 'anagrafica.pagina', $dati)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $tipo, int $id)
    {
        $p = $this->schede->trova($tipo, $id);
        $this->consenti($this->schede->modifica($request->user(), $p));
        $request->merge(['codice_fiscale' => CodiceFiscale::pulito(is_string($request->codice_fiscale) ? $request->codice_fiscale : null)]
            + array_map(fn ($v) => is_string($v) ? strtoupper($v) : $v, $request->only('provincia', 'provincia_nascita')));
        $dati = $request->validate(SchedePersone::regole($p) + [
            'foto' => 'nullable|file|max:8192|mimes:jpg,jpeg,png,webp,gif',
            'genitori' => 'nullable|array', 'genitori.*.telefono' => 'nullable|string|max:30', 'genitori.*.cellulare' => 'nullable|string|max:30', 'genitori.*.email' => 'nullable|email|max:255',
        ], ['codice_fiscale.unique' => 'Questo codice fiscale è già di un\'altra persona.'], ['genitori.*.email' => 'email del genitore', 'genitori.*.telefono' => 'telefono del genitore', 'genitori.*.cellulare' => 'cellulare del genitore']);
        $genitori = $dati['genitori'] ?? [];
        unset($dati['foto'], $dati['genitori']);
        try {
            $this->schede->salva($request->user(), $p, $dati, $request->file('foto'), $request->boolean('togli_foto'), $genitori);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['foto' => $e->getMessage()]);
        }
        if ($request->expectsJson()) {
            $request->session()->flash('ok', 'Anagrafica aggiornata.');

            return response()->json(['ok' => true]);
        }

        return $this->fatto('Anagrafica aggiornata.');
    }

    public function foto(string $tipo, int $id, FotoPersone $foto)
    {
        $dati = $foto->leggi($this->schede->trova($tipo, $id));
        abort_if($dati === null, 404);

        return response($dati, 200, ['Content-Type' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($dati), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** Dati ricavati dal codice fiscale mentre si scrive. In POST: il codice non deve finire negli indirizzi registrati dal server. */
    public function ricava(Request $request)
    {
        $d = $request->validate(['codice_fiscale' => 'required|string|max:32', 'cognome' => 'nullable|string|max:80', 'nome' => 'nullable|string|max:80', 'adulto' => 'nullable|boolean']);
        $cf = CodiceFiscale::pulito($d['codice_fiscale']);
        if (! CodiceFiscale::valido($cf)) {
            return ['valido' => false, 'messaggio' => 'Il codice fiscale non è valido: controlla di averlo copiato bene.'];
        }
        if (CodiceFiscale::provvisorio($cf)) {
            return ['valido' => true, 'messaggio' => 'Codice provvisorio di 11 cifre: scrivi a mano sesso, data e luogo di nascita.'];
        }
        $dati = CodiceFiscale::dati($cf, $request->boolean('adulto') ? CodiceFiscale::ETA_ADULTI : 0);
        if (! $dati) {
            return ['valido' => false, 'messaggio' => 'La data di nascita scritta nel codice non è possibile per questa persona.'];
        }
        $note = array_filter([
            ! empty($d['cognome']) && ! empty($d['nome']) && ! CodiceFiscale::corrisponde($cf, $d['cognome'], $d['nome']) ? 'Attenzione: non corrisponde a cognome e nome.' : null,
            $dati['omocodia'] ? 'Codice con omocodia, riconosciuto.' : null,
            $dati['luogo_nascita'] ? null : (str_starts_with($dati['belfiore'], 'Z') ? 'Questo Stato estero non è in elenco: scrivi a mano il luogo di nascita.' : 'Comune di nascita non riconosciuto: scrivilo a mano.'),
        ]);

        return ['valido' => true, 'dati' => array_filter(array_intersect_key($dati, array_flip(['sesso', 'data_nascita', 'luogo_nascita', 'provincia_nascita']))), 'messaggio' => implode(' ', $note) ?: 'Codice corretto.'];
    }

    /** Chi non ha ancora il codice fiscale. */
    public function mancanti(Request $request)
    {
        $tipo = isset(SchedePersone::TIPI[$request->query('tipo')]) ? $request->query('tipo') : null;
        $conti = array_map(fn ($t) => SchedePersone::senzaCodice($t)->count(), array_combine(array_keys(SchedePersone::TIPI), array_keys(SchedePersone::TIPI)));
        $tipo ??= array_key_first(array_filter($conti)) ?? 'studente';

        return view('anagrafica.mancanti', ['tipo' => $tipo, 'conti' => $conti, 'persone' => SchedePersone::senzaCodice($tipo)->orderBy('cognome')->orderBy('nome')->paginate(30)->withQueryString()]);
    }
}
