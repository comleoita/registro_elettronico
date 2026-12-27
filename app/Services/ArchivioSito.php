<?php

namespace App\Services;

use App\Models\Sito\Area;
use App\Models\Sito\Contenuto;
use App\Models\Sito\Elemento;
use App\Models\Sito\File;
use App\Support\ImmagineSicura;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** File caricati nel sito. Le foto si riducono e perdono i dati nascosti (posizione, data, apparecchio). */
class ArchivioSito
{
    public const MASSIMO_KB = 20480;

    private const LATO = 1920;

    private const LATO_MINIATURA = 400;

    public const REGOLE = ['file', 'max:'.self::MASSIMO_KB, 'mimes:pdf,doc,docx,odt,xls,xlsx,ods,ppt,pptx,odp,csv,txt,xml,jpg,jpeg,png,gif,webp,zip,p7m,ics,mp3'];

    public const REGOLE_IMMAGINE = ['file', 'max:'.self::MASSIMO_KB, 'mimes:jpg,jpeg,png,gif,webp', 'dimensions:max_width=12000,max_height=12000'];

    public function salva(UploadedFile $f, array $dati = []): File
    {
        $mime = (string) $f->getMimeType();
        if (str_starts_with($mime, 'image/')) {
            ['percorso' => $percorso, 'mime' => $mime] = self::immagine((string) $f->get(), 'sito/'.now()->format('Y'), self::LATO);
        } else {
            $percorso = $f->store('sito/'.now()->format('Y'));
        }

        return File::create($dati + ['nome' => mb_substr(self::nome($f->getClientOriginalName(), $percorso, $mime), -200), 'percorso' => $percorso, 'mime' => $mime, 'dimensione' => Storage::size($percorso), 'autore_id' => auth()->id()]);
    }

    /** L'estensione segue il tipo reale: una GIF convertita si scarica come PNG. */
    private static function nome(string $nome, string $percorso, string $mime): string
    {
        $vera = pathinfo($percorso, PATHINFO_EXTENSION);
        $sua = strtolower(pathinfo($nome, PATHINFO_EXTENSION));

        return ! str_starts_with($mime, 'image/') || $sua === $vera || ($sua === 'jpeg' && $vera === 'jpg') ? $nome : (pathinfo($nome, PATHINFO_FILENAME) ?: 'immagine').".$vera";
    }

    /**
     * Ridisegna l'immagine e la salva: l'originale non entra mai nell'archivio.
     *
     * @return array{percorso: string, mime: string}
     */
    public static function immagine(string $dati, string $cartella, int $lato): array
    {
        try {
            $i = ImmagineSicura::rifai($dati, $lato);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $percorso = $cartella.'/'.Str::random(40).'.'.$i['estensione'];
        Storage::put($percorso, $i['dati']);

        return ['percorso' => $percorso, 'mime' => $i['mime']];
    }

    /** Segue il nome del file, che è unico: il solo numero non basta se si ripristina una copia del database. */
    private static function percorsoMiniatura(File $f): string
    {
        return "sito/miniature/{$f->id}-".basename($f->percorso);
    }

    /** Copia ridotta, creata la prima volta che serve. Se non è possibile vale l'immagine intera. */
    private function miniatura(File $f): string
    {
        $mini = self::percorsoMiniatura($f);
        if (! Storage::exists($mini)) {
            rescue(fn () => Storage::put($mini, ImmagineSicura::rifai((string) Storage::get($f->percorso), self::LATO_MINIATURA)['dati']), report: false);
        }

        return Storage::exists($mini) ? $mini : $f->percorso;
    }

    /** Il file per chi ha già superato i controlli: solo immagini e PDF si aprono nel browser, il resto si scarica. */
    public function risposta(File $f, bool $scarica = false, bool $mini = false): StreamedResponse
    {
        abort_unless(Storage::exists($f->percorso) && (! $mini || $f->immagine()), 404);
        $aperto = $f->immagine() || $f->mime === 'application/pdf';
        // I file dei minisiti possono tornare riservati: non restano a lungo nelle cache.
        $cache = $f->contenuto_id ? 'private, no-store' : ($f->minisito_id ? 'private, max-age=600' : 'public, max-age=86400');

        return Storage::response($mini ? $this->miniatura($f) : $f->percorso, $f->nome, ['Content-Type' => $aperto ? $f->mime : 'application/octet-stream', 'Cache-Control' => $cache], $aperto && ! $scarica ? 'inline' : 'attachment');
    }

    /** Pagine e riquadri del sito della scuola che usano il file. @return Collection<int, string> */
    public function usi(File $f): Collection
    {
        $nelTesto = "%file/{$f->id}/%";
        // Nei campi JSON ogni barra è preceduta da una barra rovesciata: il segno _ vale per qualunque carattere.
        $nelJson = "%file_/{$f->id}_/%";
        $riquadri = Area::where('opzioni', 'like', $nelTesto)->orWhere('opzioni', 'like', $nelJson)->orWhere('opzioni->immagine', (string) $f->id)->orWhere('opzioni->immagine', $f->id)->exists()
            || Elemento::where('file_id', $f->id)->orWhere('testo', 'like', $nelTesto)->exists();

        return Contenuto::where(fn ($q) => $q->where('copertina_id', $f->id)->orWhere('testo', 'like', $nelTesto)->orWhere('dati', 'like', $nelJson)->orWhere('dati', 'like', $nelTesto))->pluck('titolo')
            ->concat($riquadri ? ['un riquadro'] : []);
    }

    public function elimina(File $f): void
    {
        Storage::delete(self::percorsoMiniatura($f));
        Storage::delete($f->percorso);
        $f->forceDelete();
    }
}
