<?php

namespace App\Http\Controllers;

use App\Models\AnnoScolastico;
use App\Models\Chiusura;
use App\Models\Circolare;
use App\Models\ClasseConcorso;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\Materia;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\Sito\Contenuto;
use App\Services\CircolariDaFirmare;
use App\Services\GestoreTemi;
use App\Support\Dirigenti;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ImpostazioniController extends Controller
{
    public const ISTITUTO = ['istituto_nome' => 'Denominazione', 'sito_tipo' => 'Tipo di scuola', 'istituto_codice' => 'Codice meccanografico', 'istituto_indirizzo' => 'Indirizzo', 'istituto_comune' => 'CAP, comune e provincia', 'istituto_cf' => 'Codice fiscale', 'istituto_telefono' => 'Telefono', 'istituto_email' => 'PEO', 'istituto_pec' => 'PEC', 'istituto_sito' => 'Sito web', 'istituto_dirigente' => 'Dirigente scolastico (per le stampe)', 'istituto_dsga' => 'Direttore dei servizi generali e amministrativi', 'protocollo_ipa' => 'Codice IPA', 'sito_cuf' => 'Codice univoco per la fatturazione (CUF)'];

    private const COLLEGAMENTI = ['sito_accessibilita', 'sito_obiettivi', 'sito_whistleblowing', 'sito_usr', 'sito_ust', 'sito_comune'];

    /** Dati della scuola per registro, protocollo e sito. Chi ha solo il permesso Web cambia soltanto la parte del sito. */
    public function istituto(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->dirigenza() || $u->gestisceSito());

        return view('impostazioni.istituto', ['campi' => self::ISTITUTO, 'scuola' => $u->dirigenza(), 'pagine' => Contenuto::where('tipo', 'pagina')->orderBy('titolo')->pluck('titolo', 'id')]);
    }

    public function circolari()
    {
        return view('impostazioni.circolari', ['possibile' => CircolariDaFirmare::possibile(), 'dirigente' => CircolariDaFirmare::dirigente(), 'inFirma' => Circolare::whereNotNull('firma_richiesta_il')->whereNull('pubblicata_il')->count()]);
    }

    public function salvaCircolari(Request $request)
    {
        $firma = $request->boolean('circolari_firma');
        if ($firma && ! CircolariDaFirmare::possibile()) {
            return back()->withErrors('Prima attiva i moduli Firma digitale e Protocollo.');
        }
        if ($firma && ! CircolariDaFirmare::dirigente()?->fiscale()) {
            return back()->withErrors('Prima aggiungi il codice fiscale del dirigente in Utenze e credenziali: serve per riconoscere la sua firma.');
        }
        Impostazione::scrivi('circolari_firma', $firma ? '1' : '0');
        LogAttivita::scrivi('modifica', null, ['circolari_firma' => $firma]);

        return $this->fatto($firma ? 'Le circolari vanno in coda per la firma del dirigente e si pubblicano appena firmate.' : 'Le circolari si pubblicano senza firma digitale.');
    }

    public function salvaIstituto(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->dirigenza() || $u->gestisceSito());
        $sociali = array_map(fn ($k) => "sito_$k", array_keys(config('sito.sociali')));
        $collegamenti = [...self::COLLEGAMENTI, ...$sociali];
        $pagina = ['nullable', Rule::exists('sito_contenuti', 'id')->where('tipo', 'pagina')->whereNull('deleted_at')];
        $dati = $request->validate(($u->dirigenza() ? array_fill_keys(array_keys(self::ISTITUTO), 'nullable|string|max:200') + [
            'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:1024', 'voti_giorni_modifica' => 'nullable|integer|between:1,365', 'sito_motto' => 'nullable|string|max:300',
        ] : []) + array_fill_keys($collegamenti, ['nullable', 'url:http,https', 'max:500']) + ['sito_testo_piede' => 'nullable|string|max:500', 'sito_accessibilita_email' => 'nullable|email|max:200', 'sito_pagina_privacy' => $pagina, 'sito_pagina_note' => $pagina]);
        if ($u->dirigenza()) {
            $request->validate(['istituto_nome' => 'required', 'protocollo_ipa' => ['nullable', 'max:20', 'regex:/^[A-Za-z0-9_]+$/']], [], ['protocollo_ipa' => 'codice IPA', 'istituto_nome' => 'denominazione']);
            $this->salvaDirigente($request);
            foreach ([...array_diff(array_keys(self::ISTITUTO), ['istituto_dirigente']), 'sito_motto'] as $c) {
                Impostazione::scrivi($c, $dati[$c] ?? null);
            }
            Impostazione::scrivi('firma_sostituzione_libera', $request->boolean('firma_sostituzione_libera') ? '1' : '0');
            foreach (modulo('sostituzioni') ? ['sostituzioni_docenti', 'sostituzioni_studenti'] : [] as $c) {
                Impostazione::scrivi($c, $request->boolean($c) ? '1' : '0');
            }
            Impostazione::scrivi('maggiorenni_genitori', $request->boolean('maggiorenni_genitori') ? '1' : '0');
            // Il termine per correggere i voti lo decide solo il dirigente.
            if ($u->dirigente() && isset($dati['voti_giorni_modifica'])) {
                Impostazione::scrivi('voti_giorni_modifica', (string) $dati['voti_giorni_modifica']);
            }
            if ($request->hasFile('logo') || $request->boolean('togli_logo')) {
                if ($vecchio = impostazione('istituto_logo')) {
                    Storage::delete($vecchio);
                }
                Impostazione::scrivi('istituto_logo', $request->hasFile('logo') ? $request->file('logo')->store('istituto') : null);
            }
        }
        foreach ([...$collegamenti, 'sito_testo_piede', 'sito_accessibilita_email'] as $k) {
            Impostazione::scrivi($k, $dati[$k] ?? null);
        }
        foreach (['sito_pagina_privacy', 'sito_pagina_note'] as $k) {
            if (! empty($dati[$k])) {
                Impostazione::scrivi($k, (string) $dati[$k]);
            }
        }
        foreach (['sito_europa', 'sito_mostra_data'] as $k) {
            Impostazione::scrivi($k, $request->boolean($k) ? '1' : '0');
        }
        LogAttivita::scrivi('impostazioni', null, ['sezione' => 'istituto']);

        return $this->fatto('Dati dell\'istituto salvati.');
    }

    /** Un nome scritto male si corregge ovunque; un nuovo dirigente firma solo da quando è in servizio. */
    private function salvaDirigente(Request $request): void
    {
        $prima = (string) impostazione('istituto_dirigente');
        $ora = trim((string) $request->input('istituto_dirigente', $prima));
        $cambia = $prima !== '' && $ora !== $prima;
        $dati = $request->validate([
            'istituto_dirigente' => $prima !== '' ? 'sometimes|required' : 'nullable',
            'dirigente_cambio' => [$cambia ? 'required' : 'nullable', 'in:correzione,nuovo'],
            'dirigente_dal' => [$cambia && $request->input('dirigente_cambio') === 'nuovo' ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'precedenti' => 'nullable|array|max:50', 'precedenti.*.nome' => 'nullable|string|max:200', 'precedenti.*.al' => 'nullable|required_with:precedenti.*.nome|date_format:Y-m-d|before_or_equal:today',
        ], ['dirigente_cambio.required' => 'Hai cambiato il nome del dirigente: indica se correggi un errore o se è arrivato un nuovo dirigente.', 'precedenti.*.al.required_with' => 'Per ogni dirigente precedente indica l\'ultimo giorno di servizio.'],
            ['istituto_dirigente' => 'dirigente scolastico', 'dirigente_dal' => 'in servizio dal', 'precedenti.*.al' => 'ultimo giorno di servizio']);
        if (isset($dati['precedenti'])) {
            Dirigenti::correggi($dati['precedenti']);
        }
        if ($ora === $prima) {
            return;
        }
        if ($cambia && $dati['dirigente_cambio'] === 'nuovo') {
            Dirigenti::cambia($ora, Carbon::parse($dati['dirigente_dal'])->subDay()->endOfDay());
        } else {
            Impostazione::scrivi('istituto_dirigente', $ora);
        }
        LogAttivita::scrivi('impostazioni', null, ['dirigente' => $ora, 'prima' => $prima, 'motivo' => $cambia ? $dati['dirigente_cambio'] : 'primo inserimento']);
    }

    public function logo()
    {
        $file = impostazione('istituto_logo');
        abort_unless($file && Storage::exists($file), 404);

        return Storage::response($file, null, ['Cache-Control' => 'public, max-age=604800', 'Content-Security-Policy' => "default-src 'none'"]);
    }

    /** Il tema vale per tutta la scuola e lo sceglie solo il dirigente. */
    public function temi(GestoreTemi $temi)
    {
        return view('impostazioni.temi', ['elenco' => $temi->tutti(), 'attivo' => $temi->attivo()]);
    }

    public function salvaTema(Request $request, GestoreTemi $temi)
    {
        $tema = $request->validate(['tema' => ['required', Rule::in(array_keys($temi->tutti()))]])['tema'];
        Impostazione::scrivi('tema', $tema);
        LogAttivita::scrivi('impostazioni', null, ['tema' => $tema]);

        return $this->fatto('Tema applicato a tutta la scuola.');
    }

    public function calendario()
    {
        return view('impostazioni.calendario', ['iscritti' => (bool) anno_corrente()?->classi()->whereHas('iscrizioni')->exists(), 'anni' => AnnoScolastico::with('periodi')->orderByDesc('inizio')->get(), 'chiusure' => Chiusura::orderBy('dal')->get(), 'ore' => OraLezione::orderBy('numero')->get()]);
    }

    public function anno(Request $request)
    {
        $dati = $request->validate([
            'nome' => ['required', 'regex:/^\d{4}\/\d{4}$/', 'unique:anni_scolastici'], 'inizio' => 'required|date', 'fine' => 'required|date|after:inizio',
            'suddivisione' => 'required|in:quadrimestri,trimestre', 'fine_primo' => 'required|date|after:inizio|before:fine',
        ]);
        DB::transaction(function () use ($dati) {
            $anno = AnnoScolastico::create(['nome' => $dati['nome'], 'inizio' => $dati['inizio'], 'fine' => $dati['fine'], 'corrente' => ! AnnoScolastico::where('corrente', true)->exists()]);
            $nomi = $dati['suddivisione'] === 'quadrimestri' ? ['Primo quadrimestre', 'Secondo quadrimestre'] : ['Trimestre', 'Pentamestre'];
            $anno->periodi()->create(['nome' => $nomi[0], 'inizio' => $dati['inizio'], 'fine' => $dati['fine_primo']]);
            $anno->periodi()->create(['nome' => $nomi[1], 'inizio' => Carbon::parse($dati['fine_primo'])->addDay(), 'fine' => $dati['fine'], 'finale' => true]);
        });

        return $this->fatto('Anno scolastico creato.');
    }

    /** Solo per la prima configurazione: con studenti iscritti si usa il passaggio al nuovo anno, che li sposta nelle nuove classi. */
    public function annoCorrente(AnnoScolastico $anno)
    {
        if (anno_corrente()?->classi()->whereHas('iscrizioni')->exists()) {
            return back()->withErrors('Ci sono studenti iscritti nell\'anno in corso: usa "Nuovo anno scolastico".');
        }
        DB::transaction(function () use ($anno) {
            AnnoScolastico::where('corrente', true)->update(['corrente' => false]);
            $anno->update(['corrente' => true]);
        });
        LogAttivita::scrivi('impostazioni', null, ['anno_corrente' => $anno->nome]);

        return $this->fatto("Anno corrente: {$anno->nome}.");
    }

    public function chiusura(Request $request)
    {
        Chiusura::create($request->validate(['dal' => 'required|date', 'al' => 'required|date|after_or_equal:dal', 'descrizione' => 'required|string|max:120']));

        return $this->fatto('Sospensione delle lezioni inserita.');
    }

    public function eliminaChiusura(Chiusura $chiusura)
    {
        $chiusura->delete();

        return $this->fatto('Sospensione eliminata.');
    }

    public function ore(Request $request)
    {
        $dati = $request->validate(['ore' => 'required|array|between:1,10', 'ore.*.inizio' => 'nullable|required_with:ore.*.fine|date_format:H:i', 'ore.*.fine' => 'nullable|required_with:ore.*.inizio|date_format:H:i']);
        $ore = array_values(array_filter($dati['ore'], fn ($o) => ! empty($o['inizio'])));
        if (! $ore || OrarioLezione::where('ora', '>', count($ore))->exists()) {
            return back()->withErrors('Ci sono lezioni in orario oltre l\'ultima ora indicata.');
        }
        DB::transaction(function () use ($ore) {
            OraLezione::query()->delete();
            foreach ($ore as $i => $o) {
                OraLezione::create(['numero' => $i + 1] + $o);
            }
        });

        return $this->fatto('Scansione oraria salvata.');
    }

    public function materie()
    {
        return view('impostazioni.materie', ['materie' => Materia::with('classiConcorso')->orderBy('ordine')->orderBy('nome')->get(), 'concorso' => ClasseConcorso::where('attiva', true)->orderBy('codice')->get()]);
    }

    public function salvaMateria(Request $request, ?Materia $materia = null)
    {
        $dati = $request->validate([
            'nome' => ['required', 'string', 'max:120', Rule::unique('materie')->ignore($materia)], 'sigla' => 'required|string|max:12', 'ordine' => 'required|integer|between:1,999',
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_materia')))], 'concorso' => 'nullable|array', 'concorso.*' => 'exists:classi_concorso,id',
        ]);
        $concorso = $dati['concorso'] ?? [];
        unset($dati['concorso']);
        $dati['fa_media'] = $request->boolean('fa_media');
        $materia = $materia?->exists ? tap($materia)->update($dati) : Materia::create($dati);
        $materia->classiConcorso()->sync($concorso);

        return $this->fatto('Materia salvata.');
    }

    public function eliminaMateria(Materia $materia)
    {
        try {
            $materia->delete();
        } catch (QueryException) {
            return back()->withErrors('La materia è usata in cattedre, voti o lezioni.');
        }

        return $this->fatto('Materia eliminata.');
    }

    public function classiConcorso(Request $request)
    {
        return view('impostazioni.concorso', ['elenco' => ClasseConcorso::when($request->query('q'), fn ($q, $t) => $q->where('codice', 'like', "%$t%")->orWhere('denominazione', 'like', "%$t%"))->orderBy('tabella')->orderBy('codice')->get()]);
    }

    public function salvaConcorso(Request $request)
    {
        $dati = $request->validate(['codice' => 'required|string|max:8', 'denominazione' => 'required|string|max:255', 'tabella' => 'required|in:A,B,Sostegno,Altro']);
        ClasseConcorso::updateOrCreate(['codice' => strtoupper($dati['codice'])], $dati + ['attiva' => true]);

        return $this->fatto('Classe di concorso salvata.');
    }

    public function commutaConcorso(ClasseConcorso $concorso)
    {
        $concorso->update(['attiva' => ! $concorso->attiva]);

        return $this->fatto('Classe di concorso aggiornata.');
    }

    public function log(Request $request)
    {
        return view('impostazioni.log', ['voci' => LogAttivita::with('user')
            ->when($request->query('azione'), fn ($q, $a) => $q->where('azione', $a))
            ->when($request->query('oggetto'), fn ($q, $o) => $q->where('oggetto', $o))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString()]);
    }
}
