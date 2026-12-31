<?php

namespace App\Services;

use App\Models\Sito\Argomento;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\Sito\Importazione;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Models\Sito\Reindirizzamento;
use App\Models\Sito\VoceImportata;
use App\Models\User;
use App\Services\Importa\Drupal;
use App\Services\Importa\Fonte;
use App\Services\Importa\Html;
use App\Services\Importa\Joomla;
use App\Services\Importa\PrimaVisioneWeb;
use App\Services\Importa\Testo;
use App\Services\Importa\WordPress;
use App\Support\TestoFormattato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Trasferisce nel sito della scuola, oppure in un solo minisito, i contenuti di un altro sito.
 * Quelli di un minisito restano lì: contenuti, file, vecchi indirizzi e annullamento non toccano altro.
 * Lavora a piccoli passi, così una pagina lenta non blocca il resto e si può riprendere in qualunque momento.
 */
class Importatore
{
    /** @var list<class-string<Fonte>> */
    public const FONTI = [WordPress::class, Drupal::class, Joomla::class, PrimaVisioneWeb::class];

    private const MASSIMO_TESTO = 190000;

    public function __construct(private ScaricaWeb $rete, private ArchivioSito $archivio) {}

    /** @return array<string, string> chiave => nome */
    public static function fonti(): array
    {
        return collect(self::FONTI)->mapWithKeys(fn ($f) => [$f::CHIAVE => $f::NOME])->all();
    }

    /** Che cosa può ricevere il sito della scuola, oppure il minisito. @return array<string, string> tipo => plurale */
    public static function tipi(?Minisito $m): array
    {
        return $m ? ['notizia' => $m->giornalino() ? 'Articoli' : 'Notizie', 'pagina' => 'Pagine'] : array_map(fn ($t) => $t['plurale'] ?? $t['nome'], config('sito.tipi'));
    }

    /** Apre il sito, riconosce con che cosa è fatto e prepara l'analisi. */
    public function apri(string $indirizzo, ?string $fonte, User $u, ?Minisito $m = null): Importazione
    {
        $indirizzo = trim($indirizzo);
        $home = null;
        try {
            // Senza https:// si prova prima quello sicuro.
            foreach (preg_match('#^https?://#i', $indirizzo) ? [$indirizzo] : ["https://$indirizzo", "http://$indirizzo"] as $url) {
                try {
                    $home = $this->rete->prendi($url);
                    break;
                } catch (RuntimeException $e) {
                    $errore = $e;
                }
            }
            $home ?? throw $errore;
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['indirizzo' => $e->getMessage()]);
        }
        if (! $home->ok()) {
            throw ValidationException::withMessages(['indirizzo' => "Il sito ha risposto con l'errore {$home->stato}."]);
        }
        $p = parse_url($home->url);
        $base = $p['scheme'].'://'.$p['host'];
        // Un sito in una sottocartella, per esempio scuola.it/sito, resta lì.
        $cartella = rtrim(preg_replace('#/[^/]*\.[a-z]+$#i', '', $p['path'] ?? ''), '/');
        if (Html::stessoSito($base, url('/'))) {
            throw ValidationException::withMessages(['indirizzo' => 'Questo è l\'indirizzo del registro: scrivi quello del sito da copiare.']);
        }
        if ($m?->dominio && Html::stessoSito($base, 'https://'.$m->dominio)) {
            throw ValidationException::withMessages(['indirizzo' => 'Questo è già l\'indirizzo di questo minisito: scrivi quello del sito da copiare.']);
        }
        if (! $fonte) {
            $punti = collect(self::FONTI)->mapWithKeys(fn ($f) => [$f::CHIAVE => $f::riconosce($home)])->sortDesc();
            if ($punti->first() < 40) {
                throw ValidationException::withMessages(['fonte' => 'Non riconosco con che cosa è fatto questo sito. Se lo sai, sceglilo dall\'elenco.']);
            }
            $fonte = $punti->keys()->first();
        }

        return Importazione::create(['fonte' => $fonte, 'indirizzo' => $base.$cartella, 'stato' => 'analisi', 'cursore' => [], 'autore_id' => $u->id, 'minisito_id' => $m?->id]);
    }

    public function fonte(Importazione $i): Fonte
    {
        $classe = collect(self::FONTI)->first(fn ($f) => $f::CHIAVE === $i->fonte) ?? throw new RuntimeException('Tipo di sito non previsto.');

        return new $classe($this->rete, $i->indirizzo);
    }

    /** Prosegue per qualche secondo. Se un altro sta già lavorando a questa importazione non fa nulla e risponde no. */
    public function avanza(Importazione $i, int $secondi = 8): bool
    {
        // Se il minisito è stato eliminato la copia aspetta: riprende se lo si ripristina.
        if ($i->minisito_id && ! $i->minisito()->exists()) {
            return false;
        }
        $chiave = Cache::lock("importazione-{$i->id}", 660);
        if (! $chiave->get()) {
            return false;
        }
        // Una pagina con molti allegati può richiedere più del tempo normale di una richiesta.
        set_time_limit(600);
        ignore_user_abort(true);
        try {
            $fine = microtime(true) + $secondi;
            do {
                $i->refresh();
                match ($i->stato) {
                    'analisi' => $this->analizza($i), 'copia' => $this->copia($i), 'collegamenti' => $this->collega($i), default => $fine = 0,
                };
            } while (microtime(true) < $fine);
        } finally {
            $chiave->release();
        }

        return true;
    }

    private function analizza(Importazione $i): void
    {
        try {
            $passo = $this->fonte($i)->analizza($i->cursore ?? []);
        } catch (RuntimeException $e) {
            // Un errore di rete può essere passeggero: ci si ferma e si potrà riprovare.
            $i->update(['stato' => 'pronta', 'messaggio' => 'La ricerca si è fermata: '.$e->getMessage()]);

            return;
        }
        DB::transaction(function () use ($i, $passo) {
            $tipi = config('sito.tipi');
            $tipo = fn ($t) => $i->minisito_id ? (in_array($t, ['notizia', 'evento'], true) ? 'notizia' : 'pagina') : (isset($tipi[$t]) ? $t : 'pagina');
            $righe = collect($passo->voci)->unique('origine')->map(fn ($v) => [
                'importazione_id' => $i->id, 'origine' => mb_substr($v->origine, 0, 300), 'tipo' => $tipo($v->tipo), 'titolo' => mb_substr($v->titolo ?: 'Senza titolo', 0, 300),
                'url' => mb_substr($v->url, 0, 1000), 'data' => self::data($v->data), 'dati' => json_encode($v->dati ?: null, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'stato' => 'trovata',
            ]);
            foreach ($righe->chunk(100) as $r) {
                VoceImportata::insertOrIgnore($r->all());
            }
            $i->update(['cursore' => $passo->cursore, 'messaggio' => null] + ($passo->cursore === null ? ['stato' => 'pronta'] : []));
        });
    }

    /**
     * @param  array{tipi: list<string>, dal: ?string, stato: string}  $scelte
     */
    public function avvia(Importazione $i, array $scelte): int
    {
        return DB::transaction(function () use ($i, $scelte) {
            $n = $i->voci()->reorder()->whereIn('stato', ['trovata', 'errore'])->whereIn('tipo', $scelte['tipi'])
                // La data limita solo notizie ed eventi: una pagina vecchia può essere ancora valida.
                ->when($scelte['dal'], fn ($q, $dal) => $q->where(fn ($w) => $w->whereNotIn('tipo', ['notizia', 'evento'])->orWhereNull('data')->orWhere('data', '>=', $dal)))
                ->update(['stato' => 'attesa', 'nota' => null, 'tentativi' => 0]);
            $i->update(['stato' => $n ? 'copia' : $i->stato, 'scelte' => $scelte, 'messaggio' => null]);

            return $n;
        });
    }

    private function copia(Importazione $i): void
    {
        $v = $i->voci()->where('stato', 'attesa')->first();
        if (! $v) {
            $i->update(['stato' => 'collegamenti']);

            return;
        }
        // Se una pagina ha già interrotto il lavoro due volte si lascia indietro, altrimenti la copia non finirebbe mai.
        if ($v->tentativi >= 2) {
            $v->update(['stato' => 'errore', 'nota' => 'Questa pagina interrompe la copia: va portata a mano.']);

            return;
        }
        $v->increment('tentativi');
        try {
            $testo = $this->fonte($i)->leggi($v->voce());
            if (! $testo->allegati && Html::piano($testo->html) === '' && ! $testo->campi && ! preg_match('/<(img|iframe|video|audio)\b/i', $testo->html)) {
                $v->update(['stato' => 'vuota', 'nota' => 'Nel vecchio sito questa pagina è vuota: non è stata copiata.']);

                return;
            }
            $note = $this->crea($i, $v, $testo);
            $v->update(['stato' => 'copiata', 'nota' => $note ? Str::limit(implode(' ', $note), 490) : null]);
        } catch (RuntimeException $e) {
            $v->update(['stato' => 'errore', 'nota' => Str::limit($e->getMessage(), 490)]);
        } catch (Throwable $e) {
            report($e);
            $v->update(['stato' => 'errore', 'nota' => 'Questa pagina non si può leggere.']);
        }
    }

    /** @return list<string> avvisi su ciò che non è stato copiato */
    private function crea(Importazione $i, VoceImportata $v, Testo $t): array
    {
        $note = [];
        $cartella = Str::limit('Dal sito '.$i->host, 100, '');
        $titolo = Str::limit(Html::piano($t->titolo) ?: $v->titolo, 197);
        $copie = [];
        $copertina = $t->copertina && ($u = Html::assoluto($t->copertina, $v->url)) ? $this->immagine($i, $u, $v->voce()->dati['copertina_alt'] ?? '', $titolo, $cartella, $note) : null;
        $allegati = collect($t->allegati);
        $html = Html::semplifica($t->html, $v->url,
            fn ($url, $alt) => ($f = $this->immagine($i, $url, $alt, $titolo, $cartella, $note)) ? $f->indirizzo : null,
            function ($url, $nome) use ($i, &$allegati) {
                if ($this->fonte($i)->eFile($url) && ! $allegati->contains('url', $url)) {
                    $allegati->push(['url' => $url, 'nome' => $nome ?: null]);
                }

                return null;
            });
        $tipo = config('sito.tipi')[$v->tipo];
        // Il controllo dell'accessibilità chiede una descrizione per ogni immagine.
        $html = (string) preg_replace('/(<img\b[^>]*\balt=)""/', '$1"'.e($titolo).'"', $html);
        if (strlen($html) > self::MASSIMO_TESTO) {
            throw new RuntimeException('Il testo è troppo lungo: va copiato a mano, diviso in più pagine.');
        }
        // I video caricati nell'altro sito restano là: chi importa deve saperlo, perché con quel sito spariscono.
        preg_match_all('/<a\b[^>]*\bhref="([^"]+)"/i', $html, $m);
        foreach (array_unique($m[1]) as $url) {
            $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5);
            if (preg_match('/\.(mp4|m4v|mov|avi|mkv|webm|wmv|mpe?g|ogv)$/i', $via = (string) parse_url($url, PHP_URL_PATH)) && ! $allegati->contains('url', $url)) {
                $note[] = 'Video non copiato: '.Str::limit(rawurldecode(basename($via)), 80).'. Si apre ancora dall\'altro sito: caricalo su YouTube o Vimeo e metti qui il nuovo indirizzo.';
            }
        }
        // I file si scaricano prima di salvare, così una connessione lenta non tiene occupato il database.
        foreach ($allegati->unique('url') as $a) {
            try {
                $copie[$a['url']] = $this->scarica($a['url'], $a['nome']);
            } catch (RuntimeException|ValidationException $e) {
                $note[] = 'File non copiato: '.Str::limit($a['nome'] ?: basename((string) parse_url($a['url'], PHP_URL_PATH)), 80).'. '.$e->getMessage();
            }
        }
        $campi = array_intersect_key($t->campi, $tipo['campi']);
        foreach ($campi as $k => $x) {
            $campi[$k] = $tipo['campi'][$k]['tipo'] === 'editor' ? TestoFormattato::pulisci(Html::semplifica((string) $x, $v->url, fn () => null, fn () => null), true) : Str::limit(Html::piano((string) $x), 290);
        }
        if ($i->minisito_id) {
            $this->nelMinisito($i, $v, $t, $titolo, $html, $copertina, $copie, $note);
        } else {
            $this->nelSito($i, $v, $t, $titolo, $html, $campi, $copertina, $copie, $note);
        }
        foreach ($copie as [$file]) {
            @unlink($file->getPathname());
        }

        return array_values(array_unique($note));
    }

    /** @param array<string, array{UploadedFile, string}> $copie */
    private function nelSito(Importazione $i, VoceImportata $v, Testo $t, string $titolo, string $html, array $campi, ?File $copertina, array $copie, array &$note): void
    {
        $tipo = config('sito.tipi')[$v->tipo];
        DB::transaction(function () use ($i, $v, $t, $titolo, $html, $tipo, $campi, $copertina, $copie, &$note) {
            $inizio = ! empty($tipo['periodo']) ? self::data($t->inizio) : null;
            $senzaInizio = $v->tipo === 'evento' && ! $inizio;
            if ($senzaInizio) {
                $note[] = 'Manca il giorno dell\'evento: resta una bozza finché non lo indichi.';
            }
            $madre = $v->tipo === 'pagina' && $t->sezione && Str::slug($t->sezione) !== Str::slug($titolo) ? $this->sezione($i, $t->sezione) : null;
            // Se una sua sottopagina è arrivata prima, la pagina esiste già ma è vuota: si completa quella.
            $c = ($v->tipo === 'pagina' ? Contenuto::whereIn('id', $i->sezioni ?? [])->where('titolo', $titolo)->whereNull('testo')->first() : null) ?? new Contenuto;
            $c->fill([
                'tipo' => $v->tipo, 'titolo' => $titolo, 'sommario' => ($s = Html::piano($t->sommario)) ? Str::limit($s, 390) : null, 'testo' => $html ?: null,
                'categoria' => in_array($t->categoria, $tipo['categorie'], true) ? $t->categoria : null, 'dati' => array_filter($campi), 'genitore_id' => $madre?->id, 'copertina_id' => $copertina?->id,
                'inizio' => $inizio, 'fine' => ! empty($tipo['periodo']) ? self::data($t->fine) : null,
                'dal' => self::data($t->data) ?? $v->data, 'stato' => $senzaInizio ? 'bozza' : ($i->scelte['stato'] ?? 'bozza'), 'visibilita' => 'tutti', 'autore_id' => $i->autore_id,
            ])->save();
            $c->argomenti()->sync(Argomento::daTesto(implode(',', array_map(fn ($a) => str_replace(',', ' ', Html::piano($a)), $t->argomenti)))->pluck('id'));
            $n = 0;
            foreach ($copie as $url => [$file, $nome]) {
                $f = $this->archivio->salva($file, ['contenuto_id' => $c->id, 'uso' => 'allegato', 'ordine' => ++$n, 'descrizione' => Str::limit(pathinfo($nome, PATHINFO_FILENAME), 240), 'autore_id' => $i->autore_id]);
                Reindirizzamento::segna($url, $i, null, $f);
            }
            Reindirizzamento::segna($v->url, $i, $c);
            $v->update(['contenuto_id' => $c->id]);
        });
    }

    /** Nei minisiti non ci sono allegati a parte: i file non citati nel testo si elencano in fondo. @param array<string, array{UploadedFile, string}> $copie */
    private function nelMinisito(Importazione $i, VoceImportata $v, Testo $t, string $titolo, string $html, ?File $copertina, array $copie, array &$note): void
    {
        DB::transaction(function () use ($i, $v, $t, $titolo, $html, $copertina, $copie, &$note) {
            $m = Minisito::lockForUpdate()->findOrFail($i->minisito_id);
            $elenco = '';
            foreach ($copie as $url => [$file, $nome]) {
                $f = $this->archivio->salva($file, ['minisito_id' => $m->id, 'descrizione' => Str::limit(pathinfo($nome, PATHINFO_FILENAME), 240), 'autore_id' => $i->autore_id]);
                Reindirizzamento::segna($url, $i, null, $f);
                if (! str_contains($html, 'href="'.e($url).'"')) {
                    $elenco .= '<li><a href="'.e($f->indirizzo).'">'.e(pathinfo($nome, PATHINFO_FILENAME) ?: $nome).'</a></li>';
                }
            }
            if ($inizio = self::data($t->inizio)) {
                $note[] = 'Nel vecchio sito era un evento del '.$inizio->format('d/m/Y').': controlla che il giorno si legga nel testo.';
            }
            $rubrica = null;
            if ($m->giornalino() && $v->tipo === 'notizia') {
                // Prima una rubrica che c'è già; solo se manca se ne crea una, con la prima categoria.
                foreach ([...$t->categorie, ...$t->argomenti] as $nome) {
                    $rubrica ??= $m->rubricaPer($nome, false);
                }
                $rubrica ??= $t->categorie ? $m->rubricaPer($t->categorie[0], (bool) ($i->scelte['rubriche'] ?? false)) : null;
            }
            $c = $m->contenuti()->create([
                'tipo' => $v->tipo, 'titolo' => $titolo, 'sommario' => ($s = Html::piano($t->sommario)) ? Str::limit($s, 390) : null,
                'testo' => ($html.($elenco ? "<h2>Documenti</h2><ul>$elenco</ul>" : '')) ?: null, 'copertina_id' => $copertina?->id, 'rubrica_id' => $rubrica,
                'pubblicato_il' => self::data($t->data) ?? $v->data, 'stato' => $i->scelte['stato'] ?? 'bozza', 'autore_id' => $i->autore_id,
            ]);
            Reindirizzamento::segna($v->url, $i, $c);
            $v->update(['minisito_contenuto_id' => $c->id]);
        });
    }

    /** Pagina che raccoglie quelle di una sezione del vecchio sito: se è già stata copiata si usa quella. */
    private function sezione(Importazione $i, string $nome): Contenuto
    {
        $nome = Str::limit($nome, 197);
        $sue = VoceImportata::where('importazione_id', $i->id)->whereNotNull('contenuto_id')->select('contenuto_id');

        return Contenuto::where('tipo', 'pagina')->where('titolo', $nome)->where(fn ($q) => $q->whereIn('id', $sue)->orWhereIn('id', $i->sezioni ?? []))->first()
            ?? tap(Contenuto::create(['tipo' => 'pagina', 'titolo' => $nome, 'stato' => $i->scelte['stato'] ?? 'bozza', 'visibilita' => 'tutti', 'autore_id' => $i->autore_id]),
                fn ($c) => $i->update(['sezioni' => [...($i->sezioni ?? []), $c->id]]));
    }

    private function immagine(Importazione $i, string $url, string $alt, string $titolo, string $cartella, array &$note): ?File
    {
        if ($gia = Reindirizzamento::trova($url, $i)?->file) {
            return $gia;
        }
        try {
            [$file, $nome] = $this->scarica($url, null, true);
            $descrizione = $alt !== '' ? $alt : $titolo;
            $f = $this->archivio->salva($file, ($i->minisito_id ? ['minisito_id' => $i->minisito_id] : ['cartella' => $cartella]) + ['descrizione' => Str::limit($descrizione, 240), 'autore_id' => $i->autore_id]);
            @unlink($file->getPathname());
            Reindirizzamento::segna($url, $i, null, $f);

            return $f;
        } catch (RuntimeException|ValidationException $e) {
            $note[] = 'Un\'immagine non è stata copiata: '.$e->getMessage();

            return null;
        }
    }

    /**
     * Scarica un file e lo controlla con le stesse regole di quelli caricati a mano.
     *
     * @return array{UploadedFile, string}
     */
    private function scarica(string $url, ?string $nome, bool $immagine = false): array
    {
        // Un video può pesare molto: se il nome dice già che non si può tenere, non si scarica.
        if (! $immagine && preg_match('/\.(mp4|m4v|mov|avi|mkv|webm|wmv|mpe?g|ogg|ogv|wav|exe|msi|rar|7z|iso)$/i', $nome ?: (string) parse_url($url, PHP_URL_PATH))) {
            throw new RuntimeException('Il tipo di file non è ammesso.');
        }
        $r = $this->rete->prendi($url, ArchivioSito::MASSIMO_KB * 1024, secondi: 40);
        if (! $r->ok()) {
            throw new RuntimeException('Nel vecchio sito non c\'è più.');
        }
        $suo = preg_match('/filename\*=UTF-8\'\'([^;]+)/i', $r->intestazione('content-disposition'), $m) ? rawurldecode($m[1])
            : (preg_match('/filename="?([^";]+)/i', $r->intestazione('content-disposition'), $m) ? $m[1] : rawurldecode(basename((string) parse_url($r->url, PHP_URL_PATH))));
        $nome = Html::piano(Html::utf8($nome ?: $suo));
        $est = fn ($n) => preg_match('/\.([a-z0-9]{2,5})$/i', $n, $m) ? strtolower($m[1]) : null;
        if (! $est($nome) && $est($suo)) {
            $nome .= '.'.$est($suo);
        }
        $nome = preg_replace('#[\\\\/:*?"<>|\x00-\x1f]+#u', '-', $nome) ?: 'file';
        $temp = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($temp, $r->corpo);
        $file = new UploadedFile($temp, $nome, null, null, true);
        $v = Validator::make(['file' => $file], ['file' => $immagine ? ArchivioSito::REGOLE_IMMAGINE : ArchivioSito::REGOLE]);
        if ($v->fails()) {
            @unlink($temp);
            throw new RuntimeException($immagine ? 'Il formato non è ammesso.' : 'Il tipo di file non è ammesso.');
        }

        return [$file, $nome];
    }

    /** I collegamenti del vecchio sito portano ora alle pagine copiate e, se ingrandiscono un'immagine, alla sua copia. */
    private function collega(Importazione $i): void
    {
        $voci = $i->voci()->where('stato', 'copiata')->with('contenuto', 'nelMinisito')->limit(5)->get();
        if ($voci->isEmpty()) {
            $i->update(['stato' => 'finita']);

            return;
        }
        foreach ($voci as $v) {
            $c = $v->nuovo();
            if ($c?->testo) {
                $note = [];
                $testo = preg_replace_callback('/(<a\b[^>]*\bhref=")([^"]+)("[^>]*>)(?=(?:\s*<img\b[^>]*\bsrc="([^"]+)")?)/i', function ($m) use ($i, $c, &$note) {
                    $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5);
                    if (! preg_match('#^https?://#i', $url)) {
                        return $m[0];
                    }
                    $r = Reindirizzamento::trova(preg_replace('/#.*$/', '', $url), $i);
                    $nuovo = match (true) {
                        (bool) $r?->contenuto => '/'.$r->contenuto->tipo('percorso').'/'.$r->contenuto->slug,
                        // L'indirizzo ufficiale vale sia dal sito della scuola sia dal dominio del minisito.
                        (bool) $r?->nelMinisito => $r->nelMinisito->minisito->canonico($r->nelMinisito->percorso),
                        (bool) $r?->file => $r->file->indirizzo,
                        // L'immagine grande che si apre toccando quella piccola. Se non si può copiare si apre quella già copiata.
                        (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', (string) parse_url($url, PHP_URL_PATH)) => (Html::stessoSito($url, $i->indirizzo) ? $this->immagine($i, $url, '', $c->titolo, Str::limit('Dal sito '.$i->host, 100, ''), $note)?->indirizzo : null)
                            ?? (isset($m[4]) ? html_entity_decode($m[4], ENT_QUOTES | ENT_HTML5) : null),
                        default => null,
                    };

                    return $nuovo ? $m[1].e($nuovo).$m[3] : $m[0];
                }, $c->testo);
                if ($testo !== $c->testo) {
                    // Non è una modifica di chi scrive: niente versione precedente da conservare.
                    $c::withoutEvents(fn () => $c->update(['testo' => $testo]));
                }
            }
            $v->update(['stato' => 'collegata'] + (empty($note) ? [] : ['nota' => Str::limit(trim($v->nota.' '.implode(' ', array_unique($note))), 490)]));
            unset($note);
        }
    }

    /** Pubblica le bozze di questa importazione. */
    public function pubblica(Importazione $i): int
    {
        return $this->contenuti($i)->where('stato', 'bozza')->when(! $i->minisito_id, fn ($x) => $x->where(fn ($q) => $q->where('tipo', '!=', 'evento')->orWhereNotNull('inizio')))->get()->each->update(['stato' => 'pubblicato'])->count();
    }

    /** Toglie quello che è stato copiato, tranne ciò che qualcuno ha poi modificato o pubblicato a mano. @return array{int, int} tolti, tenuti */
    public function annulla(Importazione $i): array
    {
        $tolti = $tenuti = 0;
        foreach ($this->contenuti($i)->withCount('versioni')->get() as $c) {
            if ($c->versioni_count || $c->proposta) {
                $tenuti++;

                continue;
            }
            if ($c instanceof Contenuto) {
                $c->file()->get()->each(fn ($f) => $this->archivio->elimina($f));
            }
            $c->forceDelete();
            $tolti++;
        }
        Reindirizzamento::where('importazione_id', $i->id)->whereNotNull('file_id')->with('file')->get()
            ->each(fn ($r) => $r->file && $r->file->contenuto_id === null && ($i->minisito_id ? ! $i->minisito?->usi($r->file) : $this->archivio->usi($r->file)->isEmpty()) ? $this->archivio->elimina($r->file) : null);
        $i->delete();

        return [$tolti, $tenuti];
    }

    private function contenuti(Importazione $i): Builder
    {
        if ($i->minisito_id) {
            return MinisitoContenuto::where('minisito_id', $i->minisito_id)->whereIn('id', $i->voci()->reorder()->whereNotNull('minisito_contenuto_id')->select('minisito_contenuto_id'));
        }

        return Contenuto::where(fn ($q) => $q->whereIn('id', $i->voci()->reorder()->whereNotNull('contenuto_id')->select('contenuto_id'))->orWhereIn('id', $i->sezioni ?? []));
    }

    private static function data(?string $d): ?Carbon
    {
        $c = $d ? rescue(fn () => Carbon::parse($d), null, false) : null;

        return $c && $c->year >= 1995 && $c->year < 2100 ? $c : null;
    }
}
