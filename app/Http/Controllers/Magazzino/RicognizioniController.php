<?php

namespace App\Http\Controllers\Magazzino;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Inventario\Ricognizione;
use App\Models\Inventario\Rilievo;
use App\Models\Magazzino\Bene;
use App\Services\CopieProtocollate;
use App\Services\DocumentiInventario;
use App\Services\Inventario;
use App\Services\Protocollo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Ricognizione dei beni, rinnovo degli inventari e passaggio di consegne. */
class RicognizioniController extends Controller
{
    private const TIPO = 'verbale_ricognizione';

    public function __construct(private Inventario $inventario, private Protocollo $protocollo) {}

    public function index()
    {
        return view('magazzino.inventario.ricognizioni', [
            'ricognizioni' => Ricognizione::with('protocolli')->withCount(['rilievi', 'rilievi as controllati' => fn ($q) => $q->whereNotNull('esito')])->orderByDesc('id')->paginate(30),
            'aperta' => Ricognizione::whereNull('chiusa_il')->first(), 'scadenze' => $this->inventario->scadenze(),
        ]);
    }

    private function testata(Request $request, string $tipo): array
    {
        $d = $request->validate(['nomina' => 'nullable|string|max:200', 'commissione' => 'nullable|string|max:1000', 'intervenuti' => 'nullable|array', 'intervenuti.*' => 'nullable|string|max:150', 'cessazione_il' => 'nullable|date|before_or_equal:today', 'note' => 'nullable|string|max:2000']);
        $consegne = $tipo === 'consegne';

        return [
            'nomina' => $d['nomina'] ?? null, 'note' => $d['note'] ?? null,
            'commissione' => $consegne ? null : DiscarichiController::nomi($d['commissione'] ?? ''),
            'intervenuti' => $consegne ? array_intersect_key($d['intervenuti'] ?? [], Ricognizione::INTERVENUTI) : null,
            'cessazione_il' => $consegne && ! empty($d['cessazione_il']) ? Carbon::parse($d['cessazione_il'])->format('Y-m-d') : null,
        ];
    }

    public function store(Request $request)
    {
        $d = $request->validate(['tipo' => ['required', Rule::in(array_keys(Ricognizione::TIPI))], 'dal' => 'required|date|before_or_equal:today']);
        set_time_limit(600);
        $x = $this->inventario->apriRicognizione($d['tipo'], $this->testata($request, $d['tipo']) + ['dal' => Carbon::parse($d['dal'])->format('Y-m-d')]);

        return $this->fatto('Ricognizione aperta: ora controlla i beni.', 'magazzino.inventario.ricognizioni.show', $x);
    }

    private function aperta(Ricognizione $x): void
    {
        abort_if($x->chiusa_il !== null, 403, 'La ricognizione è chiusa.');
    }

    public function update(Request $request, Ricognizione $ricognizione)
    {
        $this->aperta($ricognizione);
        $ricognizione->update($this->testata($request, $ricognizione->tipo));

        return $this->fatto('Salvato.');
    }

    /** La casella accetta il codice letto dalla pistola (indirizzo della scheda), il codice B-…, il numero d'inventario o un nome. */
    private static function cerca($query, string $q)
    {
        return match (true) {
            preg_match('~/magazzino/beni/(\d+)~', $q, $m) === 1 => $query->where('bene_id', (int) $m[1]),
            preg_match('/^B\W?0*(\d{1,9})$/i', $q, $m) === 1 => $query->whereHas('bene', fn ($b) => $b->where('numero', (int) $m[1])),
            preg_match('/^(?:inv\W*)?0*(\d{1,9})$/i', $q, $m) === 1 => $query->whereHas('bene', fn ($b) => $b->where('numero_inventario', (int) $m[1])),
            default => $query->where(fn ($w) => $w->where('descrizione', 'like', "%$q%")->orWhereHas('bene', fn ($b) => $b->where('seriale', 'like', "%$q%"))),
        };
    }

    public function show(Request $request, Ricognizione $ricognizione)
    {
        $x = $ricognizione->load('protocolli');
        $q = trim((string) $request->query('q'));
        $mostra = $request->query('mostra');
        $rilievi = $x->rilievi()->with(['bene.registro', 'aula'])
            ->when($request->integer('aula'), fn ($w, $a) => $w->where('aula_id', $a))
            ->when($mostra === 'da', fn ($w) => $w->whereNull('esito'))->when(isset(Rilievo::ESITI[$mostra]), fn ($w) => $w->where('esito', $mostra))
            ->when($q !== '', fn ($w) => self::cerca($w, $q))->orderBy('id')->paginate(30)->withQueryString();
        $conta = $x->rilievi()->toBase()->selectRaw('esito, count(*) as n')->groupBy('esito')->pluck('n', 'esito');
        $totale = $conta->sum();

        return view('magazzino.inventario.ricognizione', [
            'x' => $x, 'rilievi' => $rilievi, 'conta' => $conta, 'totale' => $totale, 'fatti' => $totale - ($conta[''] ?? 0),
            'aule' => Aula::orderBy('nome')->pluck('nome', 'id'), 'scrive' => ! $x->chiusa_il && $request->user()->tieneInventario(),
            'manca' => $x->chiusa_il ? [] : $this->inventario->mancaAllaRicognizione($x),
            'ritardo' => DocumentiInventario::ritardo($x),
        ]);
    }

    private function suo(Ricognizione $x, Rilievo $r): void
    {
        abort_unless($r->ricognizione_id === $x->id, 404);
        $this->aperta($x);
    }

    public function rileva(Request $request, Ricognizione $ricognizione, Rilievo $rilievo)
    {
        $this->suo($ricognizione, $rilievo);
        $d = $request->validate(['esito' => 'nullable|in:trovato,mancante,inservibile', 'stato' => ['nullable', Rule::in(array_keys(Bene::STATI))], 'aula_id' => ['nullable', Rule::exists(Aula::class, 'id')], 'note' => 'nullable|string|max:300', 'valore_nuovo' => 'nullable|numeric|between:0,999999999']);
        // Un bene trovato e non iscritto resta tale anche quando poi lo si iscrive.
        if ($rilievo->esito === 'non_iscritto' || empty($d['esito'])) {
            unset($d['esito']);
        }
        // Un'aula o uno stato corretti durante il controllo valgono subito anche per la scheda del bene.
        $nuovi = array_filter(array_intersect_key($d, ['stato' => 1, 'aula_id' => 1]), fn ($v, $k) => $v !== null && (string) $v !== (string) $rilievo->$k, ARRAY_FILTER_USE_BOTH);
        DB::transaction(function () use ($rilievo, $d, $nuovi, $request) {
            $rilievo->update($d + ['rilevato_da' => $request->user()->nominativo]);
            if ($nuovi && $rilievo->bene && ! $rilievo->bene->dismesso_il) {
                $rilievo->bene->update($nuovi);
            }
        });

        return back()->withFragment("r{$rilievo->id}");
    }

    public function togli(Ricognizione $ricognizione, Rilievo $rilievo)
    {
        $this->suo($ricognizione, $rilievo);
        abort_unless($rilievo->esito === 'non_iscritto' && ! $rilievo->bene_id, 403);
        $rilievo->delete();

        return $this->fatto('Tolto dall\'elenco.');
    }

    public function trovati(Request $request, Ricognizione $ricognizione)
    {
        $this->aperta($ricognizione);
        $aula = $request->validate(['aula_id' => ['required', Rule::exists(Aula::class, 'id')]], ['aula_id.required' => 'Scegli prima l\'aula.'])['aula_id'];
        $n = $ricognizione->rilievi()->whereNull('esito')->where('aula_id', $aula)->update(['esito' => 'trovato', 'rilevato_da' => $request->user()->nominativo]);

        return $this->fatto($n === 1 ? 'Un bene segnato come trovato.' : "$n beni segnati come trovati.");
    }

    public function nonIscritto(Request $request, Ricognizione $ricognizione)
    {
        $this->aperta($ricognizione);
        $d = $request->validate(['descrizione' => 'required|string|max:300', 'aula_id' => ['nullable', Rule::exists(Aula::class, 'id')], 'stato' => ['nullable', Rule::in(array_keys(Bene::STATI))], 'note' => 'nullable|string|max:300']);
        $ricognizione->rilievi()->create($d + ['esito' => 'non_iscritto', 'rilevato_da' => $request->user()->nominativo]);

        return $this->fatto('Aggiunto fra i beni trovati e non iscritti.');
    }

    /** Solo per il rinnovo: propone il valore dopo l'ammortamento dove non è ancora scritto. */
    public function calcola(Ricognizione $ricognizione)
    {
        $this->aperta($ricognizione);
        abort_unless($ricognizione->tipo === 'rinnovo', 404);
        set_time_limit(600);
        [$fatti, $senza] = [0, 0];
        $ricognizione->rilievi()->with('bene.registro')->whereNotNull('bene_id')->whereNull('valore_nuovo')->where(fn ($q) => $q->whereNull('esito')->orWhereIn('esito', ['trovato', 'non_iscritto']))
            ->chunkById(500, function ($gruppo) use (&$fatti, &$senza, $ricognizione) {
                foreach ($gruppo as $r) {
                    if ($r->bene->registro?->concedente) {
                        continue;
                    }
                    $v = Inventario::valoreAmmortizzato($r->bene, $ricognizione->dal);
                    $v === null ? $senza++ : $fatti++;
                    if ($v !== null) {
                        $r->update(['valore_nuovo' => $v]);
                    }
                }
            });

        return $this->fatto(($fatti === 1 ? 'Un valore calcolato.' : "$fatti valori calcolati.").($senza ? " Per $senza beni manca la percentuale della categoria (vedi Impostazioni) o la data: scrivi il valore a mano." : ''));
    }

    public function aggiungiNuovi(Ricognizione $ricognizione)
    {
        $this->aperta($ricognizione);
        $n = $this->inventario->aggiungiNuovi($ricognizione);

        return $this->fatto($n === 1 ? 'Aggiunto un bene.' : "Aggiunti $n beni.");
    }

    public function chiudi(Request $request, Ricognizione $ricognizione)
    {
        $rinnovo = $ricognizione->tipo === 'rinnovo';
        $d = $request->validate(['data' => 'required|date', 'conferma' => 'accepted'] + ($rinnovo ? ['conferma_numeri' => 'accepted'] : []),
            ['conferma.accepted' => 'Spunta la conferma prima di chiudere.', 'conferma_numeri.accepted' => 'Per il rinnovo spunta anche la conferma sui numeri che cambiano.']);
        set_time_limit(600);
        $this->inventario->chiudiRicognizione($ricognizione, Carbon::parse($d['data'])->format('Y-m-d'));
        $protocollo = modulo('protocollo') ? ($this->protocollo->evento(self::TIPO, $ricognizione->fresh()) ? ' Verbale protocollato.' : ' Il verbale non è protocollato: lo trovi tra i documenti da protocollare.') : '';

        return $this->fatto(($rinnovo ? 'Inventari rinnovati: ristampa le etichette, perché i numeri sono cambiati.' : 'Ricognizione chiusa.').$protocollo);
    }

    public function protocolla(Ricognizione $ricognizione)
    {
        abort_unless(modulo('protocollo') && $ricognizione->chiusa_il, 404);

        return $this->fatto($this->protocollo->evento(self::TIPO, $ricognizione, '', false, 'automatico') ? 'Verbale protocollato.' : 'Il protocollo non è riuscito: lo trovi tra i documenti da protocollare.');
    }

    public function verbale(Ricognizione $ricognizione, CopieProtocollate $copie)
    {
        $nome = "verbale-ricognizione-{$ricognizione->id}.pdf";
        if ($ricognizione->chiusa_il && ($file = $copie->file($this->protocollo->trova(self::TIPO, $ricognizione))) !== null) {
            return CopieProtocollate::risposta($file, $nome);
        }

        return response(DocumentiInventario::verbaleRicognizione($ricognizione), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"$nome\""]);
    }
}
