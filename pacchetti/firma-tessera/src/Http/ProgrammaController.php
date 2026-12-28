<?php

namespace FirmaTessera\Http;

use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\FirmeDigitali;
use FirmaTessera\Servizi\VerificaFirma;
use FirmaTessera\Supporto\Der;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/** Dialogo con il programma di firma, senza sessione. Le regole sono in docs/protocollo.md. */
class ProgrammaController
{
    /** Versione del dialogo, da alzare quando cambia in modo non compatibile. */
    public const VERSIONE = 1;

    private const FILE = ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store'];

    public function __construct(private FirmeDigitali $firme) {}

    public function elenco(Request $request): JsonResponse
    {
        $s = $this->sessione($request);

        return response()->json([
            'servizio' => config('firma-tessera.nome'),
            'persona' => $s['persona']->nomeFirma(),
            'fiscale' => strtoupper(trim((string) $s['persona']->codiceFiscaleFirma())),
            'documenti' => Firma::with('documento')->di($s['persona'])->daFirmare()->whereKey($s['firme'])->oldest('id')->get()
                ->map(fn ($f) => ['id' => (string) $f->id, 'nome' => $f->documento->nomeAttuale(), 'titolo' => $f->documento->titolo, 'dettaglio' => (string) $f->documento->dettaglio])->all(),
        ])->header('Cache-Control', 'no-store');
    }

    public function documento(Request $request, int $id): Response
    {
        return response($this->trova($request, $id)[0]->documento->contenuto(), 200, self::FILE);
    }

    /** Riceve il certificato della tessera e restituisce il documento con il campo firma intestato a quella persona. */
    public function prepara(Request $request, int $id): Response|JsonResponse
    {
        [$firma, $quando] = $this->trova($request, $id);
        try {
            $p = $this->firme->prepara($firma, VerificaFirma::nome(Der::pem($this->corpo($request))), $quando);
        } catch (RuntimeException $e) {
            return self::errore($e->getMessage(), 422);
        }

        return response($p['file'], 200, self::FILE + ['X-Formato' => $p['formato']]);
    }

    /** Riceve la firma (CMS) e la mette nel documento. */
    public function firma(Request $request, int $id): JsonResponse
    {
        [$firma, $quando] = $this->trova($request, $id);
        try {
            $this->firme->completa($firma, $this->corpo($request), $quando);
        } catch (RuntimeException $e) {
            return self::errore($e->getMessage(), 422);
        }

        return response()->json(['messaggio' => 'Firmato']);
    }

    /** Certificati e firme sono piccoli: il resto non si guarda nemmeno. */
    private function corpo(Request $request): string
    {
        $c = $request->getContent();

        return $c !== '' && strlen($c) <= 65536 ? $c : throw new RuntimeException('Il programma ha mandato dati non validi.');
    }

    /** @return array{0: Firma, 1: int} */
    private function trova(Request $request, int $id): array
    {
        $s = $this->sessione($request);
        $f = in_array($id, $s['firme'], true) ? Firma::with('documento')->di($s['persona'])->daFirmare()->find($id) : null;

        return $f ? [$f, $s['quando']] : throw new HttpResponseException(self::errore('Questo documento non è più da firmare.', 404));
    }

    private function sessione(Request $request): array
    {
        $s = $this->firme->sessione($request->bearerToken()) ?? throw new HttpResponseException(self::errore('Il collegamento è scaduto: riparti dal sito.', 401));
        if ((int) $request->header('X-Firma-Protocollo') < self::VERSIONE) {
            throw new HttpResponseException(self::errore('C\'è una versione nuova del programma di firma. Scaricala dal sito, aprila e premi OK per installarla.', 426));
        }

        return $s;
    }

    private static function errore(string $messaggio, int $stato): JsonResponse
    {
        return response()->json(['messaggio' => $messaggio], $stato);
    }
}
