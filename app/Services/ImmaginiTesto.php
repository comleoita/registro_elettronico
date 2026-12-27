<?php

namespace App\Services;

use App\Models\Attivita;
use App\Models\Autorizzazione;
use App\Models\Circolare;
use App\Models\Consultazione;
use App\Models\ContributoDocumento;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Domanda;
use App\Models\Corsi\Elemento;
use App\Models\Delibera;
use App\Models\DocumentoDidattico;
use App\Models\EventoAgenda;
use App\Models\ImmagineTesto;
use App\Models\ImmagineTestoUso;
use App\Models\Modello;
use App\Models\Modulo;
use App\Models\Partecipante;
use App\Models\PuntoRiunione;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\Sito\File;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Immagini nei testi del registro (circolari, verbali, documenti, modelli...).
 *
 * Stanno fuori dalla raccolta del sito. A ogni salvataggio si annota quali documenti le contengono:
 * le apre solo chi può leggere uno di quei documenti; prima del salvataggio, solo chi le ha caricate.
 */
class ImmaginiTesto
{
    public const REGOLE = ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp', 'dimensions:max_width=12000,max_height=12000'];

    private const LATO = 1600;

    /** Documenti con testo formattato e loro campi. */
    private const CAMPI = [
        Circolare::class => ['testo'], Riunione::class => ['convocazione', 'verbale'], PuntoRiunione::class => ['testo'], Delibera::class => ['testo'], Scrutinio::class => ['verbale'],
        DocumentoDidattico::class => ['testo'], ContributoDocumento::class => ['testo'], EventoAgenda::class => ['descrizione'], Attivita::class => ['descrizione'],
        Autorizzazione::class => ['testo'], Consultazione::class => ['descrizione'], Modulo::class => ['istruzioni'], Modello::class => ['testo'],
        Annuncio::class => ['testo'], Elemento::class => ['testo'], Domanda::class => ['testo'],
    ];

    public function __construct(private ArchivioSito $archivio) {}

    /** Segue i salvataggi dei documenti, da qualunque parte arrivino. */
    public static function osserva(): void
    {
        Event::listen('eloquent.saved: *', function (string $evento, array $dati) {
            foreach (self::CAMPI[$dati[0]::class] ?? [] as $campo) {
                self::annota($dati[0], $campo);
            }
        });
        Event::listen('eloquent.deleted: *', function (string $evento, array $dati) {
            if (isset(self::CAMPI[$dati[0]::class]) && ! $dati[0]->exists) {
                ImmagineTestoUso::where(['documento_type' => $dati[0]->getMorphClass(), 'documento_id' => $dati[0]->getKey()])->delete();
            }
        });
    }

    private static function annota(Model $m, string $campo): void
    {
        $testo = (string) ($m->getAttributes()[$campo] ?? '');
        $prima = (string) ($m->getPrevious()[$campo] ?? '');
        if (! str_contains($testo.$prima, 'immagini-testo/')) {
            return;
        }
        $uso = ['documento_type' => $m->getMorphClass(), 'documento_id' => $m->getKey(), 'campo' => $campo];
        $ids = ImmagineTesto::whereIn('chiave', self::chiavi($testo))->pluck('id');
        ImmagineTestoUso::where($uso)->whereNotIn('immagine_id', $ids)->update(['attuale' => false]);
        foreach ($ids as $id) {
            ImmagineTestoUso::updateOrCreate($uso + ['immagine_id' => $id], ['attuale' => true]);
        }
    }

    /** @return list<string> */
    private static function chiavi(string $testo): array
    {
        preg_match_all('#immagini-testo/([A-Za-z0-9]{40})(?![A-Za-z0-9])#', $testo, $m);

        return array_values(array_unique($m[1]));
    }

    /** Chi scrive documenti: il personale, e chi presiede o verbalizza una riunione. */
    public function puoCaricare(?User $u): bool
    {
        return $u && ($u->personale() || Partecipante::where('user_id', $u->id)->whereIn('ruolo', ['presidente', 'segretario'])->exists());
    }

    public function salva(UploadedFile $f): ImmagineTesto
    {
        return $this->registra($f->store('immagini-testo/'.now()->format('Y')), (string) $f->getMimeType());
    }

    /** Copia un'immagine del sito: il documento non cambia se poi il sito la toglie. */
    public function copia(File $f): ImmagineTesto
    {
        $percorso = 'immagini-testo/'.now()->format('Y').'/'.Str::random(40).'.'.pathinfo($f->percorso, PATHINFO_EXTENSION);
        abort_unless(Storage::exists($f->percorso) && Storage::copy($f->percorso, $percorso), 404);

        return $this->registra($percorso, $f->mime);
    }

    private function registra(string $percorso, string $mime): ImmagineTesto
    {
        if ($mime !== 'image/gif') {
            $this->archivio->riduci(Storage::path($percorso), $mime, self::LATO);
            clearstatcache();
        }

        return ImmagineTesto::create(['chiave' => Str::random(40), 'percorso' => $percorso, 'mime' => $mime, 'dimensione' => Storage::size($percorso), 'autore_id' => auth()->id()]);
    }

    public function vede(ImmagineTesto $i, ?User $u): bool
    {
        if ($u && ($i->autore_id === $u->id || $u->dirigente())) {
            return true;
        }

        return $i->usi()->where('attuale', true)->with('documento')->get()->contains(fn ($x) => $x->documento && $this->legge($x->documento, $x->campo, $u));
    }

    /** Le stesse regole della pagina in cui si legge il documento. */
    private function legge(Model $d, string $campo, ?User $u): bool
    {
        $sito = app(Sito::class);
        if ($sito->attivo() && (($d instanceof Circolare && $sito->circolari()->whereKey($d->id)->exists()) || ($d instanceof Attivita && $sito->attivita()->whereKey($d->id)->exists()))) {
            return true; // la scuola ha scelto di pubblicare il documento
        }
        if (! $u) {
            return false;
        }
        $riunione = $d instanceof PuntoRiunione || $d instanceof Delibera ? Riunione::find($d->riunione_id) : null;

        return match (true) {
            $d instanceof Circolare => $u->gestione() || $d->autore_id === $u->id || ($d->pubblicata_il && $d->destinatari()->where('users.id', $u->id)->exists()),
            $d instanceof Riunione => $campo === 'convocazione' ? $d->vede($u) : $d->conduce($u) || $d->vedeVerbale($u),
            $riunione !== null => $riunione->conduce($u) || ($riunione->stato === 'terminata' && $riunione->vede($u)) || ($riunione->stato === 'in_firma' && $riunione->partecipazione($u)?->deve_firmare),
            $d instanceof Scrutinio => $u->vedeScrutinio($d),
            $d instanceof DocumentoDidattico => $d->vede($u),
            $d instanceof ContributoDocumento => (bool) $d->documento?->vede($u),
            $d instanceof EventoAgenda => $u->personale() || $u->alunniSeguiti()->contains(fn ($a) => $a->classe && EventoAgenda::whereKey($d->id)->perAlunno($a, $a->classe)->exists()),
            $d instanceof Attivita => $d->gestisce($u) || $d->haDocente($u) || $d->alunni->whereIn('id', $u->alunniSeguiti()->pluck('id'))->isNotEmpty(),
            $d instanceof Autorizzazione => $d->vede($u) || $d->riguarda($u),
            $d instanceof Consultazione => $u->gestione() || ($d->pubblicata_il && $d->apre <= today() && $d->destinatari()->where('user_id', $u->id)->exists()),
            $d instanceof Modulo => $u->personale() || $d->inviabileDa($u),
            $d instanceof Annuncio, $d instanceof Elemento, $d instanceof Domanda => $d->vede($u),
            // I modelli non contengono dati di persone: servono a chi compone i documenti.
            $d instanceof Modello => $u->personale(),
            default => false,
        };
    }

    /** Nei PDF le immagini entrano nel documento: dompdf non può chiederle al registro. Il permesso è quello del PDF. */
    public static function perPdf(string $html): string
    {
        $chiavi = self::chiavi($html);
        if (! $chiavi) {
            return $html;
        }
        $immagini = ImmagineTesto::whereIn('chiave', $chiavi)->get()->keyBy('chiave');

        return preg_replace_callback('#(<img\b[^>]*\bsrc=")[^"]*immagini-testo/([A-Za-z0-9]{40})"#', function ($m) use ($immagini) {
            $i = $immagini->get($m[2]);

            return $m[1].($i && Storage::exists($i->percorso) ? "data:{$i->mime};base64,".base64_encode(Storage::get($i->percorso)) : '').'"';
        }, $html);
    }

    /** Toglie le immagini caricate da oltre un mese e mai salvate in un documento, o di documenti eliminati. */
    public function pulisci(): int
    {
        return ImmagineTesto::where('created_at', '<', now()->subDays(30))->whereDoesntHave('usi')->get()->each(function ($i) {
            Storage::delete($i->percorso);
            $i->delete();
        })->count();
    }
}
