<?php

namespace App\Http\Controllers\Sidi;

use App\Http\Controllers\Controller;
use App\Models\LogAttivita;
use App\Services\EsportaTabella;
use App\Services\Sidi\Confronto;
use App\Services\Sidi\FileElenco;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Elenco scaricato dal SIDI: si carica, si abbinano le colonne, si guardano le differenze e si sceglie che cosa portare nel registro. */
class ElencoController extends Controller
{
    /** Oltre questo numero PHP potrebbe tagliare le caselle inviate. */
    private const MAX_SCELTE = 900;

    public function form()
    {
        // Gli elenchi lasciati a metà contengono dati personali: dopo un giorno si buttano.
        foreach (Storage::files('sidi') as $f) {
            if (Storage::lastModified($f) < now()->subDay()->timestamp) {
                Storage::delete($f);
            }
        }

        return view('sidi.elenco', ['aperto' => $this->aperto()]);
    }

    public function carica(Request $request, FileElenco $file)
    {
        $request->validate(['file' => 'required|file|max:20480|extensions:csv,txt,xls,xlsx,zip', 'solo_iscrizioni' => 'nullable|boolean']);
        $f = $request->file('file');
        $tabelle = $file->leggi($f->getRealPath(), $f->getClientOriginalName());
        // In un archivio con più tabelle si parte da quella che si riconosce meglio.
        $meglio = collect($tabelle)->sortByDesc(fn ($t) => count(array_filter(Confronto::riconosci($t['colonne']))))->keys()->first();
        $this->salva(['tabelle' => $tabelle, 'scelta' => $meglio, 'abbinamento' => Confronto::riconosci($tabelle[$meglio]['colonne']), 'solo_iscrizioni' => $request->boolean('solo_iscrizioni')]);

        return redirect()->route('sidi.elenco.colonne');
    }

    public function colonne(Request $request)
    {
        if (! $d = $this->aperto()) {
            return $this->scaduto();
        }
        $nome = $request->query('tabella');
        if (is_string($nome) && isset($d['tabelle'][$nome]) && $nome !== $d['scelta']) {
            $d = ['scelta' => $nome, 'abbinamento' => Confronto::riconosci($d['tabelle'][$nome]['colonne'])] + $d;
            $this->salva($d);
        }

        return view('sidi.colonne', ['d' => $d, 'tabella' => $d['tabelle'][$d['scelta']], 'campi' => array_map(fn ($c) => $c[0], Confronto::CAMPI)]);
    }

    public function abbina(Request $request)
    {
        if (! $d = $this->aperto()) {
            return $this->scaduto();
        }
        $v = $request->validate(['colonne' => 'required|array|max:200', 'colonne.*' => ['nullable', Rule::in(array_keys(Confronto::CAMPI))]])['colonne'];
        $n = count($d['tabelle'][$d['scelta']]['colonne']);
        $v = array_filter(array_intersect_key($v, array_fill(0, $n, 1)));
        $doppi = array_keys(array_filter(array_count_values($v), fn ($x) => $x > 1));
        if ($doppi) {
            return back()->withErrors('Hai scelto due volte: '.implode(', ', array_map(fn ($c) => Confronto::CAMPI[$c][0], $doppi)).'.')->withInput();
        }
        if (array_diff(['cognome', 'nome'], $v)) {
            return back()->withErrors('Servono almeno le colonne Cognome e Nome.')->withInput();
        }
        if (! array_intersect(['codice_fiscale', 'data_nascita', 'codice_sidi'], $v)) {
            return back()->withErrors('Per riconoscere gli studenti serve il codice fiscale, il codice SIDI o la data di nascita.')->withInput();
        }
        $this->salva(['abbinamento' => $v] + $d);

        return redirect()->route('sidi.elenco.confronto');
    }

    public function confronto(Confronto $confronto)
    {
        if (! $d = $this->aperto()) {
            return $this->scaduto();
        }

        return view('sidi.confronto', ['c' => $this->risultato($confronto, $d), 'd' => $d]);
    }

    public function applica(Request $request, Confronto $confronto)
    {
        if (! $d = $this->aperto()) {
            return $this->scaduto();
        }
        $request->validate(['sostituisci' => 'array', 'sostituisci.*' => 'integer', 'nuovi' => 'array', 'nuovi.*' => 'integer']);
        if (count((array) $request->sostituisci) + count((array) $request->nuovi) > self::MAX_SCELTE) {
            return back()->withErrors('Troppe caselle insieme: usa quella che vale per tutti.');
        }
        $c = $this->risultato($confronto, $d);
        $esito = $confronto->applica($c, [
            'collega' => $request->boolean('collega'), 'completa' => $request->boolean('completa'), 'genitori' => $request->boolean('genitori'),
            'sostituisci' => $request->boolean('sostituisci_tutti') ? array_column($c['diversi'], 'n') : array_map(intval(...), $request->input('sostituisci', [])),
            'nuovi' => $request->boolean('nuovi_tutti') ? array_column($c['nuovi'], 'n') : array_map(intval(...), $request->input('nuovi', [])),
        ]);
        Storage::delete($this->percorso());
        LogAttivita::scrivi('importazione', null, ['tipo' => 'elenco SIDI'] + ['problemi' => count($esito['problemi'])] + $esito);
        $r = $this->fatto("Fatto: {$esito['collegati']} codici SIDI salvati, {$esito['aggiornati']} schede aggiornate, {$esito['creati']} studenti nuovi, {$esito['genitori']} genitori aggiunti.", 'sidi.index');

        return $esito['problemi'] ? $r->withErrors(array_slice($esito['problemi'], 0, 50)) : $r;
    }

    public function annulla()
    {
        Storage::delete($this->percorso());

        return $this->fatto('Elenco eliminato: nel registro non è cambiato nulla.', 'sidi.elenco.form');
    }

    public function differenze(string $formato, Confronto $confronto, EsportaTabella $esporta)
    {
        if (! $d = $this->aperto()) {
            return $this->scaduto();
        }
        $c = $this->risultato($confronto, $d);
        $righe = [];
        foreach ($c['diversi'] as $v) {
            foreach ($v['differenze'] as $campo => $x) {
                $righe[] = [$v['alunno']->nominativo, $v['alunno']->classe?->nome, $campo === 'classe' ? 'Classe' : Confronto::CAMPI[$campo][0], $x['registro'], $x['sidi']];
            }
        }
        foreach ($c['nuovi'] as $v) {
            $righe[] = ["{$v['dati']['cognome']} {$v['dati']['nome']}", $v['classe']?->nome, 'Manca nel registro', '', $v['dati']['codice_fiscale'] ?? ''];
        }
        foreach ($c['assenti'] as $a) {
            $righe[] = [$a->nominativo, $a->classe?->nome, 'Manca nell\'elenco del SIDI', $a->codice_fiscale, ''];
        }
        foreach ($c['scartate'] as $s) {
            $righe[] = [$s['nome'], '', "Riga {$s['riga']} non letta: {$s['perche']}", '', ''];
        }
        LogAttivita::scrivi('esportazione', null, ['tipo' => 'differenze con il SIDI', 'formato' => $formato]);

        return $esporta->risposta($formato, 'Differenze con il SIDI', ['Studente', 'Classe', 'Che cosa', 'Nel registro', 'Sul SIDI'], $righe);
    }

    private function risultato(Confronto $confronto, array $d): array
    {
        return $confronto->esegui($d['tabelle'][$d['scelta']], $d['abbinamento'], $d['solo_iscrizioni']);
    }

    private function percorso(): string
    {
        return 'sidi/'.auth()->id().'.dat';
    }

    private function salva(array $d): void
    {
        Storage::put($this->percorso(), Crypt::encryptString(json_encode($d)));
    }

    private function aperto(): ?array
    {
        return Storage::exists($this->percorso()) ? json_decode(Crypt::decryptString(Storage::get($this->percorso())), true) : null;
    }

    private function scaduto()
    {
        return redirect()->route('sidi.elenco.form')->withErrors('Non c\'è un elenco aperto: carica il file.');
    }
}
