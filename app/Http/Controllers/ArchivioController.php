<?php

namespace App\Http\Controllers;

use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\LogAttivita;
use App\Models\RegistroArchiviato;
use App\Services\ArchivioRegistri;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ArchivioController extends Controller
{
    public function __construct(private ArchivioRegistri $archivio) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $anni = AnnoScolastico::where(fn ($q) => $q->where('corrente', true)->orWhere('fine', '<', today()->format('Y-m-d'))->orWhereNotNull('attivato_il'))->orderByDesc('inizio')->get();
        // Si parte dall'ultimo anno che ha qualcosa in archivio.
        $pieno = RegistroArchiviato::visibiliA($u)->max('anno_scolastico_id');
        $anno = $anni->firstWhere('id', $request->integer('anno')) ?? $anni->firstWhere('id', $pieno) ?? $anni->first();
        $visibili = fn () => RegistroArchiviato::visibiliA($u)->where('anno_scolastico_id', $anno?->id);
        $classi = Classe::where('anno_scolastico_id', $anno?->id)->whereIn('id', $visibili()->select('classe_id'))->orderBy('ordine')->orderBy('anno')->orderBy('sezione')->get();
        $filtrato = $request->filled('classe') || $request->filled('tipo') || $request->filled('q');

        return view('archivio.index', [
            'anni' => $anni, 'anno' => $anno, 'classi' => $classi, 'filtrato' => $filtrato,
            'numeri' => $visibili()->toBase()->selectRaw('classe_id, tipo, count(*) as n')->groupBy('classe_id', 'tipo')->get()->groupBy('classe_id'),
            'registri' => $filtrato || ! $u->gestione() ? $visibili()->when($request->integer('classe'), fn ($q, $c) => $q->where('classe_id', $c))->when($request->query('tipo'), fn ($q, $t) => $q->where('tipo', $t))
                ->when($request->query('q'), fn ($q, $t) => $q->where('titolo', 'like', '%'.$t.'%'))->orderBy('titolo')->paginate(50)->withQueryString() : null,
            'mancanti' => $u->dirigenza() && $anno ? $this->archivio->mancanti($anno)->count() : 0,
            'fatti' => $u->dirigenza() ? $visibili()->count() : 0,
        ]);
    }

    /** Crea i documenti mancanti un po' alla volta: la pagina richiama finché non sono finiti. */
    public function crea(Request $request, AnnoScolastico $anno)
    {
        abort_unless($anno->corrente || $anno->attivato_il || $anno->fine->isPast(), 404);
        set_time_limit(120);
        $restano = $this->archivio->avanza($anno, 5, $request->user()->id);
        if ($request->expectsJson()) {
            return response()->json(['restano' => $restano]);
        }

        return $this->fatto($restano ? "Documenti ancora da creare: $restano." : 'L\'archivio è completo.', 'archivio.index', ['anno' => $anno->id]);
    }

    /** Dopo una correzione, rifà i documenti di una classe: quelli vecchi si tolgono solo quando i nuovi sono salvati. */
    public function rifai(Request $request, AnnoScolastico $anno, Classe $classe)
    {
        abort_unless($classe->anno_scolastico_id === $anno->id, 404);
        set_time_limit(180);
        foreach ($this->archivio->previsti($anno, $classe) as $voce) {
            $this->archivio->crea($anno, $voce, $request->user()->id);
        }

        return $this->fatto("Documenti della {$classe->nome} aggiornati.", 'archivio.index', ['anno' => $anno->id, 'classe' => $classe->id]);
    }

    public function scarica(Request $request, RegistroArchiviato $registro)
    {
        $u = $request->user();
        $this->consenti(RegistroArchiviato::visibiliA($u)->whereKey($registro->id)->exists());
        if ($registro->alunno_id && ! $u->famiglia()) {
            LogAttivita::scrivi('lettura', $registro, ['titolo' => $registro->titolo]);
        }

        return response($this->archivio->leggi($registro), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.ArchivioRegistri::nomeFile($registro).'"']);
    }

    public function zip(Request $request, AnnoScolastico $anno, Classe $classe)
    {
        $registri = RegistroArchiviato::visibiliA($request->user())->where(['anno_scolastico_id' => $anno->id, 'classe_id' => $classe->id])->orderBy('tipo')->orderBy('titolo')->get();
        abort_if($registri->isEmpty(), 404);
        LogAttivita::scrivi('esportazione', null, ['archivio' => "{$classe->nome} {$anno->nome}", 'documenti' => $registri->count()]);
        $file = tempnam(sys_get_temp_dir(), 'archivio');
        $this->archivio->zip($registri, $file);

        return response()->download($file, 'archivio-'.Str::slug("{$anno->nome} {$classe->anno}{$classe->sezione}").'.zip')->deleteFileAfterSend();
    }
}
