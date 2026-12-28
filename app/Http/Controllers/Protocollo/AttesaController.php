<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\LogAttivita;
use App\Models\Protocollo\Attesa;
use App\Services\ArchivioProtocollo;
use App\Services\DocumentiProtocollo;
use App\Services\PostaProtocollo;
use App\Services\Protocollo;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

/** Documenti da protocollare: posta caricata a mano, proposte del registro e protocolli automatici non riusciti. */
class AttesaController extends Controller
{
    public function carica(Request $request, PostaProtocollo $posta)
    {
        $file = $request->validate(['posta' => 'required|array|max:30', 'posta.*' => RegistrazioneController::FILE], ['posta.required' => 'Scegli almeno un file.'], ['posta.*' => 'file'])['posta'];
        $gia = 0;
        foreach ($file as $f) {
            $a = $posta->carica($f);
            $gia += $a->wasRecentlyCreated ? 0 : 1;
        }
        $n = count($file) - $gia;

        return $this->fatto(($n === 1 ? '1 documento aggiunto' : "$n documenti aggiunti").' a quelli da protocollare.'.($gia ? ' '.($gia === 1 ? 'Uno era già stato caricato.' : "$gia erano già stati caricati.") : ''), 'protocollo.index');
    }

    /** Protocolla subito i documenti scelti con i dati previsti; la posta va completata uno per uno. */
    public function insieme(Request $request, Protocollo $protocollo)
    {
        $ids = $request->validate(['attese' => 'required|array|max:100', 'attese.*' => 'integer'], ['attese.required' => 'Scegli almeno un documento.'])['attese'];
        $fatti = 0;
        $errori = [];
        foreach (Attesa::aperte()->whereIn('id', $ids)->whereNotNull('origine_type')->orderBy('id')->get() as $a) {
            $protocollo->tenta($a) ? $fatti++ : $errori[] = ($a->vede($request->user()) ? $a->oggetto : 'Documento riservato').': '.$a->errore;
        }
        $risposta = $this->fatto($fatti === 1 ? '1 documento protocollato.' : "$fatti documenti protocollati.", 'protocollo.index');

        return $errori ? $risposta->withErrors(array_slice($errori, 0, 5)) : $risposta;
    }

    /** Protocolla un documento già presente nel registro, dal pulsante sulla sua pagina. */
    public function documento(Request $request, string $tipo, int $id, Protocollo $protocollo, DocumentiProtocollo $tipi)
    {
        abort_unless(config("protocollo.tipi.$tipo"), 404);
        // Solo un documento già definitivo può avere un numero.
        $m = $tipi->esistenti($tipo)->findOrFail($id);
        $fase = (string) $request->input('fase', '');
        abort_unless(in_array($fase, $tipi->fasi($tipo, $m), true), 404);
        try {
            $a = $protocollo->proponi($tipo, $m, $fase);
            if (in_array($a->stato, ['scartata', 'annullata'], true)) {
                $a->update(['stato' => 'attesa', 'motivo' => null]);
            }
            $r = $protocollo->protocolla($a);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $r->vede($request->user()) ? $this->fatto("Protocollo n. {$r->numero_completo} registrato.", 'protocollo.show', $r) : $this->fatto("Protocollo n. {$r->numero_completo} registrato.");
    }

    /** Anteprima di un file arrivato con la posta. */
    public function file(Request $request, Attesa $attesa, int $n)
    {
        $this->consenti($attesa->vede($request->user()));
        $d = $attesa->dati['documenti'][$n] ?? abort(404);
        $file = app(ArchivioProtocollo::class)->leggi($d['percorso'], $d['sha256']);

        return response()->streamDownload(fn () => print ($file), $d['nome'], ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store, private']);
    }

    /** Messaggio leggibile nel registro, senza eseguire nulla di ciò che contiene. */
    public function visualizza(Request $request, Attesa $attesa, int $n)
    {
        $this->consenti($attesa->vede($request->user()));
        $d = $attesa->dati['documenti'][$n] ?? abort(404);
        abort_unless($d['mime'] === 'message/rfc822', 404);

        return self::eml(app(ArchivioProtocollo::class)->leggi($d['percorso'], $d['sha256']), route('protocollo.attese.file', [$attesa, $n]), ($attesa->dati['mezzo'] ?? '') !== 'email');
    }

    public static function eml(string $file, string $scarica, bool $busta = true)
    {
        $m = rescue(fn () => PostaProtocollo::leggi($file, $busta)) ?? abort(422, 'Il messaggio non si può leggere: scarica il file.');

        return view('protocollo.eml', ['m' => $m, 'scarica' => $scarica, 'sha256' => hash('sha256', $file)]);
    }

    public function scarta(Request $request, Attesa $attesa, PostaProtocollo $posta)
    {
        $this->consenti($attesa->vede($request->user()));
        abort_unless(in_array($attesa->stato, ['attesa', 'in_coda'], true), 422, 'Il documento non è più in attesa.');
        $motivo = $request->validate(['motivo' => 'required|string|min:3|max:300'])['motivo'];
        $attesa->update(['stato' => 'scartata', 'motivo' => $motivo]);
        if (! $attesa->origine_type) {
            $posta->scarta($attesa);
            $attesa->update(['dati' => null]);
        }
        LogAttivita::scrivi('scarto', $attesa, ['motivo' => $motivo]);

        return $this->fatto('Tolto dai documenti da protocollare.', 'protocollo.index');
    }
}
