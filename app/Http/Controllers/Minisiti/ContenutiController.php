<?php

namespace App\Http\Controllers\Minisiti;

use App\Http\Controllers\Sito\Concerns\ControllaImmagini;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Models\User;
use App\Models\VersioneTesto;
use App\Services\Notifiche;
use App\Support\TestoFormattato;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pagine e notizie di un minisito. Chi non può pubblicare lavora sulle bozze; se cambia un contenuto
 * già in linea la modifica resta una proposta e i visitatori vedono il testo approvato.
 */
class ContenutiController extends BaseController
{
    use ControllaImmagini;

    public function index(Request $request, Minisito $minisito)
    {
        $this->redige($request, $minisito);
        $u = $request->user();

        return view('minisiti.gestione.show', [
            'm' => $minisito, 'pubblica' => $minisito->pubblica($u), 'amministra' => $minisito->amministra($u), 'web' => $u->gestisceSito(),
            'contenuti' => $minisito->contenuti()->whereIn('tipo', $minisito->tipi())->with(['redattore', 'proponente'])->orderByRaw("case tipo when 'home' then 0 when 'pagina' then 1 when 'numero' then 2 else 3 end")->orderBy('ordine')->orderByDesc('updated_at')->get()->each->setRelation('minisito', $minisito),
            'cestino' => $minisito->pubblica($u) ? $minisito->contenuti()->onlyTrashed()->latest('deleted_at')->limit(20)->get() : collect(),
        ]);
    }

    private function modulo(Request $request, Minisito $m, MinisitoContenuto $c)
    {
        $c->setRelation('minisito', $m);

        return view('minisiti.gestione.contenuto', ['pdf' => $c->tipo === 'numero' ? $m->file()->where('mime', 'application/pdf')->latest('id')->pluck('nome', 'id') : null, 'm' => $m, 'c' => $c, 'f' => $c->conProposta(), 'pubblica' => $m->pubblica($request->user()), 'elimina' => $this->eliminabile($request->user(), $m, $c)]);
    }

    private function suo(Minisito $m, MinisitoContenuto $c): void
    {
        abort_unless($c->minisito_id === $m->id, 404);
        $c->setRelation('minisito', $m);
    }

    public function nuovo(Request $request, Minisito $minisito, string $tipo)
    {
        $this->redige($request, $minisito);
        abort_unless(in_array($tipo, $minisito->tipi(), true), 404);

        return $this->modulo($request, $minisito, new MinisitoContenuto(['tipo' => $tipo, 'minisito_id' => $minisito->id]));
    }

    public function modifica(Request $request, Minisito $minisito, MinisitoContenuto $contenuto)
    {
        $this->redige($request, $minisito);
        $this->suo($minisito, $contenuto);

        return $this->modulo($request, $minisito, $contenuto);
    }

    public function crea(Request $request, Minisito $minisito, string $tipo)
    {
        $this->redige($request, $minisito);
        abort_unless(in_array($tipo, $minisito->tipi(), true), 404);

        return $this->salva($request, $minisito, new MinisitoContenuto(['tipo' => $tipo, 'minisito_id' => $minisito->id, 'autore_id' => $request->user()->id]));
    }

    public function aggiorna(Request $request, Minisito $minisito, MinisitoContenuto $contenuto)
    {
        $this->redige($request, $minisito);
        $this->suo($minisito, $contenuto);

        return $this->salva($request, $minisito, $contenuto);
    }

    private function salva(Request $request, Minisito $m, MinisitoContenuto $c)
    {
        $u = $request->user();
        $pubblica = $m->pubblica($u);
        $d = $request->validate([
            'titolo' => 'required|string|max:200', 'sommario' => 'nullable|string|max:400', 'testo' => 'nullable|string|max:200000', 'copertina_id' => ['nullable', File::esiste($m)],
            'ordine' => 'nullable|integer|between:0,9999', 'azione' => 'nullable|in:bozza,pubblica', 'letto' => 'nullable|string|max:40',
            'firma' => 'nullable|string|max:120', 'rubrica_id' => ['nullable', Rule::in(array_column($m->rubriche ?? [], 'id'))], 'allegato_id' => [$c->tipo === 'numero' ? 'required' : 'exclude', File::esiste($m)->where('mime', 'application/pdf')],
        ], ['allegato_id.required' => 'Scegli il PDF del numero.']);
        // Più persone lavorano sullo stesso minisito: nessuno cancella senza saperlo il lavoro di un altro.
        if ($c->exists && isset($d['letto']) && $d['letto'] !== (string) $c->updated_at?->timestamp) {
            throw ValidationException::withMessages(['testo' => 'Nel frattempo '.($c->redattore?->nominativo ?? 'un\'altra persona').' ha salvato questa pagina. Apri la pagina in un\'altra scheda e confronta: se premi di nuovo Salva, vale il tuo testo.']);
        }
        $this->controllaImmagini([$d['testo'] ?? '']);
        $campi = ['titolo' => $d['titolo'], 'sommario' => $d['sommario'] ?? null, 'testo' => TestoFormattato::pulisci($d['testo'] ?? null, true), 'copertina_id' => isset($d['copertina_id']) ? (int) $d['copertina_id'] : null];
        // Col tema standard questi dati non si vedono nel modulo: restano com'erano.
        if ($m->giornalino() && $c->tipo === 'notizia') {
            $campi += ['firma' => $d['firma'] ?? null, 'rubrica_id' => isset($d['rubrica_id']) ? (int) $d['rubrica_id'] : null];
        } elseif ($c->tipo === 'numero') {
            $campi['allegato_id'] = (int) $d['allegato_id'];
        }
        $manda = ($d['azione'] ?? 'bozza') === 'pubblica';

        if ($c->stato === 'pubblicato' && ! $pubblica) {
            $c->update(['proposta' => $campi, 'proposta_da' => $u->id]);
            $this->avvisa($m, $c, $u);

            return $this->fatto('Modifiche inviate: i visitatori vedranno il nuovo testo quando un amministratore le approva.', 'gestione-minisiti.contenuti.modifica', [$m, $c]);
        }
        $daInviare = $manda && ! $pubblica && $c->stato !== 'da_approvare';
        $c->fill($campi + ['proposta' => null, 'proposta_da' => null]);
        if ($pubblica) {
            $c->ordine = $d['ordine'] ?? $c->ordine ?? 0;
            if ($m->giornalino() && $c->tipo === 'notizia') {
                $c->in_evidenza = $request->boolean('in_evidenza');
            }
        }
        if ($c->exists && $c->isDirty('titolo') && ! $c->pubblicato_il && $c->tipo !== 'home') {
            $c->slug = MinisitoContenuto::slugLibero($c);
        }
        if ($c->stato !== 'pubblicato') {
            $c->stato = $manda ? ($pubblica ? 'pubblicato' : 'da_approvare') : 'bozza';
        }
        $c->save();
        if ($daInviare) {
            $this->avvisa($m, $c, $u);
        }

        return $this->fatto(match ($c->stato) {
            'pubblicato' => $m->visibile() ? 'Pubblicato.' : 'Salvato: si vedrà quando il minisito sarà in linea.', 'da_approvare' => 'Inviato: lo pubblicherà un amministratore del minisito.', default => 'Bozza salvata.',
        }, 'gestione-minisiti.contenuti.modifica', [$m, $c]);
    }

    /** Avvisa gli amministratori del minisito; se non ce ne sono, chi lo ha creato. */
    private function avvisa(Minisito $m, MinisitoContenuto $c, User $da): void
    {
        $chi = $m->persone()->where('ruolo', 'amministratore')->pluck('user_id');
        app(Notifiche::class)->invia($chi->isEmpty() ? collect([$m->autore_id])->filter() : $chi, 'documento', $m->nome.': testo da approvare', "{$c->titolo}, di {$da->nominativo}", route('gestione-minisiti.contenuti.modifica', [$m, $c]));
    }

    /** Approva o scarta le modifiche proposte su un contenuto in linea. */
    public function proposta(Request $request, Minisito $minisito, MinisitoContenuto $contenuto)
    {
        $this->suo($minisito, $contenuto);
        $this->consenti($minisito->pubblica($request->user()));
        abort_unless((bool) $contenuto->proposta, 422);
        $si = $request->validate(['esito' => 'required|in:approva,scarta'])['esito'] === 'approva';
        $da = $contenuto->proposta_da;
        $contenuto->fill(($si ? array_intersect_key($contenuto->proposta, array_flip(MinisitoContenuto::CAMPI)) : []) + ['proposta' => null, 'proposta_da' => null])->save();
        $this->rispondi($minisito, $contenuto, $da, $si ? 'Le tue modifiche sono in linea.' : 'Le tue modifiche non sono state approvate.');

        return $this->fatto($si ? 'Modifiche pubblicate.' : 'Modifiche scartate: resta il testo in linea.');
    }

    private function rispondi(Minisito $m, MinisitoContenuto $c, ?int $a, string $testo): void
    {
        if ($a && $a !== auth()->id()) {
            app(Notifiche::class)->invia([$a], 'documento', $m->nome.': '.$c->titolo, $testo, route('gestione-minisiti.contenuti.modifica', [$m, $c]));
        }
    }

    public function stato(Request $request, Minisito $minisito, MinisitoContenuto $contenuto)
    {
        $this->suo($minisito, $contenuto);
        $this->consenti($minisito->pubblica($request->user()));
        abort_if($contenuto->tipo === 'home', 422);
        $nuovo = $request->validate(['stato' => 'required|in:bozza,pubblicato'])['stato'];
        $prima = $contenuto->stato;
        $contenuto->update(['stato' => $nuovo]);
        if ($prima === 'da_approvare') {
            $this->rispondi($minisito, $contenuto, $contenuto->autore_id, $nuovo === 'pubblicato' ? 'È stato pubblicato.' : 'È tornato in bozza: rivedilo e invialo di nuovo.');
        }

        return $this->fatto($nuovo === 'pubblicato' ? 'Pubblicato.' : 'Ora è una bozza: i visitatori non lo vedono.');
    }

    public function versione(Request $request, Minisito $minisito, MinisitoContenuto $contenuto)
    {
        $this->suo($minisito, $contenuto);
        $this->consenti($minisito->pubblica($request->user()));
        $v = $contenuto->versioni()->findOrFail($request->validate(['versione' => 'required|integer'])['versione']);
        $contenuto->update(['testo' => VersioneTesto::find($v->id)->testo]);

        return $this->fatto('Testo ripristinato.');
    }

    private function eliminabile(User $u, Minisito $m, MinisitoContenuto $c): bool
    {
        return $c->exists && $c->tipo !== 'home' && ($m->pubblica($u) || ($m->redige($u) && $c->autore_id === $u->id && ! $c->pubblicato_il));
    }

    public function elimina(Request $request, Minisito $minisito, MinisitoContenuto $contenuto)
    {
        $this->suo($minisito, $contenuto);
        $this->consenti($this->eliminabile($request->user(), $minisito, $contenuto));
        $contenuto->delete();

        return $this->fatto('Spostato nel cestino.', 'gestione-minisiti.show', $minisito);
    }

    public function ripristina(Request $request, Minisito $minisito, MinisitoContenuto $contenuto)
    {
        $this->suo($minisito, $contenuto);
        $this->consenti($minisito->pubblica($request->user()));
        $contenuto->restore();
        $contenuto->update(['stato' => 'bozza']);

        return $this->fatto('Ripristinato come bozza.', 'gestione-minisiti.contenuti.modifica', [$minisito, $contenuto]);
    }
}
