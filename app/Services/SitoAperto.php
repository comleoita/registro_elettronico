<?php

namespace App\Services;

use App\Models\Circolare;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Sito\Argomento;
use App\Models\Sito\Contatto;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Services\Aule\DoveSiTrova;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Il sito letto da altri programmi: mappa, feed, calendario, dati aperti e dati strutturati.
 *
 * Vale solo ciò che vede chiunque, anche se la richiesta arriva da una persona collegata.
 * L'albo online resta fuori: il Garante chiede che i suoi atti non finiscano nei motori di ricerca.
 * La trasparenza invece deve essere trovabile (art. 9 del D.Lgs. 33/2013).
 */
class SitoAperto
{
    public const FEED = ['notizie' => 'Notizie', 'eventi' => 'Eventi', 'circolari' => 'Circolari', 'trasparenza' => 'Amministrazione trasparente'];

    public const DATI = ['scuola' => 'Dati della scuola', 'contenuti' => 'Notizie, eventi, pagine e servizi', 'circolari' => 'Circolari', 'trasparenza' => 'Documenti di Amministrazione trasparente'];

    /** Le schede delle persone restano sul sito ma non si offrono in blocco. */
    private const NON_IN_BLOCCO = ['persona'];

    public function __construct(private Sito $sito) {}

    /** @return Collection<int, Pubblicazione> */
    private function trasparenza()
    {
        return Pubblicazione::where('dove', 'trasparenza')->inCorso()->whereNull('annullata_il')
            ->whereHas('registrazione', fn ($q) => $q->where('riservata', false)->orWhere('riservata_fino', '<', today()->format('Y-m-d')))->with('registrazione.documenti')->when(! modulo('protocollo'), fn ($q) => $q->whereRaw('1 = 0'))->orderByDesc('dal')->orderByDesc('id');
    }

    /** I collegamenti interni dei testi diventano completi: fuori dal sito quelli abbreviati non si aprono. */
    public static function completo(?string $html): string
    {
        return (string) preg_replace('~\b(src|href)="/(?!/)~i', '$1="'.url('/').'/', (string) $html);
    }

    /** Un testo per XML: senza i caratteri di controllo che lo renderebbero illeggibile. */
    public static function xml(?string $t): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub((string) $t));
    }

    // --- Mappa

    /** @return Collection<int, array{string, ?Carbon}> */
    public function mappa(): Collection
    {
        $contenuti = Contenuto::visibili(null)->get();
        $circolari = $this->sito->circolari()->get();
        $atti = $this->trasparenza()->get();
        $elenchi = $contenuti->groupBy('tipo')->filter(fn ($g, $t) => ! in_array($t, ['pagina', 'evento', 'servizio'], true))->map(fn ($g, $t) => [url(config("sito.tipi.$t.percorso")), $g->max('updated_at')])->values();
        $argomenti = Argomento::whereHas('contenuti', fn ($q) => $q->whereIn('sito_contenuti.id', $contenuti->modelKeys()))->get();

        return collect(config('sito.sezioni'))->map(fn ($s) => [url($s[1]), null])->values()->prepend([url('/'), null])
            ->concat($elenchi)
            ->concat([[route('sito.eventi'), null], [route('sito.dati'), null]])
            ->concat($argomenti->map(fn ($a) => [route('sito.argomento', $a->slug), null]))
            ->concat($contenuti->map(fn ($c) => [$c->url, $c->updated_at]))
            ->concat($this->sito->attivita()->get()->map(fn ($a) => [route('sito.attivita', $a), $a->updated_at]))
            ->concat($circolari->isEmpty() ? [] : [[route('sito.circolari'), $circolari->max('pubblicata_il')]])
            ->concat($circolari->map(fn ($c) => [route('sito.circolare', $c), $c->pubblicata_il]))
            ->concat(Contatto::visibili()->get()->map(fn ($c) => [$c->indirizzo(), $c->updated_at]))
            ->concat($this->sito->mostra('numeri') ? [[route('sito.numeri'), null]] : [])
            ->concat(app(DoveSiTrova::class)->pubblico() ? [[route('sito.dove'), null]] : [])
            ->concat(modulo('protocollo') ? [[route('sito.trasparenza'), null]] : [])
            ->concat($atti->groupBy('voce')->map(fn ($g, $voce) => [route('sito.trasparenza', Str::slug($voce)), $g->max('updated_at')])->values())
            ->concat(Minisito::visibili()->where('dominio_principale', false)->get()->map(fn ($m) => [$m->url(), $m->updated_at]))
            ->unique(fn ($x) => $x[0])->values();
    }

    // --- Feed

    /** @return Collection<int, array<string, mixed>> le novità più recenti, di un solo genere o di un argomento */
    public function novita(?string $quale = null, ?Argomento $argomento = null): Collection
    {
        $tipi = match ($quale) {
            'notizie' => ['notizia'], 'eventi' => ['evento'], null => $argomento ? null : ['notizia', 'evento'], default => []
        };
        $voci = $tipi === [] ? collect() : Contenuto::visibili(null)->with(['copertina', 'argomenti'])->when($tipi, fn ($q) => $q->whereIn('tipo', $tipi))
            ->when($argomento, fn ($q) => $q->whereHas('argomenti', fn ($a) => $a->whereKey($argomento->id)))->recenti()->limit(30)->get()->map(fn ($c) => [
                'titolo' => $c->titolo, 'url' => $c->url, 'sommario' => ($c->periodo ? $c->periodo.'. ' : '').$c->abstract, 'testo' => self::completo($c->testo), 'data' => $c->data,
                'categorie' => array_values(array_filter([$c->categoria, ...$c->argomenti->pluck('nome')])), 'immagine' => $c->copertina,
            ]);
        if (! $argomento && in_array($quale, [null, 'circolari'], true)) {
            $voci = $voci->concat($this->sito->circolari()->limit(30)->get()->map(fn ($c) => [
                'titolo' => $c->protocollo.': '.$c->titolo, 'url' => route('sito.circolare', $c), 'sommario' => 'Per: '.mb_strtolower($c->pubblico), 'testo' => self::completo($c->testo), 'data' => $c->pubblicata_il, 'categorie' => ['Circolari'], 'immagine' => null,
            ]));
        }
        if ($quale === 'trasparenza') {
            $voci = $this->trasparenza()->limit(30)->get()->map(fn ($p) => ['titolo' => $p->titolo, 'url' => $p->indirizzo, 'id' => $p->indirizzo.'#'.$p->id, 'sommario' => $p->voce, 'testo' => '', 'data' => $p->dal, 'categorie' => [$p->voce], 'immagine' => null]);
        }

        return $voci->sortByDesc('data')->take(30)->values();
    }

    // --- Dati aperti

    /** @return array<string, mixed> */
    public function scuola(): array
    {
        $s = $this->sito->scuola();

        return array_filter([
            'nome' => $s['nome'], 'tipo' => $s['tipo'], 'comune' => $s['citta'], 'codice_meccanografico' => impostazione('istituto_codice'), 'indirizzo' => impostazione('istituto_indirizzo'), 'telefono' => impostazione('istituto_telefono'),
            'email' => impostazione('istituto_email'), 'pec' => impostazione('istituto_pec'), 'sito' => url('/'), 'numeri' => $this->sito->mostra('numeri') ? $this->sito->numeri() : null, 'social' => $this->sito->sociali() ?: null,
        ]);
    }

    public function contenutiInBlocco(?string $tipo = null, ?Carbon $dopo = null)
    {
        return Contenuto::visibili(null)->whereNotIn('tipo', self::NON_IN_BLOCCO)->with(['copertina', 'argomenti', 'allegati', 'galleria'])
            ->when($tipo, fn ($q) => $q->where('tipo', $tipo))->when($dopo, fn ($q) => $q->where('updated_at', '>=', $dopo))->recenti();
    }

    /** @return list<string> */
    public static function tipiInBlocco(): array
    {
        return array_values(array_diff(array_keys(config('sito.tipi')), self::NON_IN_BLOCCO));
    }

    /** @return array<string, mixed> */
    public static function file(File $f): array
    {
        return array_filter(['nome' => $f->nome, 'titolo' => $f->titolo, 'tipo' => $f->mime, 'byte' => $f->dimensione, 'url' => url($f->indirizzo)]);
    }

    /** Un contenuto con tutti i suoi campi, sempre nello stesso ordine e con date ISO 8601. @return array<string, mixed> */
    public function contenuto(Contenuto $c): array
    {
        $campi = [];
        foreach ($c->tipo('campi') as $k => $campo) {
            if (($v = $c->dato($k)) === null || $v === '' || $v === []) {
                continue;
            }
            $campi[$k] = match ($campo['tipo']) {
                // Solo i collegati che vede chiunque.
                'contenuto', 'contenuti' => Contenuto::visibili(null)->whereIn('id', (array) $v)->get()->map(fn ($x) => ['titolo' => $x->titolo, 'url' => $x->url])->all(),
                'editor' => self::completo($v),
                'indirizzo' => $c->indirizzoStudi()?->nome,
                default => $v,
            };
        }

        return [
            'id' => $c->id, 'tipo' => $c->tipo, 'titolo' => $c->titolo, 'url' => $c->url, 'categoria' => $c->categoria, 'argomenti' => $c->argomenti->pluck('nome')->all(), 'sommario' => $c->abstract, 'testo_html' => self::completo($c->testo),
            'pubblicato' => $c->data?->toIso8601String(), 'modificato' => $c->updated_at?->toIso8601String(), 'inizio' => $c->inizio?->toIso8601String(), 'fine' => $c->fine?->toIso8601String(),
            'immagine' => $c->copertina ? self::file($c->copertina) : null, 'allegati' => $c->allegati->map(self::file(...))->all(), 'galleria' => $c->galleria->map(self::file(...))->all(), 'campi' => (object) $campi,
        ];
    }

    /** @return array<string, mixed> */
    public function circolare(Circolare $c): array
    {
        return [
            'id' => $c->id, 'numero' => $c->protocollo, 'titolo' => $c->titolo, 'url' => route('sito.circolare', $c), 'pdf' => route('sito.circolare.pdf', $c), 'pubblicata' => $c->pubblicata_il->toIso8601String(), 'rivolta_a' => $c->pubblico,
            'testo_html' => self::completo($c->testo), 'allegati' => $c->allegati->map(fn ($a) => ['nome' => $a->nome, 'url' => route('sito.circolare.allegato', [$c, $a])])->all(),
        ];
    }

    public function circolari()
    {
        return $this->sito->circolari()->with('allegati');
    }

    public function atti()
    {
        return $this->trasparenza();
    }

    /** @return array<string, mixed> */
    public function atto(Pubblicazione $p): array
    {
        return ['id' => $p->id, 'titolo' => $p->titolo, 'sezione' => $p->voce, 'dal' => $p->dal->toDateString(), 'al' => $p->al->toDateString(), 'url' => $p->indirizzo, 'documenti' => $p->file()->map(fn ($d) => ['nome' => $d->nome, 'url' => route('sito.atto', [$p, $d])])->all()];
    }

    // --- Calendario

    /** Gli eventi in formato iCalendar, per Google Calendar, Outlook e simili: da un anno fa in poi. */
    public function calendario(): string
    {
        $riga = function (string $nome, string $valore): string {
            // Lo standard vuole righe di 75 byte al massimo, senza spezzare le lettere accentate.
            $r = $nome.':'.$valore;
            $fuori = '';
            while (strlen($r) > 73) {
                $pezzo = mb_strcut($r, 0, 73);
                $fuori .= $pezzo."\r\n ";
                $r = substr($r, strlen($pezzo));
            }

            return $fuori.$r."\r\n";
        };
        $testo = fn (?string $t) => str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], self::xml($t));
        $host = parse_url(url('/'), PHP_URL_HOST) ?: 'registro';
        $x = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Registro elettronico//Eventi della scuola//IT\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n".$riga('X-WR-CALNAME', $testo(impostazione('istituto_nome', 'Scuola')))
            ."BEGIN:VTIMEZONE\r\nTZID:Europe/Rome\r\nBEGIN:DAYLIGHT\r\nTZOFFSETFROM:+0100\r\nTZOFFSETTO:+0200\r\nTZNAME:CEST\r\nDTSTART:19700329T020000\r\nRRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU\r\nEND:DAYLIGHT\r\n"
            ."BEGIN:STANDARD\r\nTZOFFSETFROM:+0200\r\nTZOFFSETTO:+0100\r\nTZNAME:CET\r\nDTSTART:19701025T030000\r\nRRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU\r\nEND:STANDARD\r\nEND:VTIMEZONE\r\n";
        $eventi = Contenuto::visibili(null)->where('tipo', 'evento')->whereNotNull('inizio')->whereRaw('coalesce(fine, inizio) >= ?', [now()->subYear()->toDateTimeString()])->orderBy('inizio')->limit(500)->get();
        foreach ($eventi as $c) {
            $giorni = array_values(array_intersect(range(1, 7), array_map('intval', (array) $c->dato('giorni'))));
            $inizio = $c->inizio->copy();
            $fine = $c->fine?->copy();
            $ripete = $giorni && $fine && ! $fine->isSameDay($inizio);
            if ($ripete) {
                // La prima data deve cadere in uno dei giorni scelti; ogni incontro finisce nello stesso giorno.
                $primo = $c->giorni($inizio, $fine)[0] ?? null;
                if (! $primo) {
                    continue;
                }
                $ultimo = $fine->copy()->endOfDay();
                $inizio = $primo->copy()->setTimeFrom($inizio);
                $fine = $primo->copy()->setTimeFrom($fine);
            }
            $intero = $inizio->format('H:i') === '00:00';
            $x .= "BEGIN:VEVENT\r\n".$riga('UID', "evento-{$c->id}@$host").$riga('DTSTAMP', $c->updated_at->copy()->utc()->format('Ymd\THis\Z'));
            if ($intero) {
                $x .= $riga('DTSTART;VALUE=DATE', $inizio->format('Ymd')).$riga('DTEND;VALUE=DATE', ($fine && $fine > $inizio ? $fine : $inizio)->copy()->addDay()->format('Ymd'));
            } else {
                $x .= $riga('DTSTART;TZID=Europe/Rome', $inizio->format('Ymd\THis'));
                $x .= $fine && $fine > $inizio ? $riga('DTEND;TZID=Europe/Rome', $fine->format('Ymd\THis')) : '';
            }
            if ($ripete) {
                $sigle = [1 => 'MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];
                $x .= $riga('RRULE', 'FREQ=WEEKLY;BYDAY='.implode(',', array_map(fn ($g) => $sigle[$g], $giorni)).';UNTIL='.($intero ? $ultimo->format('Ymd') : $ultimo->shiftTimezone('Europe/Rome')->utc()->format('Ymd\THis\Z')));
            }
            $luogo = $c->dato('luogo') ? Contenuto::visibili(null)->find($c->dato('luogo'))?->titolo : null;
            $x .= $riga('SUMMARY', $testo($c->titolo)).$riga('DESCRIPTION', $testo($c->abstract)).(($luogo ??= $c->dato('dove')) ? $riga('LOCATION', $testo($luogo)) : '').$riga('URL', $c->url)."END:VEVENT\r\n";
        }

        return $x."END:VCALENDAR\r\n";
    }

    // --- Dati strutturati (schema.org) dentro le pagine

    /** @return array<string, mixed> */
    private function ente(): array
    {
        return array_filter([
            '@type' => 'School', '@id' => url('/').'#scuola', 'name' => impostazione('istituto_nome', 'La nostra scuola'), 'url' => url('/'), 'telephone' => impostazione('istituto_telefono'), 'email' => impostazione('istituto_email'),
            'address' => impostazione('istituto_indirizzo'), 'logo' => logo_scuola() ? url(logo_scuola()) : null, 'sameAs' => array_values($this->sito->sociali()),
        ]);
    }

    /** @param array<string, ?string> $percorso */
    public function strutturati(?string $titolo, array $percorso, ?Contenuto $c = null): string
    {
        $grafo = [$this->ente()];
        if ($titolo) {
            $n = 0;
            $briciole = [];
            foreach (['Home' => url('/')] + $percorso + [$titolo => url()->current()] as $nome => $url) {
                $briciole[] = array_filter(['@type' => 'ListItem', 'position' => ++$n, 'name' => (string) $nome, 'item' => $url ? url($url) : null]);
            }
            $grafo[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $briciole];
        }
        if ($c) {
            $scuola = ['@id' => url('/').'#scuola'];
            $comune = ['name' => $c->titolo, 'description' => $c->abstract, 'url' => $c->url, 'image' => $c->copertina ? url($c->copertina->indirizzo) : null];
            $date = ['datePublished' => $c->data?->toIso8601String(), 'dateModified' => $c->updated_at?->toIso8601String()];
            $luogo = $c->tipo === 'evento' ? ($c->collegato('luogo')?->titolo ?? $c->dato('dove') ?: null) : null;
            $grafo[] = array_filter($comune + match ($c->tipo) {
                'notizia' => ['@type' => 'NewsArticle', 'headline' => Str::limit($c->titolo, 107), 'publisher' => $scuola, 'author' => $scuola] + $date,
                'evento' => $c->inizio ? ['@type' => 'Event', 'startDate' => $c->inizio->toIso8601String(), 'endDate' => $c->fine?->toIso8601String(), 'organizer' => $scuola, 'location' => $luogo ? ['@type' => 'Place', 'name' => $luogo] : $scuola] : ['@type' => 'WebPage'] + $date,
                default => ['@type' => 'WebPage', 'publisher' => $scuola] + $date,
            });
        }

        return (string) json_encode(['@context' => 'https://schema.org', '@graph' => $grafo], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
