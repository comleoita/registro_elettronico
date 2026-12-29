<?php

namespace App\Http\Controllers\Mensa;

use App\Http\Controllers\Controller;
use App\Models\Alunno;
use App\Models\LogAttivita;
use App\Models\Mensa\Dieta;
use App\Services\ArchivioProtocollo;
use App\Services\ConvenzioniFsl;
use App\Services\Mensa;
use App\Services\Notifiche;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Richieste di dieta speciale, con il certificato cifrato. */
class DieteController extends Controller
{
    public function __construct(private ArchivioProtocollo $archivio, private Notifiche $notifiche, private Mensa $mensa) {}

    public function index(Request $request)
    {
        $stato = array_key_exists((string) $request->query('stato'), Dieta::STATI) ? $request->query('stato') : null;
        $diete = Dieta::with('alunno.iscrizioneCorrente.classe')
            ->when($stato, fn ($q) => $q->where('stato', $stato), fn ($q) => $q->whereIn('stato', ['richiesta', 'approvata']))
            ->orderByRaw("case when stato = 'richiesta' then 0 else 1 end")->latest('id')->paginate(30)->withQueryString();

        return view('mensa.diete', compact('diete', 'stato'));
    }

    public function store(Request $request, Alunno $alunno)
    {
        $u = $request->user();
        $this->consenti($u->agisceMensa($alunno));
        $dati = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Dieta::TIPI))],
            'indicazione' => 'required|string|max:200',
            'motivo' => 'nullable|string|max:1000',
            'certificato' => 'required_if:tipo,sanitaria|nullable|file|max:5120|mimes:pdf,jpg,jpeg,png',
        ], ['indicazione.required' => 'Scrivi che cosa serve, per esempio "senza glutine".', 'certificato.required_if' => 'Per una dieta per motivi di salute allega il certificato medico.']);
        $file = [];
        if ($f = $request->file('certificato')) {
            $contenuto = $f->getContent();
            $mime = ConvenzioniFsl::riconosci($contenuto);
            if (! $mime || $mime === 'application/pkcs7-mime') {
                throw ValidationException::withMessages(['certificato' => 'Carica un PDF oppure un\'immagine JPG o PNG.']);
            }
            $file = ['percorso' => $this->archivio->scrivi($contenuto), 'nome_file' => mb_substr($f->getClientOriginalName(), 0, 150), 'mime' => $mime, 'dimensione' => strlen($contenuto), 'sha256' => hash('sha256', $contenuto)];
        }
        Dieta::create(['alunno_id' => $alunno->id, 'tipo' => $dati['tipo'], 'indicazione' => $dati['indicazione'], 'motivo' => $dati['motivo'] ?? null, 'richiesta_da' => $u->id] + $file);
        if (! $u->gestisceMensa()) {
            $this->notifiche->invia($this->mensa->gestori(), Mensa::EVENTO, 'Dieta da approvare', 'È arrivata una richiesta di dieta.', route('mensa.diete.index'));
        }

        return $this->fatto('Richiesta di dieta inviata: vale dopo l\'approvazione.');
    }

    public function decidi(Request $request, Dieta $dieta)
    {
        abort_unless($dieta->stato === 'richiesta' || $dieta->stato === 'approvata', 422, 'Questa richiesta è già chiusa.');
        $dati = $request->validate([
            'esito' => 'required|in:approvata,respinta',
            'indicazione' => 'required|string|max:200',
            'scadenza' => [Rule::requiredIf($dieta->tipo === 'sanitaria' && $request->input('esito') === 'approvata'), 'nullable', 'date'],
            'risposta' => 'nullable|string|max:500|required_if:esito,respinta',
        ], ['scadenza.required' => 'Indica fino a quando vale il certificato.', 'risposta.required_if' => 'Spiega perché non si può accogliere.']);
        if ($dati['esito'] === 'approvata' && $dieta->tipo === 'sanitaria' && ! $dieta->percorso) {
            throw ValidationException::withMessages(['esito' => 'Manca il certificato medico.']);
        }
        $dieta->update(['stato' => $dati['esito'], 'indicazione' => $dati['indicazione'], 'scadenza' => $dati['scadenza'] ?? null, 'risposta' => $dati['risposta'] ?? null, 'deciso_da' => $request->user()->id, 'deciso_il' => now()]);
        $alunno = $dieta->alunno;
        $a = $alunno->maggiorenne() ? [$alunno->user_id] : $alunno->genitori()->pluck('genitori.user_id')->all();
        $this->notifiche->invia($a, Mensa::EVENTO, $dati['esito'] === 'approvata' ? 'Dieta approvata' : 'Dieta non accolta', "Guarda la risposta per {$alunno->nome}.", route('mensa.alunno', $alunno));

        return $this->fatto($dati['esito'] === 'approvata' ? 'Dieta approvata.' : 'Richiesta respinta.');
    }

    public function chiudi(Dieta $dieta)
    {
        abort_unless($dieta->stato === 'approvata', 422);
        $dieta->update(['stato' => 'chiusa']);

        return $this->fatto('Dieta conclusa: la cucina non la riceve più.');
    }

    /** La famiglia ritira una richiesta non ancora decisa; chi gestisce può eliminare anche le altre. */
    public function destroy(Request $request, Dieta $dieta)
    {
        $u = $request->user();
        $this->consenti($u->gestisceMensa() || ($u->agisceMensa($dieta->alunno) && $dieta->stato === 'richiesta'));
        $percorso = $dieta->percorso;
        $dieta->delete();
        if ($percorso) {
            $this->archivio->scarta([$percorso]);
        }

        return $this->fatto('Richiesta eliminata.');
    }

    public function certificato(Request $request, Dieta $dieta)
    {
        $this->consenti($request->user()->leggeDieteMensa($dieta->alunno));
        abort_unless($dieta->percorso, 404);
        try {
            $contenuto = $this->archivio->leggi($dieta->percorso, $dieta->sha256);
        } catch (RuntimeException $e) {
            report($e);
            abort(409, $e->getMessage());
        }
        LogAttivita::scrivi('lettura', $dieta);

        return response()->streamDownload(fn () => print ($contenuto), $dieta->nome_file, ['Content-Type' => $dieta->mime, 'X-Content-Type-Options' => 'nosniff']);
    }
}
