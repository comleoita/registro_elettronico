<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Fsl\Convenzione;
use App\Models\Fsl\Documento;
use App\Models\Fsl\Percorso;
use App\Models\Fsl\Struttura;
use App\Models\Incarico;
use App\Models\LogAttivita;
use App\Models\Modello;
use App\Models\User;
use App\Support\Segnaposto;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Convenzioni e patti formativi della scuola-lavoro, a metà fra carta e digitale.
 *
 * Il registro prepara il testo e lo stampa con un codice su ogni pagina; la firma avviene fuori, su carta o con un dispositivo di firma digitale.
 * La copia firmata torna qui: cifrata, con impronta SHA-256, protocollo e fascicolo. Le firme si controllano solo quando l'azienda ha firmato online (FirmaConvenzioni).
 */
class ConvenzioniFsl
{
    public function __construct(private ArchivioProtocollo $archivio, private Protocollo $protocollo) {}

    // --- Testi e stampe

    private static function codice(string $tabella, string $sigla): string
    {
        $prefisso = $sigla.'-'.now()->year.'-';
        $ultimo = DB::table($tabella)->where('codice', 'like', $prefisso.'%')->orderByDesc('codice')->lockForUpdate()->value('codice');

        return $prefisso.str_pad((string) ((int) substr((string) $ultimo, strlen($prefisso)) + 1), 4, '0', STR_PAD_LEFT);
    }

    /** @param bool $soloFile  la convenzione è già firmata: non serve un testo, si carica il file */
    public function crea(Struttura $s, string $dal, string $al, ?User $autore, bool $soloFile = false, ?int $modello = null): Convenzione
    {
        return DB::transaction(function () use ($s, $dal, $al, $autore, $soloFile, $modello) {
            $c = Convenzione::create(['struttura_id' => $s->id, 'codice' => self::codice('fsl_convenzioni', 'CONV'), 'dal' => $dal, 'al' => $al, 'autore_id' => $autore?->id]);
            if (! $soloFile) {
                $c->update(['testo' => $this->testo($c, $modello)]);
            }

            return $c;
        });
    }

    public function testo(Convenzione $c, ?int $modello = null): string
    {
        $s = $c->struttura;
        $vuoto = fn (?string $v) => trim((string) $v) !== '' ? $v : '____________________';

        return Segnaposto::applica(Modello::scelto('convenzione_fsl', $modello)->testo, ['codice' => $c->codice, 'struttura' => $s->nome, 'sede' => $vuoto($s->sede), 'codice_fiscale' => $vuoto($s->codice_fiscale), 'rappresentante' => $vuoto($s->rappresentante),
            'referente' => $vuoto($s->referente), 'posti' => $vuoto((string) $s->posti), 'dal' => $c->dal->format('d/m/Y'), 'al' => $c->al->format('d/m/Y')]);
    }

    /** Fissa il testo da firmare: da qui in poi codice e impronta identificano questa versione. */
    public function prepara(Convenzione $c): void
    {
        $c->update(['preparata_il' => now(), 'impronta' => hash('sha256', (string) $c->testo)]);
    }

    public function pdfConvenzione(Convenzione $c): DocumentoPdf
    {
        return $this->conCodice(Pdf::loadView('pdf.fsl.convenzione', ['c' => $c]), $c->codice.($c->impronta ? ' - versione '.substr($c->impronta, 0, 8) : ' - BOZZA'));
    }

    public function pdfPatto(Percorso $p): DocumentoPdf
    {
        return $this->conCodice(Pdf::loadView('pdf.fsl.patto', ['p' => $p]), $p->codice.' - versione '.substr(hash('sha256', (string) $p->patto), 0, 8));
    }

    /** @param bool $vuoto  righe bianche da compilare a mano presso la struttura */
    public function pdfPresenze(Percorso $p, bool $vuoto = false): DocumentoPdf
    {
        return $this->conCodice(Pdf::loadView('pdf.fsl.presenze', ['p' => $p, 'giornate' => $vuoto ? collect() : $p->giornate->whereNotNull('convalidata_il'), 'vuoto' => $vuoto]), $p->codice);
    }

    /** Codice e numero su ogni pagina: chi ritrova un foglio sa di quale documento fa parte. */
    private function conCodice(DocumentoPdf $pdf, string $codice): DocumentoPdf
    {
        $pdf->setPaper('a4')->render();
        $tela = $pdf->getDomPDF()->getCanvas();
        $tela->page_text(40, $tela->get_height() - 28, "$codice - pagina {PAGE_NUM} di {PAGE_COUNT}", null, 7.5, [.25, .25, .25]);

        return $pdf;
    }

    // --- Percorsi

    /**
     * Un percorso per ciascuno studente, con il suo patto formativo.
     *
     * @param  iterable<Alunno>  $alunni
     * @return list<Percorso>
     */
    public function creaPercorsi(Convenzione $c, iterable $alunni, array $dati, User $autore): array
    {
        $alunni = collect($alunni);

        return DB::transaction(function () use ($c, $alunni, $dati, $autore) {
            $s = Struttura::lockForUpdate()->findOrFail($c->struttura_id);
            if ($s->liberi !== null && $s->liberi < $alunni->count()) {
                throw ValidationException::withMessages(['alunni' => "In {$s->nome} i posti liberi sono {$s->liberi}: gli studenti scelti sono {$alunni->count()}."]);
            }

            return $alunni->map(function (Alunno $a) use ($c, $dati, $autore) {
                $p = Percorso::create($dati + ['alunno_id' => $a->id, 'convenzione_id' => $c->id, 'codice' => self::codice('fsl_percorsi', 'FSL'), 'autore_id' => $autore->id]);
                $this->aggiornaPatto($p);

                return $p;
            })->all();
        });
    }

    /** Il patto segue i dati del percorso finché non c'è la copia firmata. */
    public function aggiornaPatto(Percorso $p): void
    {
        $a = $p->alunno;
        $s = $p->convenzione->struttura;
        $righe = ['Struttura ospitante' => $s->nome.($s->sede ? ", {$s->sede}" : ''), 'Titolo' => $p->titolo, 'Periodo' => 'dal '.$p->dal->format('d/m/Y').' al '.$p->al->format('d/m/Y'), 'Giorni e orario' => $p->orario,
            'Ore previste' => (string) $p->ore_previste, 'Tutor interno (scuola)' => $p->tutor?->nominativo, 'Tutor esterno (struttura)' => $p->tutor_esterno];
        $p->update(['patto' => Segnaposto::applica(Modello::scelto('patto_fsl', $p->modello_id)->testo, [
            'codice' => $p->codice, 'convenzione' => $p->convenzione->codice, 'alunno' => $a->nominativo, 'classe' => $a->classe?->nome_completo,
            'nascita' => $a->data_nascita ? ($a->luogo_nascita ? "nascita: {$a->luogo_nascita}, " : 'nascita: ').$a->data_nascita->format('d/m/Y') : 'nascita: ____________________',
            'dati' => new HtmlString('<table><tbody>'.collect($righe)->filter()->map(fn ($v, $k) => '<tr><th>'.e($k).'</th><td>'.e($v).'</td></tr>')->join('').'</tbody></table>'),
            'attivita' => $p->attivita ? new HtmlString('<p>'.nl2br(e($p->attivita), false).'</p>') : '____________________',
        ])]);
    }

    // --- File firmati

    /**
     * Conserva il file ricevuto senza modificarlo. Una nuova copia firmata sostituisce la precedente, che resta in archivio.
     *
     * @param  ?string  $firma  "carta" per la scansione, "digitale" per un file firmato fuori dal registro
     */
    public function carica(Convenzione|Percorso $di, string $tipo, UploadedFile $file, ?string $firma, ?string $originale, User $u): Documento
    {
        $contenuto = $file->getContent();
        $mime = self::riconosci($contenuto);
        if ($tipo === 'firmato') {
            $this->controllaFirma($di, $contenuto, $mime, $firma);
        } elseif (! $mime || $mime === 'application/pkcs7-mime') {
            throw ValidationException::withMessages(['file' => 'Carica un PDF o un\'immagine JPG o PNG.']);
        }
        $verifica = null;
        if ($tipo === 'firmato' && $firma === 'digitale' && $di instanceof Convenzione && $di->dall_azienda) {
            try {
                $verifica = app(FirmaConvenzioni::class)->controllaCompleta($di, $contenuto);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['file' => $e->getMessage()]);
            }
        }

        return $this->archivia($di, $tipo, $contenuto, mb_substr($file->getClientOriginalName(), 0, 200), $firma, $originale, $u->id, $verifica);
    }

    /** Conserva un file già controllato. @param ?array $verifica esito del controllo delle firme, se l'ha fatto il registro */
    public function archivia(Convenzione|Percorso $di, string $tipo, string $contenuto, string $nome, ?string $firma, ?string $originale, ?int $autore, ?array $verifica = null): Documento
    {
        $percorso = $this->archivio->scrivi($contenuto);
        try {
            $d = DB::transaction(function () use ($di, $tipo, $contenuto, $nome, $firma, $originale, $autore, $verifica, $percorso) {
                if (in_array($tipo, ['firmato', 'rischi', 'azienda'], true)) {
                    $di->documenti()->where('tipo', $tipo)->whereNull('sostituito_il')->get()->each->update(['sostituito_il' => now()]);
                }

                return $di->documenti()->create(['tipo' => $tipo, 'nome' => $nome, 'mime' => self::riconosci($contenuto), 'dimensione' => strlen($contenuto), 'percorso' => $percorso, 'sha256' => hash('sha256', $contenuto),
                    'firma' => in_array($tipo, ['firmato', 'azienda'], true) ? $firma : null, 'verifica' => $verifica, 'originale' => $firma === 'digitale' ? null : $originale, 'autore_id' => $autore]);
            });
        } catch (Throwable $e) {
            $this->archivio->scarta([$percorso]);
            throw $e;
        }
        $di->unsetRelation('documenti');
        if ($tipo === 'firmato') {
            if ($di instanceof Convenzione) {
                $di->update(['avvisata' => null]);
                app(FirmaConvenzioni::class)->completata($di);
            }
            $this->protocollo->evento($di instanceof Convenzione ? 'convenzione_fsl' : 'patto_fsl', $di);
        }

        return $d;
    }

    private function controllaFirma(Model $di, string $contenuto, ?string $mime, ?string $firma): void
    {
        $errore = match (true) {
            ! $mime => 'Carica un PDF, un\'immagine JPG o PNG oppure un file .p7m.',
            $firma === 'carta' && $di instanceof Convenzione && $di->struttura->soloDigitale() => 'Con una pubblica amministrazione la firma su carta non è valida: serve il file firmato digitalmente da entrambe le parti (art. 15, comma 2-bis, L. 241/1990).',
            $firma === 'carta' && $di instanceof Convenzione && $di->dall_azienda !== null => 'L\'azienda ha firmato online: serve il suo file firmato digitalmente anche dal dirigente, non una scansione. Per firmare su carta riporta prima la convenzione in bozza.',
            $firma === 'carta' && $mime === 'application/pkcs7-mime' => 'Un file .p7m è firmato digitalmente: scegli "Firmata digitalmente".',
            $firma === 'digitale' && $mime !== 'application/pkcs7-mime' && ! ($mime === 'application/pdf' && self::pdfFirmato($contenuto)) => 'In questo file non c\'è una firma digitale. Se è una scansione scegli "Firmata su carta".',
            default => null,
        };
        if ($errore) {
            throw ValidationException::withMessages(['file' => $errore]);
        }
    }

    /** Tipo ricavato dal contenuto, non dal nome del file; null se non è ammesso. */
    public static function riconosci(string $c): ?string
    {
        return match (true) {
            // Prima la busta: il PDF che contiene comincia dopo pochi byte.
            self::busta($c) => 'application/pkcs7-mime',
            str_contains(substr($c, 0, 1024), '%PDF-') => 'application/pdf',
            str_starts_with($c, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($c, "\x89PNG\r\n\x1A\n") => 'image/png',
            default => null,
        };
    }

    /** Busta CAdES (.p7m), binaria o in base64: inizia con una sequenza ASN.1 di tipo "signedData". */
    private static function busta(string $c): bool
    {
        if (! str_starts_with($c, "\x30")) {
            $testo = preg_replace('/-----[A-Z0-9 ]+-----|\s+/', '', substr($c, 0, 4096));
            $c = preg_match('#^[A-Za-z0-9+/=]{40,}$#', $testo) ? (string) base64_decode(substr($testo, 0, intdiv(strlen($testo), 4) * 4)) : '';
        }

        return str_starts_with($c, "\x30") && str_contains(substr($c, 0, 64), "\x2A\x86\x48\x86\xF7\x0D\x01\x07\x02");
    }

    private static function pdfFirmato(string $c): bool
    {
        return str_contains($c, '/ByteRange') && (bool) preg_match('#/SubFilter\s*/(adbe\.pkcs7|ETSI\.CAdES|ETSI\.RFC3161|adbe\.x509)#', $c);
    }

    /** Chi conserva l'originale dichiara di averlo confrontato con la copia. È una dichiarazione interna, non un'attestazione firmata. */
    public function dichiaraConforme(Documento $d, string $originale, User $u): void
    {
        $this->leggi($d);
        $d->update(['originale' => $originale, 'conforme_da' => $u->id, 'conforme_il' => now()]);
    }

    /** Contenuto originale, solo se corrisponde ancora all'impronta. */
    public function leggi(Documento $d): string
    {
        return $this->archivio->leggi($d->percorso, $d->sha256);
    }

    /** Lettura da una pagina, tracciata nel registro delle attività. */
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

    // --- Scadenze

    /** Un avviso quando la convenzione sta per scadere e uno quando è scaduta. @return int convenzioni segnalate */
    public function avvisaScadenze(): int
    {
        $n = 0;
        $chi = null;
        $limite = today()->addDays(Convenzione::PREAVVISO)->format('Y-m-d');
        foreach (Convenzione::with(['struttura', 'documenti'])->whereNull('chiusa_il')->where('al', '<=', $limite)->where(fn ($q) => $q->whereNull('avvisata')->orWhere('avvisata', '!=', 'scaduta'))->get() as $c) {
            $stato = $c->stato;
            if (! in_array($stato, ['in_scadenza', 'scaduta'], true) || $c->avvisata === $stato) {
                continue;
            }
            $chi ??= User::where('attivo', true)->where(fn ($q) => $q->whereIn('ruolo', ['dirigente', 'dsga', 'segreteria'])->orWhereIn('id', Incarico::attivi()->where('tipo', 'fsl_istituto')->select('user_id')))->pluck('id');
            app(Notifiche::class)->invia($chi, 'altro', $stato === 'scaduta' ? 'Convenzione scaduta' : 'Convenzione in scadenza', "{$c->struttura->nome}: ".($stato === 'scaduta' ? 'è scaduta' : 'scade').' il '.$c->al->format('d/m/Y').'.', route('scuola-lavoro.convenzioni.show', $c));
            $c->update(['avvisata' => $stato]);
            $n++;
        }

        return $n;
    }

    public static function nomeFile(string $testo): string
    {
        return Str::slug($testo).'.pdf';
    }
}
