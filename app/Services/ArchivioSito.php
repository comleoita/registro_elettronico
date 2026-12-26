<?php

namespace App\Services;

use App\Models\Sito\Area;
use App\Models\Sito\Contenuto;
use App\Models\Sito\Elemento;
use App\Models\Sito\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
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
        $percorso = $f->store('sito/'.now()->format('Y'));
        $mime = (string) $f->getMimeType();
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $this->riduci(Storage::path($percorso), $mime);
        }
        clearstatcache();

        return File::create($dati + ['nome' => mb_substr($f->getClientOriginalName(), -200), 'percorso' => $percorso, 'mime' => $mime, 'dimensione' => Storage::size($percorso), 'autore_id' => auth()->id()]);
    }

    public function riduci(string $file, string $mime, int $lato = self::LATO, ?string $in = null): void
    {
        $in ??= $file;
        [$l, $a] = @getimagesize($file) ?: [0, 0];
        // Oltre 40 milioni di punti la memoria non basta: si conserva l'originale.
        if (! $l || $l * $a > 40_000_000 || ! function_exists('imagecreatefromstring')) {
            return;
        }
        $img = @imagecreatefromstring((string) file_get_contents($file));
        if (! $img) {
            return;
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $giri = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($file)['Orientation'] ?? 1] ?? 0;
            $img = $giri ? imagerotate($img, $giri, 0) : $img;
        }
        if (max(imagesx($img), imagesy($img)) > $lato) {
            $scala = $lato / max(imagesx($img), imagesy($img));
            $img = imagescale($img, (int) round(imagesx($img) * $scala), (int) round(imagesy($img) * $scala));
        }
        imagepalettetotruecolor($img);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        match ($mime) {
            'image/jpeg' => imagejpeg($img, $in, 84), 'image/png' => imagepng($img, $in, 7), 'image/gif' => imagegif($img, $in), default => imagewebp($img, $in, 84)
        };
    }

    /** Copia ridotta, creata la prima volta che serve. Senza GD, o se l'immagine è troppo grande, vale l'originale. */
    private function miniatura(File $f): string
    {
        $mini = "sito/miniature/{$f->id}.".pathinfo($f->percorso, PATHINFO_EXTENSION);
        if (! Storage::exists($mini)) {
            Storage::makeDirectory('sito/miniature');
            rescue(fn () => $this->riduci(Storage::path($f->percorso), $f->mime, self::LATO_MINIATURA, Storage::path($mini)));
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
        Storage::delete("sito/miniature/{$f->id}.".pathinfo($f->percorso, PATHINFO_EXTENSION));
        Storage::delete($f->percorso);
        $f->forceDelete();
    }
}
