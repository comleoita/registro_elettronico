<?php

namespace App\Services\Erasmus;

use App\Models\Erasmus\Documento;
use App\Models\LogAttivita;
use App\Models\User;
use App\Services\ArchivioProtocollo;
use App\Services\ConvenzioniFsl;
use App\Services\Protocollo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/** File del progetto: cifrati, con l'impronta controllata a ogni apertura. */
class Archivio
{
    public function __construct(private ArchivioProtocollo $archivio, private Protocollo $protocollo) {}

    public function carica(Model $di, string $tipo, UploadedFile $file, User $u, bool $protocolla = false): Documento
    {
        $contenuto = $file->getContent();
        $mime = ConvenzioniFsl::riconosci($contenuto);
        if (! $mime) {
            throw ValidationException::withMessages(['file' => 'Carica un PDF, un\'immagine JPG o PNG oppure un file .p7m.']);
        }
        $percorso = $this->archivio->scrivi($contenuto);
        try {
            $d = Documento::create(['soggetto_type' => $di->getMorphClass(), 'soggetto_id' => $di->getKey(), 'tipo' => $tipo, 'nome' => mb_substr($file->getClientOriginalName(), 0, 200), 'mime' => $mime, 'dimensione' => strlen($contenuto), 'percorso' => $percorso, 'sha256' => hash('sha256', $contenuto), 'autore_id' => $u->id]);
        } catch (Throwable $e) {
            $this->archivio->scarta([$percorso]);
            throw $e;
        }
        if ($protocolla && in_array($tipo, Documento::DA_PROTOCOLLARE, true)) {
            $this->protocollo->evento('documento_erasmus', $d);
        }

        return $d;
    }

    public function leggi(Documento $d): string
    {
        return $this->archivio->leggi($d->percorso, $d->sha256);
    }

    public function scarica(Documento $d)
    {
        try {
            $contenuto = $this->leggi($d);
        } catch (RuntimeException $e) {
            report($e);
            abort(409, $e->getMessage());
        }
        LogAttivita::scrivi('lettura', $d);

        return response()->streamDownload(fn () => print ($contenuto), $d->nome, ['Content-Type' => $d->mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    public function elimina(Documento $d): void
    {
        abort_if($d->protocolli()->exists(), 422, 'Il documento è protocollato: resta nell\'archivio.');
        $percorso = $d->percorso;
        $d->delete();
        $this->archivio->scarta([$percorso]);
    }
}
