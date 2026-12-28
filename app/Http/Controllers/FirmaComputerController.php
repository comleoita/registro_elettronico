<?php

namespace App\Http\Controllers;

use App\Models\Protocollo\Firma;
use App\Services\Firma\FirmeDigitali;
use Illuminate\Http\Request;
use RuntimeException;

/** Dialogo con il programma di firma: senza sessione, solo con il codice breve creato dal registro. */
class FirmaComputerController extends Controller
{
    public function __construct(private FirmeDigitali $firme) {}

    public function elenco(Request $request)
    {
        $s = $this->firme->sessione($request->bearerToken());

        return response()->json([
            'scuola' => impostazione('istituto_nome', 'Registro elettronico'), 'persona' => $s['utente']->nominativo, 'fiscale' => $s['utente']->fiscale(),
            'documenti' => Firma::with('documento.registrazione')->whereKey($s['firme'])->where('stato', 'da_firmare')->oldest('id')->get()->map(fn ($f) => ['id' => $f->id, 'nome' => $this->firme->nome($f), 'protocollo' => $f->documento->registrazione->numero_completo, 'oggetto' => $f->documento->registrazione->oggetto])->all(),
        ]);
    }

    public function documento(Request $request, int $id)
    {
        [$firma, $quando] = $this->permesso($request, $id);
        $p = $this->firme->prepara($firma, $quando);

        return response($p['file'], 200, ['Content-Type' => 'application/octet-stream', 'X-Formato' => $p['formato'], 'Cache-Control' => 'no-store']);
    }

    public function firma(Request $request, int $id)
    {
        [$firma, $quando] = $this->permesso($request, $id);
        try {
            $this->firme->completa($firma, $request->getContent(), $quando);
        } catch (RuntimeException $e) {
            return response()->json(['messaggio' => $e->getMessage()], 422);
        }

        return response()->json(['messaggio' => 'Firmato']);
    }

    /** @return array{0: Firma, 1: int} */
    private function permesso(Request $request, int $id): array
    {
        $s = $this->firme->sessione($request->bearerToken());
        abort_unless(in_array($id, $s['firme'], true), 403);

        return [Firma::where('user_id', $s['utente']->id)->findOrFail($id), $s['quando']];
    }
}
