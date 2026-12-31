<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Models\Sito\Contatto;
use App\Models\Sito\Contenuto;
use App\Services\MessaggiSito;
use App\Services\Posta;
use App\Services\Sito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Chi cura il sito prepara i moduli: dove stanno, che cosa chiedono e chi riceve i messaggi. */
class GestioneContattiController extends Controller
{
    public function index(Sito $sito)
    {
        return view('sito.gestione.contatti', ['moduli' => Contatto::with(['destinatari', 'pagine:id,titolo'])->withCount('messaggi')->orderBy('titolo')->get(), 'inLinea' => $sito->attivo()]);
    }

    public function scheda(Posta $posta, ?Contatto $contatto = null)
    {
        $m = $contatto?->exists ? $contatto : new Contatto;
        $privacy = Contenuto::find(impostazione('sito_pagina_privacy'));

        return view('sito.gestione.contatto', [
            'm' => $m, 'persone' => Contatto::possibili()->get(), 'scelti' => $m->exists ? $m->destinatari()->pluck('users.id')->all() : [],
            'pagine' => Contenuto::where('stato', 'pubblicato')->orderBy('tipo')->orderBy('titolo')->get(['id', 'tipo', 'titolo']), 'dove' => $m->exists ? $m->pagine()->pluck('sito_contenuti.id')->all() : [],
            'posta' => $posta->attiva(), 'privacy' => (bool) $privacy?->inLinea(),
        ]);
    }

    public function crea(Request $request)
    {
        return $this->salva($request, new Contatto(['autore_id' => $request->user()->id]));
    }

    public function aggiorna(Request $request, Contatto $contatto)
    {
        return $this->salva($request, $contatto);
    }

    private function salva(Request $request, Contatto $m)
    {
        $attivo = $request->boolean('attivo');
        $d = $request->validate([
            'titolo' => 'required|string|max:120', 'testo' => 'nullable|string|max:2000', 'conferma' => 'nullable|string|max:500',
            'dal' => 'nullable|date', 'al' => 'nullable|date|after_or_equal:dal',
            'aspetto' => ['required', Rule::in(array_keys(Contatto::ASPETTI))], 'telefono' => ['required', Rule::in(array_keys(Contatto::TELEFONO))],
            'argomenti' => 'nullable|string|max:3000', 'conserva_mesi' => 'required|integer|between:1,60',
            'destinatari' => [$attivo ? 'required' : 'nullable', 'array', 'max:50'], 'destinatari.*' => ['integer', Rule::in(Contatto::possibili()->pluck('id'))],
            'pagine' => 'nullable|array|max:200', 'pagine.*' => ['integer', Rule::exists('sito_contenuti', 'id')->where('stato', 'pubblicato')->whereNull('deleted_at')],
        ], ['destinatari.required' => 'Per accendere il modulo scegli almeno una persona che riceve i messaggi.', 'destinatari.*.in' => 'Fra i destinatari c\'è una persona che non può ricevere i messaggi.']);
        $argomenti = collect(preg_split('/\R/', (string) ($d['argomenti'] ?? '')))->map(fn ($a) => Str::limit(trim($a), 120, ''))->filter()->unique()->take(20)->values()->all();
        DB::transaction(function () use ($m, $d, $argomenti, $attivo, $request) {
            $m->fill(['argomenti' => $argomenti ?: null, 'attivo' => $attivo, 'in_home' => $request->boolean('in_home'), 'nel_piede' => $request->boolean('nel_piede')]
                + collect($d)->only(['titolo', 'testo', 'conferma', 'dal', 'al', 'aspetto', 'telefono', 'conserva_mesi'])->all())->save();
            $m->destinatari()->sync($d['destinatari'] ?? []);
            $m->pagine()->sync($d['pagine'] ?? []);
        });

        return $this->fatto($attivo ? 'Modulo salvato e acceso.' : 'Modulo salvato. È spento: i visitatori non lo vedono.', 'gestione-sito.contatti.scheda', $m);
    }

    public function elimina(Contatto $contatto, MessaggiSito $messaggi)
    {
        $messaggi->eliminaModulo($contatto);

        return $this->fatto('Modulo eliminato, con i suoi messaggi.', 'gestione-sito.contatti');
    }
}
