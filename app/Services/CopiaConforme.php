<?php

namespace App\Services;

use App\Models\Protocollo\Documento;
use App\Models\User;
use App\Support\PdfTimbrato;
use Barryvdh\DomPDF\Facade\Pdf;
use Throwable;

/** Copia di un documento protocollato con l'attestazione di conformità (art. 18, D.P.R. 445/2000; artt. 22 e 23, D.Lgs. 82/2005). */
class CopiaConforme
{
    public const ORIGINALI = ['informatico' => 'Il file nel protocollo', 'carta' => 'Un documento su carta, di cui il file è la scansione'];

    public function __construct(private Segnatura $segnatura, private Protocollo $protocollo) {}

    /** @return array{file: string, unita: bool} unita è falso se l'attestazione sta su un foglio a parte */
    public function crea(Documento $d, string $originale, ?string $uso, ?string $dove, User $u): array
    {
        $attestazione = Pdf::loadView('pdf.protocollo.conforme', ['d' => $d, 'r' => $d->registrazione, 'originale' => $originale, 'uso' => $uso, 'dove' => $dove, 'chi' => $u])->output();
        $file = $attestazione;
        $unita = false;
        if ($d->pdf()) {
            try {
                $file = PdfTimbrato::unisci([$this->segnatura->timbra($d) ?? $d->contenuto(), $attestazione]);
                $unita = true;
            } catch (Throwable) {
                // PDF protetto o non leggibile: l'attestazione lo indica con l'impronta.
            }
        }
        $this->protocollo->annota($d->registrazione, 'copia conforme', null, $d->nome.($uso ? ", per uso: $uso" : '').'. SHA-256 della copia '.hash('sha256', $file), $u);

        return ['file' => $file, 'unita' => $unita];
    }
}
