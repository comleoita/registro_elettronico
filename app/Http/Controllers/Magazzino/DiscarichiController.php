<?php

namespace App\Http\Controllers\Magazzino;

use App\Http\Controllers\Controller;
use App\Models\Allegato;
use App\Models\Inventario\Discarico;
use App\Models\Inventario\Registro;
use App\Models\Inventario\Ricognizione;
use App\Models\Magazzino\Bene;
use App\Services\CopieProtocollate;
use App\Services\DocumentiInventario;
use App\Services\Inventario;
use App\Services\Protocollo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Provvedimenti di discarico: la bozza la prepara chi tiene l'inventario, li emette il dirigente. */
class DiscarichiController extends Controller
{
    private const TIPO = 'discarico_inventario';

    private const VENDITA = ['vendita', 'gratuita', 'trattativa'];

    public function __construct(private Inventario $inventario, private Protocollo $protocollo) {}

    /** Parti che servono alla causa: la pagina mostra solo queste. @return array<string, bool> */
    public static function parti(string $causa): array
    {
        $vendita = in_array($causa, self::VENDITA, true);

        return [
            'responsabilita' => $causa !== 'restituzione', 'denuncia' => $causa === 'furto', 'relazione' => in_array($causa, ['furto', 'forza_maggiore'], true),
            'commissione' => $vendita || in_array($causa, ['inservibile', 'ente'], true), 'stima' => $vendita || $causa === 'ente',
            'avviso' => $vendita, 'offerte' => in_array($causa, ['vendita', 'trattativa'], true), 'deserta' => in_array($causa, ['gratuita', 'trattativa'], true),
            'destinatario' => $vendita || in_array($causa, ['ente', 'restituzione'], true), 'prezzo' => in_array($causa, ['vendita', 'trattativa'], true),
        ];
    }

    public function index()
    {
        return view('magazzino.inventario.discarichi', ['discarichi' => Discarico::with('protocolli')->withCount('righe')->orderByDesc('id')->paginate(30)]);
    }

    public function nuovo(Request $request)
    {
        $ids = array_filter(array_map('intval', (array) ($request->old('beni') ?? $request->query('beni', []))));
        if ($x = Ricognizione::find($request->integer('ricognizione'))) {
            $ids = array_merge($ids, $x->rilievi()->whereIn('esito', ['mancante', 'inservibile'])->whereNotNull('bene_id')->pluck('bene_id')->all());
        }
        $inventariati = fn () => Bene::with(['registro', 'aula'])->whereNotNull('registro_id')->whereNull('dismesso_il')->orderBy('registro_id')->orderBy('numero_inventario');
        $scelti = $ids ? $inventariati()->whereIn('id', $ids)->get() : collect();
        $q = trim((string) $request->query('q'));
        $registro = $request->integer('registro');
        $altri = $ids && $q === '' && ! $registro ? collect() : $inventariati()->whereNotIn('id', $scelti->pluck('id'))
            ->when($registro, fn ($w) => $w->where('registro_id', $registro))
            ->when(ctype_digit($q), fn ($w) => $w->where('numero_inventario', (int) $q), fn ($w) => $w->cerca($q))->limit(101)->get();

        return view('magazzino.inventario.discarico-nuovo', ['scelti' => $scelti, 'altri' => $altri, 'registri' => Registro::aperti()->get()->mapWithKeys(fn ($r) => [$r->id => $r->nome])]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['beni' => 'required|array|max:1000', 'beni.*' => 'integer', 'causa' => ['required', Rule::in(array_keys(Discarico::CAUSE))]], ['beni.required' => 'Scegli almeno un bene.']);
        $x = $this->inventario->preparaDiscarico(Bene::whereIn('id', $d['beni'])->get(), $d['causa']);

        return $this->fatto('Bozza pronta: compila i dati che servono.', 'magazzino.inventario.discarichi.show', $x);
    }

    public function show(Request $request, Discarico $discarico)
    {
        $discarico->load(['righe.bene.registro', 'allegati', 'protocolli']);

        return view('magazzino.inventario.discarico', [
            'd' => $discarico, 'parti' => self::parti($discarico->causa), 'scrive' => ! $discarico->emesso() && $request->user()->tieneInventario(),
            'manca' => $discarico->emesso() ? [] : $this->inventario->mancaAlDiscarico($discarico),
        ]);
    }

    private function bozza(Discarico $d): void
    {
        abort_if($d->emesso(), 403, 'Il provvedimento è già stato emesso.');
    }

    public function update(Request $request, Discarico $discarico)
    {
        $this->bozza($discarico);
        $d = $request->validate([
            'motivazione' => 'nullable|string|max:5000', 'responsabilita' => 'nullable|in:esclusa,reintegro', 'responsabilita_testo' => 'nullable|string|max:5000', 'relazione_dsga' => 'nullable|string|max:10000',
            'commissione' => 'nullable|string|max:1000', 'verbale_commissione' => 'nullable|string|max:10000', 'verbale_il' => 'nullable|date|before_or_equal:today', 'denuncia' => 'nullable|string|max:200',
            'avviso_il' => 'nullable|date|before_or_equal:today', 'offerte_entro' => 'nullable|date|after_or_equal:avviso_il', 'offerte' => 'nullable|array|max:30', 'offerte.*.offerente' => 'nullable|string|max:150', 'offerte.*.importo' => 'nullable|numeric|between:0,999999999',
            'gara_deserta' => 'nullable|boolean', 'destinatario' => 'nullable|string|max:200', 'corrispettivo' => 'nullable|numeric|between:0,999999999', 'versamento' => 'nullable|string|max:200',
            'stime' => 'nullable|array', 'stime.*' => 'nullable|numeric|between:0,999999999',
        ], ['offerte_entro.after_or_equal' => 'Il termine per le offerte non può essere prima dell\'avviso.']);
        $p = self::parti($discarico->causa);
        $se = fn (bool $serve, string $k) => $serve ? ($d[$k] ?? null) : null;
        $offerte = array_values(array_filter($d['offerte'] ?? [], fn ($o) => trim((string) ($o['offerente'] ?? '')) !== '' && ($o['importo'] ?? null) !== null));

        DB::transaction(function () use ($discarico, $d, $p, $se, $offerte) {
            $discarico->update([
                'motivazione' => $d['motivazione'] ?? null, 'responsabilita' => $se($p['responsabilita'], 'responsabilita'), 'responsabilita_testo' => $se($p['responsabilita'], 'responsabilita_testo'),
                'denuncia' => $se($p['denuncia'], 'denuncia'), 'relazione_dsga' => $se($p['relazione'], 'relazione_dsga'),
                'commissione' => $p['commissione'] ? self::nomi($d['commissione'] ?? '') : null, 'verbale_commissione' => $se($p['commissione'], 'verbale_commissione'), 'verbale_il' => $se($p['commissione'], 'verbale_il'),
                'avviso_il' => $se($p['avviso'], 'avviso_il'), 'offerte_entro' => $se($p['avviso'], 'offerte_entro'), 'offerte' => $p['offerte'] && $offerte ? $offerte : null,
                'gara_deserta' => $p['deserta'] && ! empty($d['gara_deserta']), 'destinatario' => $se($p['destinatario'], 'destinatario'), 'corrispettivo' => $se($p['prezzo'], 'corrispettivo'), 'versamento' => $se($p['prezzo'], 'versamento'),
            ]);
            if ($p['stima']) {
                foreach ($discarico->righe as $r) {
                    $r->update(['valore_stimato' => $d['stime'][$r->id] ?? null]);
                }
            }
        });

        return $this->fatto('Salvato.');
    }

    /** Un nome per riga. @return list<string> */
    public static function nomi(?string $testo): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $testo)), fn ($n) => $n !== ''));
    }

    public function destroy(Discarico $discarico)
    {
        $this->bozza($discarico);
        $this->eliminaAllegati($discarico);
        $discarico->delete();

        return $this->fatto('Bozza eliminata: i beni restano in inventario.', 'magazzino.inventario.discarichi.index');
    }

    public function allegati(Request $request, Discarico $discarico)
    {
        $this->bozza($discarico);
        $request->validate(['allegati' => 'required|array|max:10', 'allegati.*' => self::REGOLE_FILE], ['allegati.required' => 'Scegli un file.']);
        $this->allega($request, $discarico);

        return $this->fatto('Allegato caricato.');
    }

    public function eliminaAllegato(Discarico $discarico, Allegato $allegato)
    {
        $this->bozza($discarico);
        abort_unless($discarico->allegati()->whereKey($allegato->id)->exists(), 404);
        Storage::delete($allegato->percorso);
        $allegato->delete();

        return $this->fatto('Allegato tolto.');
    }

    public function emetti(Request $request, Discarico $discarico)
    {
        $d = $request->validate(['numero' => 'required|string|max:30', 'data' => 'required|date', 'conferma' => 'accepted'], ['conferma.accepted' => 'Spunta la conferma prima di emettere.']);
        $this->inventario->emettiDiscarico($discarico, $d['numero'], Carbon::parse($d['data'])->format('Y-m-d'), $request->user());

        return $this->fatto('Provvedimento emesso: i beni sono usciti dall\'inventario.'.$this->numera($discarico->fresh()));
    }

    private function numera(Discarico $d): string
    {
        if (! modulo('protocollo')) {
            return '';
        }

        return $this->protocollo->evento(self::TIPO, $d) ? ' Protocollato.' : ' Il provvedimento non è protocollato: lo trovi tra i documenti da protocollare.';
    }

    public function protocolla(Discarico $discarico)
    {
        abort_unless(modulo('protocollo') && $discarico->emesso(), 404);

        return $this->fatto($this->protocollo->evento(self::TIPO, $discarico, '', false, 'automatico') ? 'Protocollato.' : 'Il protocollo non è riuscito: lo trovi tra i documenti da protocollare.');
    }

    public function pdf(Discarico $discarico, string $tipo, CopieProtocollate $copie)
    {
        abort_if($tipo === 'relazione' && ! $discarico->relazione_dsga, 404);
        abort_if($tipo === 'verbale' && ! $discarico->commissione, 404);
        abort_if($tipo === 'avviso' && ! in_array($discarico->causa, self::VENDITA, true), 404);
        $nome = "$tipo-discarico-{$discarico->id}.pdf";
        if ($tipo === 'provvedimento' && $discarico->emesso() && ($file = $copie->file($this->protocollo->trova(self::TIPO, $discarico))) !== null) {
            return CopieProtocollate::risposta($file, $nome);
        }

        return Pdf::loadView("pdf.inventario.$tipo", DocumentiInventario::discarico($discarico))->setPaper('a4')->download($nome);
    }
}
