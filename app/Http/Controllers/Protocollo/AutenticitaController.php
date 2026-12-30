<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Marca;
use App\Models\Protocollo\Verifica;
use App\Services\CopiaConforme;
use App\Services\CopieProtocollate;
use App\Services\FirmeRicevute;
use App\Services\MarcaTemporale;
use App\Services\Protocollo;
use App\Services\Segnatura;
use App\Services\SigilloElettronico;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Throwable;

/** Firme ricevute, copie conformi, marche temporali e sigillo sui file protocollati. */
class AutenticitaController extends Controller
{
    private function apribile(Request $request, Documento $d, bool $cambia = true): void
    {
        $this->consenti($d->registrazione->apre($request->user()));
        abort_if($cambia && $d->registrazione->annullata_il, 422, 'Il protocollo è annullato.');
    }

    public function verifica(Request $request, Documento $documento, FirmeRicevute $firme)
    {
        $this->apribile($request, $documento, false);
        try {
            $v = $firme->controlla($documento);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto("{$documento->nome}: ".mb_strtolower(Verifica::ESITI[$v->esito]).'.');
    }

    /** Il documento dentro la busta .p7m. */
    public function contenuto(Request $request, Documento $documento, FirmeRicevute $firme)
    {
        $this->apribile($request, $documento, false);
        abort_unless(FirmeRicevute::p7m($documento), 404);
        try {
            $f = $firme->contenuto($documento);
        } catch (Throwable) {
            return back()->withErrors('La busta non si apre: il file non è firmato correttamente. Scarica l\'originale.');
        }

        return response($f['contenuto'], 200, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', str_replace(['/', '\\', '%'], '-', $f['nome']), str_replace(['/', '\\', '%'], '-', Str::ascii($f['nome'])))]);
    }

    public function conforme(Request $request, Documento $documento, CopiaConforme $copie, Protocollo $protocollo)
    {
        $this->apribile($request, $documento);
        $d = $request->validate(['originale' => ['required', Rule::in(array_keys(CopiaConforme::ORIGINALI))], 'uso' => 'nullable|string|max:200', 'dove' => 'nullable|string|max:200', 'confrontata' => 'accepted_if:originale,carta'], ['confrontata.accepted_if' => 'Prima confronta la scansione con l\'originale su carta.']);
        try {
            ['file' => $file, 'unita' => $unita] = $copie->crea($documento, $d['originale'], $d['uso'] ?? null, $d['dove'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }
        $nome = ($unita ? 'copia-conforme-' : 'attestazione-').Str::slug(pathinfo($documento->nome, PATHINFO_FILENAME)).'.pdf';
        if ($request->boolean('allega')) {
            $protocollo->aggiungi($documento->registrazione, ['nome' => $nome, 'contenuto' => $file], 'Copia conforme di '.$documento->nome);

            return $this->fatto('Copia conforme aggiunta ai file: vale quando chi la rilascia la firma digitalmente.');
        }

        return CopieProtocollate::risposta($file, $nome);
    }

    public function marca(Request $request, Documento $documento, MarcaTemporale $servizio, Protocollo $protocollo)
    {
        $this->apribile($request, $documento);
        abort_unless(MarcaTemporale::attiva(), 404);
        try {
            $m = $servizio->marca($documento);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }
        $protocollo->annota($documento->registrazione, 'marca temporale', null, "{$documento->nome}: {$m->ora->format('d/m/Y H:i:s')}, {$m->autorita}");

        return $this->fatto('Marca temporale applicata.');
    }

    public function token(Request $request, Marca $marca)
    {
        $o = $marca->oggetto ?? abort(404);
        $o instanceof Documento ? $this->apribile($request, $o, false) : $this->consenti($request->user()->gestisceProtocollo());

        return response()->streamDownload(fn () => print (base64_decode($marca->token)), "marca-temporale-{$marca->id}.tst", ['Content-Type' => 'application/octet-stream']);
    }

    public function sigilla(Request $request, Documento $documento, SigilloElettronico $sigillo, Segnatura $segnatura, Protocollo $protocollo)
    {
        $this->apribile($request, $documento);
        $this->consenti($request->user()->dirigenza());
        abort_unless(SigilloElettronico::attivo() && $documento->pdf(), 404);
        try {
            $file = $sigillo->sigilla($segnatura->timbra($documento) ?? $documento->contenuto());
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }
        $protocollo->aggiungi($documento->registrazione, ['nome' => pathinfo($documento->nome, PATHINFO_FILENAME).'-sigillato.pdf', 'contenuto' => $file], 'Copia con il sigillo elettronico della scuola');

        return $this->fatto('Copia con il sigillo elettronico aggiunta ai file.');
    }
}
