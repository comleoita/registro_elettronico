<?php

namespace FirmaTessera\Http;

use FirmaTessera\Contratti\Firmatario;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\FirmeDigitali;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Pagine per chi firma: ognuno vede e tocca solo le proprie firme. */
class PagineController
{
    public function __construct(private FirmeDigitali $firme) {}

    public function elenco(Request $request): View
    {
        return view('firma-tessera::elenco', [
            'daFirmare' => $this->mie($request)->daFirmare()->oldest('id')->get(),
            'firmate' => $this->mie($request)->where('stato', 'firmata')->latest('firmata_il')->latest('id')->paginate(20),
            'fiscale' => $this->persona($request)->codiceFiscaleFirma(),
        ]);
    }

    /** Prepara il collegamento per il programma installato sul computer. */
    public function computer(Request $request): View
    {
        $id = $request->validate(['firme' => 'required|array|max:200', 'firme.*' => 'integer'], ['firme.required' => 'Scegli almeno un documento.'])['firme'];
        $firme = $this->mie($request)->daFirmare()->whereKey($id)->get();
        abort_if($firme->isEmpty(), 409, 'Questi documenti non sono più da firmare.');

        return view('firma-tessera::computer', [
            'collegamento' => $this->firme->collegamento($this->persona($request), $firme),
            'quanti' => $firme->count(),
            'stato' => route('firma-tessera.stato', ['firme' => $firme->pluck('id')->implode(',')]),
        ]);
    }

    /** @return array{mancano: int} */
    public function stato(Request $request): array
    {
        $id = array_slice(array_map(intval(...), explode(',', (string) $request->query('firme'))), 0, 200);

        return ['mancano' => $this->mie($request)->daFirmare()->whereKey($id)->count()];
    }

    /** Il file da firmare con le firme già fatte, oppure quello firmato. */
    public function file(Request $request, int $id): Response
    {
        $f = $this->mie($request)->whereIn('stato', ['da_firmare', 'firmata'])->findOrFail($id);
        [$file, $nome] = $f->stato === 'firmata' ? [$f->contenuto(), $f->nome] : [$f->documento->contenuto(), $f->documento->nomeAttuale()];
        $pdf = str_starts_with($file, '%PDF');

        return response($file, 200, [
            // Solo i PDF si aprono nel browser: gli altri file potrebbero contenere codice.
            'Content-Type' => $pdf ? 'application/pdf' : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($pdf ? 'inline' : 'attachment', str_replace(['/', '\\'], '-', $nome), str_replace(['/', '\\', '%'], '-', Str::ascii($nome)) ?: 'documento'),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Documento firmato con un altro programma o con la firma remota. */
    public function carica(Request $request, int $id): RedirectResponse
    {
        $f = $this->mie($request)->findOrFail($id);
        $request->validate(['file' => 'required|file|max:'.config('firma-tessera.dimensione_massima')]);
        try {
            $this->firme->accetta($f, $request->file('file')->getContent());
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('firma-tessera.elenco')->with('firma-tessera', 'Firma controllata: il documento è firmato.');
    }

    public function rifiuta(Request $request, int $id): RedirectResponse
    {
        $f = $this->mie($request)->findOrFail($id);
        $motivo = $request->validate(['motivo' => 'required|string|max:300'])['motivo'];
        try {
            $this->firme->rifiuta($f, $motivo);
        } catch (RuntimeException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return redirect()->route('firma-tessera.elenco')->with('firma-tessera', 'Firma rifiutata.');
    }

    public function programma(): BinaryFileResponse
    {
        $file = config('firma-tessera.programma.file') ?? __DIR__.'/../../resources/programma/FirmaTessera.exe';

        return response()->download($file);
    }

    private function persona(Request $request): Firmatario
    {
        $p = $request->user();
        abort_unless($p instanceof Firmatario && $p->puoFirmare(), 403, 'Questo account non può firmare documenti.');

        return $p;
    }

    private function mie(Request $request): Builder
    {
        return Firma::with('documento')->di($this->persona($request));
    }
}
