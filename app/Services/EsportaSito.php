<?php

namespace App\Services;

use App\Models\Circolare;
use App\Models\Sito\Argomento;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\Sito\Voce;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Copia del sito, o di un solo minisito, da conservare o portare altrove: archivio ZIP completo oppure file per WordPress. */
class EsportaSito
{
    /** In WordPress i numeri degli allegati non devono coincidere con quelli dei contenuti. */
    private const ALLEGATI = 1000000;

    private const CIRCOLARI = 2000000;

    public function __construct(private SitoAperto $aperto, private Sito $sito) {}

    /** Pubblicati e aperti a tutti, oppure anche bozze e contenuti riservati. Il cestino resta fuori. */
    private function contenuti(bool $tutto): Builder
    {
        return ($tutto ? Contenuto::query() : Contenuto::visibili(null))->with(['copertina', 'argomenti', 'allegati', 'galleria', 'genitore'])->orderBy('id');
    }

    private function minisiti(bool $tutto, ?Minisito $m = null): Collection
    {
        return ($m ? Minisito::whereKey($m->id) : ($tutto ? Minisito::query() : Minisito::visibili()))->with(['contenuti' => fn ($q) => $tutto ? $q->orderBy('id') : $q->inLinea()->orderBy('id')])->orderBy('id')->get();
    }

    /** @return Collection<int, File> */
    private function file(bool $tutto, ?Minisito $m = null): Collection
    {
        if ($m) {
            // Senza bozze: solo i file che compaiono in ciò che si esporta.
            $suoi = $m->contenuti()->inLinea()->get();
            $testi = $suoi->pluck('testo')->push(json_encode([$m->testata, $m->menu, $m->piede], JSON_UNESCAPED_SLASHES))->implode(' ');
            preg_match_all('#/file/(\d+)/#', $testi, $citati);
            $id = [...$citati[1], ...$suoi->pluck('copertina_id'), ...$suoi->pluck('allegato_id'), $m->logo_id, $m->copertina_id, ...$m->giochi()->inLinea()->get()->flatMap(fn ($g) => $g->immagini())];

            return File::where('minisito_id', $m->id)->when(! $tutto, fn ($q) => $q->whereIn('id', array_unique(array_filter($id))))->orderBy('id')->get()->keyBy('id');
        }
        $tutti = File::with(['contenuto', 'minisito'])->orderBy('id')->get();

        return $tutti->filter(fn (File $f) => $tutto ? ! $f->contenuto?->trashed() && ! $f->minisito?->trashed() : $f->vede(null))->keyBy('id');
    }

    /** @return array{contenuti: int, file: int, byte: int} */
    public function conteggi(?Minisito $m = null): array
    {
        $file = $this->file(false, $m);

        return ['contenuti' => $m ? $m->contenuti()->inLinea()->count() : $this->contenuti(false)->count() + $this->sito->circolari()->count(), 'file' => $file->count(), 'byte' => (int) $file->sum('dimensione')];
    }

    /** Il testo principale seguito dai campi propri del tipo, ognuno con il suo titolo. */
    private function testo(Contenuto $c): string
    {
        $x = (string) $c->testo;
        foreach ($this->aperto->contenuto($c)['campi'] as $k => $v) {
            $campo = $c->tipo('campi')[$k];
            $corpo = match (true) {
                $campo['tipo'] === 'editor' => $c->dato($k),
                in_array($campo['tipo'], ['contenuto', 'contenuti'], true) => '<ul>'.implode('', array_map(fn ($r) => '<li><a href="'.e($r['url']).'">'.e($r['titolo']).'</a></li>', $v)).'</ul>',
                $campo['tipo'] === 'url' => '<p><a href="'.e($v).'">'.e($v).'</a></p>',
                is_scalar($v) => '<p>'.nl2br(e($v)).'</p>',
                default => null,
            };
            $x .= $corpo ? "\n<h2>".e($campo['nome'])."</h2>\n$corpo" : '';
        }

        return $x;
    }

    private static function nomeFile(File $f): string
    {
        $est = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($f->nome, PATHINFO_EXTENSION)));

        return "file/{$f->id}-".(Str::slug(pathinfo($f->nome, PATHINFO_FILENAME)) ?: 'file').($est ? ".$est" : '');
    }

    // --- Archivio ZIP

    /** @return string percorso del file provvisorio, da cancellare dopo l'invio */
    public function zip(bool $tutto, ?Minisito $solo = null): string
    {
        $dir = storage_path('app/private/temporanei');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        // Un invio interrotto può aver lasciato indietro una copia.
        foreach (glob("$dir/sito-*.zip") ?: [] as $vecchio) {
            if (filemtime($vecchio) < time() - 7200) {
                @unlink($vecchio);
            }
        }
        $uscita = "$dir/sito-".Str::random(32).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($uscita, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Non è stato possibile creare l\'archivio.');
        }
        $file = $this->file($tutto, $solo);
        $nomi = $file->map(self::nomeFile(...));
        // Nelle pagine i file si aprono dalla copia, non dal sito.
        $locale = fn (string $html, int $su) => preg_replace_callback('~(src|href)="(?:'.preg_quote(url('/'), '~').')?/(?:file|miniature)/(\d+)(?:/[^"]*)?"~i', fn ($m) => isset($nomi[(int) $m[2]]) ? $m[1].'="'.str_repeat('../', $su).$nomi[(int) $m[2]].'"' : $m[0], SitoAperto::completo($html));

        $elenco = [];
        $dati = ['formato' => 'registro-elettronico/sito', 'versione' => 1, 'esportato' => now()->toIso8601String(), 'con_bozze_e_riservati' => $tutto, 'scuola' => $this->aperto->scuola()] + ($solo ? [] : ['argomenti' => Argomento::orderBy('nome')->get()->map(fn ($a) => ['nome' => $a->nome, 'slug' => $a->slug])->all(), 'menu' => $this->menu($tutto)]);
        foreach ($solo ? [] : $this->contenuti($tutto)->lazy(100) as $c) {
            $pagina = 'pagine/'.$c->tipo.'/'.$c->slug.'.html';
            $allegati = $c->allegati->concat($c->galleria)->filter(fn ($f) => isset($nomi[$f->id]));
            $dati['contenuti'][] = $this->aperto->contenuto($c) + ['slug' => $c->slug, 'pagina_superiore' => $c->genitore_id, 'stato' => $c->stato, 'visibile_a' => $c->visibilita, 'dal' => $c->dal?->toIso8601String(), 'al' => $c->al?->toIso8601String(), 'copia' => $pagina];
            $zip->addFromString($pagina, $this->pagina($c->titolo, ($c->copertina && isset($nomi[$c->copertina_id]) ? '<p><img src="../../'.$nomi[$c->copertina_id].'" alt="'.e($c->copertina->descrizione).'"></p>' : '').($c->sommario ? '<p><strong>'.e($c->sommario).'</strong></p>' : '').$locale($this->testo($c), 2)
                .($allegati->isEmpty() ? '' : '<h2>File</h2><ul>'.$allegati->map(fn ($f) => '<li><a href="../../'.$nomi[$f->id].'">'.e($f->titolo).'</a></li>')->implode('').'</ul>')));
            $elenco[] = [$c->tipo('nome'), $c->titolo, $c->categoria, $c->data?->format('d/m/Y'), $c->stato, $c->visibilita, $c->url, $pagina];
        }
        foreach ($solo ? [] : $this->sito->circolari()->with('allegati')->get() as $c) {
            $cartella = "circolari/{$c->id}";
            $allegati = [];
            foreach ($c->allegati as $a) {
                if (Storage::exists($a->percorso)) {
                    $allegati[] = $nome = "$cartella/{$a->id}-".(Str::slug(pathinfo($a->nome, PATHINFO_FILENAME)) ?: 'allegato').'.'.preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($a->nome, PATHINFO_EXTENSION)));
                    $this->aggiungi($zip, $nome, $a->percorso);
                }
            }
            $dati['circolari'][] = $this->aperto->circolare($c) + ['copia' => "$cartella/circolare.html"];
            $zip->addFromString("$cartella/circolare.html", $this->pagina($c->protocollo.': '.$c->titolo, $locale((string) $c->testo, 2).($allegati ? '<h2>Allegati</h2><ul>'.implode('', array_map(fn ($n) => '<li><a href="'.basename($n).'">'.e(basename($n)).'</a></li>', $allegati)).'</ul>' : '')));
            $elenco[] = ['Circolare', $c->protocollo.': '.$c->titolo, null, $c->pubblicata_il->format('d/m/Y'), 'pubblicato', 'tutti', route('sito.circolare', $c), "$cartella/circolare.html"];
        }
        foreach ($this->minisiti($tutto, $solo) as $m) {
            $pagine = [];
            foreach ($m->contenuti as $c) {
                $c->setRelation('minisito', $m);
                $nome = "minisiti/{$m->slug}/{$c->tipo}-{$c->slug}.html";
                $zip->addFromString($nome, $this->pagina($c->titolo, (isset($nomi[$c->copertina_id]) ? '<p><img src="../../'.$nomi[$c->copertina_id].'" alt="'.e($file[$c->copertina_id]->descrizione).'"></p>' : '').($c->firma ? '<p>Di '.e($c->firma).'</p>' : '').$locale((string) $c->testo, 2).(isset($nomi[$c->allegato_id]) ? '<p><a href="../../'.$nomi[$c->allegato_id].'">Apri il PDF</a></p>' : '')));
                $pagine[] = ['tipo' => $c->tipo, 'titolo' => $c->titolo, 'slug' => $c->slug, 'stato' => $c->stato, 'data' => $c->pubblicato_il?->toIso8601String(), 'sommario' => $c->sommario, 'copertina' => $nomi[$c->copertina_id] ?? null, 'firma' => $c->firma, 'rubrica' => $c->rubrica['nome'] ?? null, 'pdf' => $nomi[$c->allegato_id] ?? null, 'testo_html' => SitoAperto::completo($c->testo), 'copia' => $nome];
                $elenco[] = ['Minisito '.$m->nome, $c->titolo, $c->rubrica['nome'] ?? null, ($c->pubblicato_il ?? $c->updated_at)?->format('d/m/Y'), $c->stato, 'tutti', $m->canonico($c->percorso), $nome];
            }
            $dati['minisiti'][] = ['nome' => $m->nome, 'slug' => $m->slug, 'tema' => $m->tema, 'rubriche' => $m->rubriche, 'colori' => $m->colori, 'menu' => $m->menu, 'testata' => $m->testata, 'piede' => $m->piede, 'pagine' => $pagine, 'giochi' => $m->giochi()->when(! $tutto, fn ($q) => $q->inLinea())->get()->map(fn ($g) => ['tipo' => $g->tipo, 'titolo' => $g->titolo, 'slug' => $g->slug, 'istruzioni' => $g->istruzioni, 'dati' => $g->dati])->all()];
        }
        foreach ($file as $f) {
            $presente = Storage::exists($f->percorso);
            $dati['file'][] = SitoAperto::file($f) + ['descrizione' => $f->descrizione, 'cartella' => $f->cartella, 'copia' => $presente ? $nomi[$f->id] : null];
            if ($presente) {
                $this->aggiungi($zip, $nomi[$f->id], $f->percorso);
            }
        }
        $zip->addFromString('sito.json', (string) json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE));
        $zip->addFromString('elenco.csv', $this->csv([['Tipo', 'Titolo', 'Categoria', 'Data', 'Stato', 'Visibile a', 'Indirizzo', 'Copia'], ...$elenco]));
        $zip->addFromString('leggimi.txt', implode("\r\n", $solo ? ['Copia del minisito '.$solo->nome.', '.$solo->canonico(), 'Creata il '.now()->format('d/m/Y H:i').($tutto ? ', con le bozze' : ', solo contenuti pubblicati'), '',
            'elenco.csv   tutti i contenuti, da aprire con un foglio di calcolo', 'minisiti/    ogni contenuto in una pagina da aprire con il browser', 'file/        immagini e documenti', 'sito.json    gli stessi dati, con aspetto, menu e giochi, per un altro programma', ''] : ['Copia del sito '.url('/'), 'Creata il '.now()->format('d/m/Y H:i').($tutto ? ', con bozze e contenuti riservati: conservala con cura' : ', solo contenuti pubblici'), '',
                'elenco.csv   tutti i contenuti, da aprire con un foglio di calcolo', 'pagine/      ogni contenuto in una pagina da aprire con il browser', 'circolari/   le circolari pubblicate sul sito, con gli allegati', 'minisiti/    le pagine dei minisiti', 'file/        immagini e documenti',
                'sito.json    gli stessi dati per un altro programma', '', 'Non comprende albo online e amministrazione trasparente, che stanno nel protocollo.', '']));
        if (! $zip->close()) {
            @unlink($uscita);
            throw new RuntimeException('Non è stato possibile completare l\'archivio: controlla lo spazio libero sul server.');
        }

        return $uscita;
    }

    /** Il file entra dal disco, senza passare dalla memoria; foto e PDF sono già compressi. */
    private function aggiungi(ZipArchive $zip, string $nome, string $percorso): void
    {
        $zip->addFile(Storage::path($percorso), $nome);
        $zip->setCompressionName($nome, preg_match('/\.(jpe?g|png|gif|webp|pdf|zip|mp3|docx|xlsx|pptx|od[tsp])$/i', $nome) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE);
    }

    private function pagina(string $titolo, string $corpo): string
    {
        return '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($titolo).'</title><style>body{font:1rem/1.6 sans-serif;max-width:50rem;margin:2rem auto;padding:0 1rem}img{max-width:100%;height:auto}</style></head><body><h1>'.e($titolo)."</h1>\n$corpo\n</body></html>";
    }

    private function csv(array $righe): string
    {
        $h = fopen('php://temp', 'r+');
        foreach ($righe as $r) {
            // Un titolo che comincia con = non deve diventare una formula.
            fputcsv($h, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v, $r), ';', '"', '');
        }
        rewind($h);

        return "\u{FEFF}".stream_get_contents($h);
    }

    private function menu(bool $tutto): array
    {
        $voce = fn (Voce $v) => ['nome' => $v->nome, 'url' => $v->contenuto_id ? $v->contenuto?->url : ($v->url ? url($v->url) : null)];
        $visibile = fn (Voce $v) => $tutto || ($v->visibile && (! $v->contenuto_id || $v->contenuto?->vede(null)));

        return Voce::whereNull('genitore_id')->with(['contenuto', 'voci.contenuto'])->orderBy('ordine')->get()->filter($visibile)->map(fn ($v) => $voce($v) + ['voci' => $v->voci->filter($visibile)->map($voce)->values()->all()])->values()->all();
    }

    // --- WordPress

    /** File WXR da caricare con "Strumenti, Importa, WordPress": le immagini le scarica WordPress dal sito in linea. */
    public function wordpress(bool $tutto, ?Minisito $m = null): string
    {
        if ($m) {
            return $this->minisitoPerWordpress($m, $tutto);
        }
        $file = $this->file($tutto);
        $voci = [];
        $usati = [];
        foreach ($this->contenuti($tutto)->lazy(100) as $c) {
            $articolo = in_array($c->tipo, ['notizia', 'evento'], true);
            foreach ($c->allegati->concat($c->galleria)->push($c->copertina)->filter() as $f) {
                $usati[$f->id] ??= $c->id;
            }
            $allegati = $c->allegati->isEmpty() ? '' : "\n<h2>Allegati</h2>\n<ul>".$c->allegati->map(fn ($f) => '<li><a href="'.e(url($f->indirizzo)).'">'.e($f->titolo).'</a></li>')->implode('').'</ul>';
            $foto = $c->galleria->map(fn ($f) => '<p><img src="'.e(url($f->indirizzo)).'" alt="'.e($f->descrizione).'"></p>')->implode('');
            $voci[] = [
                'id' => $c->id, 'tipo' => $articolo ? 'post' : 'page', 'titolo' => $c->titolo, 'url' => $c->url, 'slug' => $c->slug, 'sommario' => $c->sommario, 'data' => $c->data, 'padre' => $articolo ? 0 : (int) $c->genitore_id,
                'testo' => SitoAperto::completo(($c->periodo ? '<p><strong>'.e($c->periodo).'</strong></p>' : '').$this->testo($c).$allegati.$foto),
                'stato' => $c->stato !== 'pubblicato' ? 'draft' : ($c->visibilita === 'tutti' && ! $c->scaduto() ? 'publish' : 'private'), 'copertina' => $c->copertina_id && isset($file[$c->copertina_id]) ? self::ALLEGATI + $c->copertina_id : null,
                'categorie' => $articolo ? array_unique(array_filter([$c->tipo('plurale'), $c->categoria])) : [], 'etichette' => $articolo ? $c->argomenti->pluck('nome')->all() : [],
            ];
        }
        foreach ($this->sito->circolari()->with('allegati')->get() as $c) {
            /** @var Circolare $c */
            $allegati = $c->allegati->isEmpty() ? '' : "\n<h2>Allegati</h2>\n<ul>".$c->allegati->map(fn ($a) => '<li><a href="'.e(route('sito.circolare.allegato', [$c, $a])).'">'.e($a->nome).'</a></li>')->implode('').'</ul>';
            $voci[] = ['id' => self::CIRCOLARI + $c->id, 'tipo' => 'post', 'titolo' => $c->protocollo.': '.$c->titolo, 'url' => route('sito.circolare', $c), 'slug' => 'circolare-'.$c->id, 'sommario' => null, 'data' => $c->pubblicata_il, 'padre' => 0, 'testo' => SitoAperto::completo($c->testo).$allegati, 'stato' => 'publish', 'copertina' => null, 'categorie' => ['Circolari'], 'etichette' => []];
        }
        foreach ($file->whereNull('minisito_id') as $f) {
            $voci[] = self::allegato($f, $usati[$f->id] ?? 0);
        }

        return self::wxr($voci, impostazione('istituto_nome', 'La nostra scuola'), url('/'));
    }

    /** Le rubriche del giornalino diventano categorie; aspetto, menu e giochi non hanno un corrispondente. */
    private function minisitoPerWordpress(Minisito $m, bool $tutto): string
    {
        $file = $this->file($tutto, $m);
        $voci = [];
        $usati = [];
        foreach ($m->contenuti()->when(! $tutto, fn ($q) => $q->inLinea())->orderBy('id')->get() as $c) {
            $c->setRelation('minisito', $m);
            $articolo = in_array($c->tipo, ['notizia', 'numero'], true);
            $pdf = $file[$c->allegato_id] ?? null;
            foreach (array_filter([$c->copertina_id, $c->allegato_id]) as $id) {
                $usati[$id] ??= $c->id;
            }
            $voci[] = [
                'id' => $c->id, 'tipo' => $articolo ? 'post' : 'page', 'titolo' => $c->titolo, 'url' => $m->canonico($c->percorso), 'slug' => $c->slug, 'sommario' => $c->sommario, 'data' => $c->pubblicato_il ?? $c->created_at, 'padre' => 0,
                'testo' => ($c->firma ? '<p><em>Di '.e($c->firma)."</em></p>\n" : '').SitoAperto::completo($c->testo).($pdf ? "\n<p><a href=\"".e(url($pdf->indirizzo)).'">Apri il PDF</a></p>' : ''),
                'stato' => $c->inLinea() ? 'publish' : 'draft', 'copertina' => isset($file[$c->copertina_id]) ? self::ALLEGATI + $c->copertina_id : null,
                'categorie' => $articolo ? array_filter([$c->tipo === 'numero' ? 'Numeri' : ($c->rubrica['nome'] ?? null)]) : [], 'etichette' => [],
            ];
        }
        foreach ($file as $f) {
            $voci[] = self::allegato($f, $usati[$f->id] ?? 0);
        }

        return self::wxr($voci, $m->nome, $m->canonico());
    }

    /** @return array<string, mixed> */
    private static function allegato(File $f, int $padre): array
    {
        return ['id' => self::ALLEGATI + $f->id, 'tipo' => 'attachment', 'titolo' => $f->titolo, 'url' => url($f->indirizzo), 'slug' => 'file-'.$f->id, 'sommario' => $f->descrizione, 'data' => $f->created_at, 'padre' => $padre, 'testo' => '', 'stato' => 'inherit', 'copertina' => null, 'categorie' => [], 'etichette' => [], 'file' => url($f->indirizzo), 'descrizione' => $f->descrizione];
    }

    private static function wxr(array $voci, string $nome, string $indirizzo): string
    {
        return view('sito.wordpress', ['nome' => $nome, 'indirizzo' => $indirizzo, 'voci' => $voci, 'categorie' => collect($voci)->pluck('categorie')->flatten()->unique()->values(), 'etichette' => collect($voci)->pluck('etichette')->flatten()->unique()->values()])->render();
    }
}
