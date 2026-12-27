<?php

namespace App\Services\Azioni;

use App\Models\Partecipante;
use App\Models\Riunione;
use App\Models\User;
use App\Services\Riunioni;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Riunioni viste da chi vi partecipa: elenco, convocazione e firme. Vale per le pagine e per le API. */
class RiunioniUtente extends Azione
{
    public function __construct(private Riunioni $riunioni) {}

    /** Le proprie riunioni oppure, per il personale, tutte quelle che può vedere. */
    public function vista(Request $request): string
    {
        return $request->query('vista') === 'tutte' && $request->user()->personale() ? 'tutte' : 'mie';
    }

    public function elenco(Request $request): Builder
    {
        $u = $request->user();
        $vista = $this->vista($request);
        $q = Riunione::with(['tipo', 'classe', 'aula', 'partecipanti'])->where('anno_scolastico_id', anno_corrente()?->id)
            ->when($vista === 'mie', fn ($q) => $q->where('stato', '!=', 'calendarizzata')->whereHas('partecipanti', fn ($p) => $p->where('user_id', $u->id)), fn ($q) => $q->visibiliA($u))
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('titolo', 'like', "%$t%")->orWhereHas('punti', fn ($p) => $p->where('titolo', 'like', "%$t%"))))
            ->when($request->query('tipo'), fn ($q, $t) => $q->where('tipo_id', $t))->when($request->query('stato'), fn ($q, $s) => $q->where('stato', $s))->when($request->query('classe'), fn ($q, $c) => $q->where('classe_id', $c))
            ->when($request->date('dal'), fn ($q, $d) => $q->where('data', '>=', $d->format('Y-m-d')))->when($request->date('al'), fn ($q, $d) => $q->where('data', '<=', $d->format('Y-m-d')));

        return $q->orderByRaw('data < ?', [today()->format('Y-m-d')])->orderByRaw('case when data >= ? then data end', [today()->format('Y-m-d')])->orderByDesc('data')->orderBy('inizio');
    }

    /** Carica la riunione e segna come letta la convocazione di chi la apre. */
    public function apri(Riunione $riunione, User $u): ?Partecipante
    {
        $riunione->load(['tipo', 'classe', 'materia', 'aula', 'partecipanti.user', 'punti', 'votazioni.opzioni', 'votazioni.punto', 'delibere.punto', 'delibere.protocolli', 'allegati', 'annoScolastico']);
        $this->consenti($riunione->vede($u));
        $io = $riunione->partecipazione($u);
        if ($io && ! $io->letta_il && $riunione->convocata_il) {
            $io->update(['letta_il' => now()]);
        }

        return $io;
    }

    public function firma(Request $request): Esito
    {
        $u = $request->user();
        $dati = $request->validate(['riunioni' => 'required_without:documenti|array', 'riunioni.*' => 'integer', 'documenti' => 'nullable|array', 'documenti.*' => 'array', 'documenti.*.*' => 'string|max:40', 'firma' => ['required', Rule::in(['codice', 'grafica', 'presa_visione'])], 'password' => 'required_if:firma,codice|nullable|current_password', 'immagine' => 'required_if:firma,grafica|nullable|string|max:300000', 'confermo' => 'accepted'],
            ['riunioni.required_without' => 'Scegli almeno un documento.', 'immagine.required_if' => 'Disegna la firma.', 'confermo.accepted' => 'Conferma di aver letto i documenti.', 'password.current_password' => 'La password non è corretta.']);
        $immagine = $dati['firma'] === 'grafica' ? $this->immagine($dati['immagine']) : null;
        $n = 0;
        $scelti = $dati['documenti'] ?? [];
        foreach (Riunione::daFirmare($u)->whereIn('id', [...$dati['riunioni'] ?? [], ...array_keys($scelti)]) as $r) {
            if ($r->partecipazione($u)->tipoFirma($r) !== $dati['firma']) {
                continue;
            }
            if ($r->impronta !== $this->riunioni->impronta($r)) {
                $this->rifiuta("{$r->titolo}: il documento è cambiato dopo la chiusura. Chiedi alla dirigenza di riaprirlo.");
            }
            $this->riunioni->firma($r, $r->partecipazione($u), $immagine, $scelti[$r->id] ?? null);
            $n += count($scelti[$r->id] ?? $r->documentiDaFirmare());
        }

        return $this->fatto($n === 1 ? 'Documento firmato.' : "$n documenti firmati.");
    }

    /** La firma arriva dal riquadro di disegno come JPEG: si accetta solo una vera immagine di dimensioni ragionevoli. */
    private function immagine(string $dato): string
    {
        $binario = str_starts_with($dato, 'data:image/jpeg;base64,') ? base64_decode(substr($dato, 23), true) : false;
        $info = $binario ? @getimagesizefromstring($binario) : false;
        if (! $info || $info[2] !== IMAGETYPE_JPEG || $info[0] > 1200 || $info[1] > 600) {
            throw ValidationException::withMessages(['immagine' => 'La firma non è valida: disegnala di nuovo.']);
        }

        return 'data:image/jpeg;base64,'.base64_encode($binario);
    }
}
