<?php

namespace App\Http\Controllers\Minisiti;

use App\Enums\Ruolo;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoPersona;
use App\Models\User;
use App\Services\Notifiche;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Persone di un minisito. Le sceglie il personale: uno studente amministratore vede l'elenco e può togliere
 * i redattori, ma non cercare altre persone né dare ruoli.
 */
class PersoneController extends BaseController
{
    public function index(Request $request, Minisito $minisito)
    {
        $this->amministra($request, $minisito);
        $u = $request->user();
        $q = mb_substr(trim((string) $request->query('q')), 0, 80);

        return view('minisiti.gestione.persone', [
            'm' => $minisito, 'q' => $q, 'sceglie' => $u->personale(), 'web' => $u->gestisceSito(),
            'persone' => $minisito->persone()->with('user.alunno.iscrizioneCorrente.classe')->get()->sortBy('user.nominativo'),
            'trovati' => $u->personale() && mb_strlen($q) >= 2 ? $this->cerca($u, $minisito, $q) : null,
        ]);
    }

    /** Colleghi in servizio e studenti che chi cerca può già vedere nel registro. */
    private function cerca(User $u, Minisito $m, string $q): Collection
    {
        $x = User::with(['alunno.iscrizioneCorrente.classe', 'docente'])->where('attivo', true)->where('ruolo', '!=', Ruolo::Genitore)->whereNotIn('id', $m->persone()->select('user_id'));
        foreach (array_slice(preg_split('/\s+/u', $q), 0, 4) as $p) {
            $p = str_replace(['%', '_'], '', $p);
            $x->where(fn ($w) => $w->where('cognome', 'like', "%$p%")->orWhere('nome', 'like', "%$p%"));
        }

        return $x->orderBy('cognome')->orderBy('nome')->limit(200)->get()->filter(fn ($p) => $this->affidabile($u, $p))->take(20)->values();
    }

    private function affidabile(User $chi, User $p): bool
    {
        if (! $p->attivo || $p->ruolo === Ruolo::Genitore) {
            return false;
        }
        if ($p->ruolo !== Ruolo::Studente) {
            return $p->ruolo !== Ruolo::Docente || (bool) $p->docente?->inServizio();
        }
        $i = $p->alunno?->iscrizioneCorrente;

        return $i && ($i->al === null || $i->al >= today()) && $chi->vedeAlunno($p->alunno);
    }

    public function aggiungi(Request $request, Minisito $minisito)
    {
        $this->amministra($request, $minisito);
        $u = $request->user();
        $this->consenti($u->personale());
        $d = $request->validate(['persona' => 'required|integer', 'ruolo' => ['required', Rule::in(array_keys(MinisitoPersona::RUOLI))]]);
        $p = User::with('alunno.iscrizioneCorrente')->findOrFail($d['persona']);
        $this->consenti($this->affidabile($u, $p));
        $nuova = $minisito->persone()->firstOrCreate(['user_id' => $p->id], ['ruolo' => $d['ruolo'], 'autore_id' => $u->id]);
        if ($nuova->wasRecentlyCreated && $p->id !== $u->id) {
            app(Notifiche::class)->invia([$p], 'documento', 'Minisito '.$minisito->nome, 'Ti è stato affidato come '.mb_strtolower(MinisitoPersona::RUOLI[$d['ruolo']]).'.', route('gestione-minisiti.show', $minisito));
        }

        return $this->fatto($p->nominativo.' ora cura il minisito.', 'gestione-minisiti.persone', $minisito);
    }

    private function sua(Minisito $m, int $persona): MinisitoPersona
    {
        return $m->persone()->findOrFail($persona);
    }

    public function cambia(Request $request, Minisito $minisito, int $persona)
    {
        $this->amministra($request, $minisito);
        $this->consenti($request->user()->personale());
        $this->sua($minisito, $persona)->update($request->validate(['ruolo' => ['required', Rule::in(array_keys(MinisitoPersona::RUOLI))]]));

        return $this->fatto('Ruolo aggiornato.');
    }

    public function togli(Request $request, Minisito $minisito, int $persona)
    {
        $this->amministra($request, $minisito);
        $p = $this->sua($minisito, $persona);
        $this->consenti($request->user()->personale() || $p->ruolo === 'redattore');
        $p->delete();

        return $this->fatto('La persona non cura più il minisito.', 'gestione-minisiti.persone', $minisito);
    }

    /** Gli studenti redattori pubblicano da soli: lo decide solo chi gestisce il sito della scuola. */
    public function studenti(Request $request, Minisito $minisito)
    {
        $minisito->update(['studenti_pubblicano' => $request->boolean('studenti_pubblicano')]);

        return $this->fatto($minisito->studenti_pubblicano ? 'Gli studenti redattori ora pubblicano senza approvazione.' : 'Ciò che scrivono gli studenti redattori va approvato.');
    }
}
