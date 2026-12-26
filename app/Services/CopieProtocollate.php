<?php

namespace App\Services;

use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Support\PdfTimbrato;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un documento definitivo si scarica sempre dal protocollo, con il timbro: è lo stesso file per tutti.
 * I permessi li controlla chi lo chiede.
 */
class CopieProtocollate
{
    public function __construct(private Protocollo $protocollo, private Segnatura $segnatura) {}

    /** @param bool $assegna  dà subito il numero, se manca e la regola è automatica; altrimenti vale l'ultima versione protocollata */
    public function registrazione(string $tipo, Model $m, string $fase = '', bool $assegna = true): ?Registrazione
    {
        return $this->protocollo->trova($tipo, $m, $fase)
            ?? ($assegna ? (Regola::per($tipo)->modo === 'automatico' ? $this->protocollo->subito($tipo, $m, $fase) : null) : $m->ultimoProtocollo($tipo, $fase));
    }

    public function file(?Registrazione $r): ?string
    {
        $d = $r?->documenti->first();

        return $d?->pdf() ? ($this->segnatura->timbra($d) ?? $d->contenuto()) : null;
    }

    /** @param callable(): Response $altrimenti  per bozze e documenti che la scuola non protocolla */
    public function scarica(string $tipo, Model $m, string $nome, callable $altrimenti, string $fase = '', bool $assegna = true): Response
    {
        $file = $this->file($this->registrazione($tipo, $m, $fase, $assegna));

        return $file === null ? $altrimenti() : self::risposta($file, $nome);
    }

    /**
     * Più documenti in un solo file, per esempio le pagelle di una classe.
     *
     * @param  iterable<string>  $fasi
     */
    public function insieme(string $tipo, Model $m, iterable $fasi, string $nome, callable $altrimenti, bool $assegna = true): Response
    {
        set_time_limit(600);
        $file = [];
        foreach ($fasi as $fase) {
            if (($f = $this->file($this->registrazione($tipo, $m, $fase, $assegna))) === null) {
                return $altrimenti();
            }
            $file[] = $f;
        }

        return $file ? self::risposta(count($file) === 1 ? $file[0] : PdfTimbrato::unisci($file), $nome) : $altrimenti();
    }

    public static function risposta(string $file, string $nome): Response
    {
        return response($file, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $nome, Str::ascii($nome)), 'Cache-Control' => 'no-store, private']);
    }
}
