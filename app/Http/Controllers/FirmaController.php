<?php

namespace App\Http\Controllers;

use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Firma;
use App\Services\CopieProtocollate;
use App\Services\Firma\FirmeDigitali;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Documenti da firmare con firma elettronica qualificata. */
class FirmaController extends Controller
{
    public function __construct(private FirmeDigitali $firme) {}

    public function index(Request $request)
    {
        $mie = fn () => Firma::with(['documento.registrazione'])->where('user_id', $request->user()->id);

        return view('firme.index', ['daFirmare' => $mie()->where('stato', 'da_firmare')->oldest('id')->get(), 'firmate' => $mie()->where('stato', 'firmata')->latest('firmata_il')->paginate(20), 'fiscale' => $request->user()->fiscale()]);
    }

    public function chiedi(Request $request, Documento $documento)
    {
        $d = $request->validate(['persone' => 'required|array|max:10', 'persone.*' => [Rule::exists('users', 'id')->where('attivo', true)->whereNotIn('ruolo', ['studente', 'genitore'])], 'nota' => 'nullable|string|max:300']);
        $this->consenti($documento->registrazione->apre($request->user()));
        $n = $this->firme->chiedi($documento, $d['persone'], $d['nota'] ?? null, $request->user());

        return $this->fatto($n ? ($n === 1 ? 'Firma richiesta.' : "$n firme richieste.") : 'Queste persone hanno già il documento.');
    }

    public function togli(Firma $firma)
    {
        $this->firme->chiudi($firma, 'tolta');

        return $this->fatto('Richiesta di firma tolta.');
    }

    /** File da firmare, con il timbro e le firme già fatte. */
    public function file(Request $request, Firma $firma)
    {
        $this->consenti($firma->user_id === $request->user()->id || $firma->documento->registrazione->apre($request->user()));
        $file = $firma->stato === 'firmata' ? $firma->contenuto() : $this->firme->attuale($firma);

        return CopieProtocollate::risposta($file, $firma->nome ?? $this->firme->nome($firma));
    }

    public function carica(Request $request, Firma $firma)
    {
        $this->mia($request, $firma);
        $request->validate(['file' => 'required|file|max:51200']);
        try {
            $this->firme->accetta($firma, $request->file('file')->getContent(), 'file');
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto('Firma controllata: il documento è firmato.');
    }

    public function rifiuta(Request $request, Firma $firma)
    {
        $this->mia($request, $firma);
        $this->firme->chiudi($firma, 'rifiutata', $request->validate(['motivo' => 'required|string|max:290'])['motivo']);

        return $this->fatto('Firma rifiutata: chi l\'ha chiesta riceve un avviso.');
    }

    /** Prepara il collegamento per il programma installato sul computer. */
    public function computer(Request $request)
    {
        $id = $request->validate(['firme' => 'required|array|max:200', 'firme.*' => 'integer'], ['firme.required' => 'Scegli almeno un documento.'])['firme'];
        $firme = Firma::where(['user_id' => $request->user()->id, 'stato' => 'da_firmare'])->whereKey($id)->get();
        abort_if($firme->isEmpty(), 409, 'Questi documenti non sono più da firmare.');
        $collegamento = 'registro-firma:?'.http_build_query(['u' => route('firme.pc'), 'c' => $this->firme->apri($request->user(), $firme)]);

        return view('firme.computer', ['collegamento' => $collegamento, 'quanti' => $firme->count(), 'stato' => route('firme.stato', ['firme' => $firme->pluck('id')->implode(',')])]);
    }

    public function stato(Request $request)
    {
        $id = array_map(intval(...), explode(',', (string) $request->query('firme')));

        return ['mancano' => Firma::where(['user_id' => $request->user()->id, 'stato' => 'da_firmare'])->whereKey($id)->count()];
    }

    private function mia(Request $request, Firma $firma): void
    {
        $this->consenti($firma->user_id === $request->user()->id);
    }
}
