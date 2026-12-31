<?php

namespace App\Http\Controllers\Minisiti;

use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Services\Minisiti;
use App\Support\Contrasto;
use App\Support\TestoFormattato;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Creazione, aspetto, menu, indirizzo e pubblicazione dei minisiti. */
class GestioneController extends BaseController
{
    public function __construct(private Minisiti $minisiti) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $web = $u->gestisceSito();
        $this->consenti($web || $u->minisitiAffidati()->isNotEmpty());
        $elenco = Minisito::query()->when(! $web, fn ($q) => $q->whereIn('id', $u->minisitiAffidati()->keys()))->withCount(['persone', 'contenuti as attesa' => fn ($q) => $q->inAttesa()])->orderBy('nome')->get();
        if (! $web && $elenco->count() === 1) {
            return redirect()->route('gestione-minisiti.show', $elenco[0]);
        }

        return view('minisiti.gestione.index', ['minisiti' => $elenco, 'web' => $web, 'eliminati' => $web ? Minisito::onlyTrashed()->orderBy('nome')->get() : collect()]);
    }

    public function crea(Request $request)
    {
        $m = Minisito::create($request->validate(['nome' => 'required|string|max:120', 'tema' => ['sometimes', Rule::in(array_keys(Minisito::TEMI))], 'descrizione' => 'nullable|string|max:400']) + ['autore_id' => $request->user()->id]);
        $this->minisiti->assegnaIndirizzi($m);

        return $this->fatto('Minisito creato, ancora in bozza: scegli aspetto e persone, poi pubblicalo.', 'gestione-minisiti.show', $m);
    }

    public function stato(Request $request, Minisito $minisito)
    {
        $this->amministra($request, $minisito);
        $minisito->update(['stato' => $request->validate(['stato' => 'required|in:bozza,pubblicato'])['stato']]);

        return $this->fatto(match (true) {
            $minisito->sospeso => 'Salvato, ma il minisito resta sospeso da chi gestisce il sito della scuola.',
            $minisito->stato === 'pubblicato' => 'Il minisito è in linea.', default => 'Il minisito non è più in linea.',
        });
    }

    public function sospendi(Request $request, Minisito $minisito)
    {
        $minisito->update(['sospeso' => $request->boolean('sospeso')]);

        return $this->fatto($minisito->sospeso ? 'Minisito sospeso: nessuno può rimetterlo in linea finché non togli la sospensione.' : 'Sospensione tolta.');
    }

    public function elimina(Minisito $minisito)
    {
        $minisito->delete();

        return $this->fatto('Minisito spostato fra quelli eliminati: puoi ripristinarlo.', 'gestione-minisiti.index');
    }

    public function ripristina(Minisito $minisito)
    {
        $minisito->restore();
        $minisito->update(['stato' => 'bozza']);

        return $this->fatto('Minisito ripristinato in bozza.', 'gestione-minisiti.show', $minisito);
    }

    // --- Aspetto e piè di pagina

    public function aspetto(Request $request, Minisito $minisito)
    {
        $this->amministra($request, $minisito);

        return view('minisiti.gestione.aspetto', ['m' => $minisito, 'destinazioni' => $this->destinazioni($minisito)]);
    }

    public function salvaAspetto(Request $request, Minisito $minisito)
    {
        $this->amministra($request, $minisito);
        $regole = ['nome' => 'required|string|max:120', 'descrizione' => 'nullable|string|max:400', 'tema' => ['sometimes', Rule::in(array_keys(Minisito::TEMI))], 'rubriche' => 'nullable|array|max:'.Minisito::MASSIMO_RUBRICHE, 'rubriche.*.id' => 'nullable|integer|min:1', 'rubriche.*.nome' => 'nullable|string|max:'.Minisito::NOME_RUBRICA, 'sopra' => 'nullable|string|max:120', 'motto' => 'nullable|string|max:200', 'testo_piede' => 'nullable|string|max:5000', 'colonne' => 'nullable|array|max:3', 'colonne.*.titolo' => 'nullable|string|max:60', 'logo_id' => ['nullable', File::esiste($minisito)], 'copertina_id' => ['nullable', File::esiste($minisito)]];
        foreach (array_keys(Minisito::COLORI) as $k) {
            $regole["colori.$k"] = ['required', 'regex:/^#[0-9a-f]{6}$/i'];
        }
        $d = $request->validate($regole, ['colori.*.regex' => 'Scegli il colore dalla tavolozza.']);
        $colonne = [];
        foreach (array_keys($d['colonne'] ?? []) as $n) {
            $voci = $this->righe($request, $minisito, 'colonne.'.(int) $n.'.voci', 8);
            if ($voci) {
                $colonne[] = ['titolo' => $d['colonne'][$n]['titolo'] ?? 'Collegamenti', 'voci' => $voci];
            }
        }
        $scelto = strtolower($d['colori']['principale']);
        $d['colori'] = array_map('strtolower', $d['colori']);
        $d['colori']['principale'] = Contrasto::suBianco($scelto);
        $minisito->update((($d['tema'] ?? $minisito->tema) === 'giornalino' && $request->has('rubriche') ? ['rubriche' => $this->rubriche($minisito, (array) $request->input('rubriche'))] : []) + [
            'tema' => $d['tema'] ?? $minisito->tema, 'barra_scuola' => $request->boolean('barra_scuola'),
            'nome' => $d['nome'], 'descrizione' => $d['descrizione'] ?? null, 'logo_id' => $d['logo_id'] ?? null, 'copertina_id' => $d['copertina_id'] ?? null, 'colori' => $d['colori'],
            'testata' => array_filter(['sopra' => $d['sopra'] ?? null, 'motto' => $d['motto'] ?? null, 'pulsanti' => $this->righe($request, $minisito, 'pulsanti', 2)]),
            'piede' => array_filter(['testo' => TestoFormattato::pulisci($d['testo_piede'] ?? null, true), 'colonne' => $colonne]),
        ]);

        return $this->fatto('Aspetto aggiornato.'.($d['colori']['principale'] !== $scelto ? ' Il colore principale era troppo chiaro per i collegamenti: lo abbiamo scurito perché si leggano.' : ''));
    }

    /**
     * Le rubriche tengono il loro numero anche quando cambiano nome, così gli articoli restano al loro posto.
     *
     * @return list<array{id: int, nome: string}>
     */
    private function rubriche(Minisito $m, array $righe): array
    {
        $note = array_column($m->rubriche ?? [], 'id');
        $prossimo = max([0, ...$note, (int) $m->contenuti()->withTrashed()->max('rubrica_id')]) + 1;
        $x = [];
        foreach ($righe as $r) {
            $nome = trim((string) ($r['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $slug = Str::slug($nome);
            if ($slug === '' || isset($x[$slug])) {
                throw ValidationException::withMessages(['rubriche' => $slug === '' ? "Il nome \"$nome\" deve contenere almeno una lettera." : "La rubrica \"$nome\" c'è già."]);
            }
            $id = (int) ($r['id'] ?? 0);
            $libero = in_array($id, $note, true) && ! in_array($id, array_column($x, 'id'), true);
            $x[$slug] = ['id' => $libero ? $id : $prossimo++, 'nome' => $nome];
        }

        return array_values($x);
    }

    // --- Menu

    public function menu(Request $request, Minisito $minisito)
    {
        $this->amministra($request, $minisito);

        return view('minisiti.gestione.menu', ['m' => $minisito, 'destinazioni' => $this->destinazioni($minisito)]);
    }

    public function salvaMenu(Request $request, Minisito $minisito)
    {
        $this->amministra($request, $minisito);
        $righe = [];
        // La spunta "sottovoce" si legge a parte: vale solo sotto una voce principale.
        $sotto = array_values(array_map(fn ($r) => ! empty($r['sotto']), array_filter((array) $request->input('menu', []), fn ($r) => is_array($r) && trim((string) ($r['nome'] ?? '')) !== '')));
        foreach ($this->righe($request, $minisito, 'menu', 30) as $n => $r) {
            $righe[] = $r + ($n > 0 && $sotto[$n] ? ['sotto' => true] : []);
        }
        $minisito->update(['menu' => $righe ?: null]);

        return $this->fatto($righe ? 'Menu aggiornato.' : 'Il menu torna automatico.');
    }

    // --- Indirizzo: solo chi gestisce il sito della scuola

    public function indirizzo(Minisito $minisito)
    {
        return view('minisiti.gestione.indirizzo', ['m' => $minisito, 'principale' => Minisiti::hostPrincipale(), 'proposto' => Minisiti::proposto($minisito)]);
    }

    public function salvaIndirizzo(Request $request, Minisito $minisito)
    {
        $request->merge(['dominio' => $this->dominio($request->input('dominio'))]);
        $d = $request->validate([
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('minisiti', 'slug')->ignore($minisito->id)],
            'dominio' => ['nullable', 'string', 'max:190', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', 'not_regex:/\.(localhost|local|internal|lan|home|arpa)$/', Rule::notIn([Minisiti::hostPrincipale(), strtolower($request->getHost()), ...config('sito.host')]), Rule::unique('minisiti', 'dominio')->ignore($minisito->id)],
        ], [
            'slug.regex' => 'Usa solo lettere minuscole, numeri e trattini.', 'slug.unique' => 'Questo indirizzo è già di un altro minisito.', 'dominio.regex' => 'Scrivi solo il dominio, per esempio erasmus.scuola.edu.it.',
            'dominio.not_regex' => 'Serve un dominio raggiungibile da Internet.', 'dominio.not_in' => 'Questo è l\'indirizzo del registro: scegline un altro.', 'dominio.unique' => 'Questo dominio è già di un altro minisito.',
        ]);
        $minisito->fill($d);
        if ($minisito->isDirty('dominio')) {
            $minisito->fill(['dominio_verificato_il' => null, 'dominio_principale' => false]);
        }
        $minisito->save();

        return $this->fatto('Indirizzo salvato.');
    }

    /** Accetta anche un indirizzo intero o un dominio con lettere accentate. */
    private function dominio(mixed $x): ?string
    {
        $x = is_string($x) ? preg_replace('#^https?://|/.*$#', '', mb_strtolower(trim($x))) : '';
        $x = rtrim($x, '.');

        return $x === '' ? null : ((function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $x) ? idn_to_ascii($x) : $x) ?: $x);
    }

    public function verifica(Minisito $minisito)
    {
        abort_unless((bool) $minisito->dominio, 422);
        [$bene, $messaggio] = $this->minisiti->verifica($minisito->dominio);
        $minisito->update($bene ? ['dominio_verificato_il' => now()] : ['dominio_verificato_il' => null, 'dominio_principale' => false]);

        return $bene ? $this->fatto($messaggio) : back()->withErrors($messaggio);
    }

    public function principale(Request $request, Minisito $minisito)
    {
        $si = $request->boolean('principale');
        abort_if($si && ! $minisito->dominio_verificato_il, 422, 'Prima verifica il dominio.');
        $minisito->update(['dominio_principale' => $si]);

        return $this->fatto($si ? 'I visitatori vanno ora su '.$minisito->dominio.'.' : 'I visitatori restano su /minisiti/'.$minisito->slug.'.');
    }
}
