<?php

namespace App\Services;

use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Registrazione;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;
use ZBateson\MailMimeParser\Header\HeaderConsts;
use ZBateson\MailMimeParser\Message;

/** Posta da protocollare: messaggi e file diventano righe in attesa del numero. */
class PostaProtocollo
{
    public function __construct(private Protocollo $protocollo) {}

    /** Un file .eml si apre: mittente, oggetto e allegati si compilano da soli. Gli altri file aspettano i dati. */
    public function carica(UploadedFile $f): Attesa
    {
        return strtolower($f->getClientOriginalExtension()) === 'eml' ? $this->messaggio($f->getContent()) : $this->file($f);
    }

    public function file(UploadedFile $f): Attesa
    {
        $nome = $f->getClientOriginalName();

        return $this->crea(hash('sha256', 'file|'.$nome.'|'.$f->getContent()), pathinfo($nome, PATHINFO_FILENAME), [$f], ['mezzo' => 'consegna']);
    }

    /** @param string $eml messaggio completo, anche PEC */
    public function messaggio(string $eml): Attesa
    {
        try {
            $m = self::leggi($eml);
        } catch (Throwable $e) {
            // Un messaggio malformato non blocca gli altri: si conserva intero e i dati li scrive la segreteria.
            report($e);
            $m = ['id' => null, 'mittente' => '', 'email' => null, 'oggetto' => 'Messaggio da leggere', 'data' => null, 'testo' => '', 'pec' => false, 'allegati' => []];
        }
        $documenti = [['nome' => 'messaggio.eml', 'mime' => 'message/rfc822', 'contenuto' => $eml], ...$m['allegati']];

        return $this->crea(hash('sha256', 'posta|'.($m['id'] ?: $eml)), $m['oggetto'] ?: 'Messaggio senza oggetto', $documenti, array_filter([
            'corrispondenti' => [['ruolo' => 'mittente', 'tipo' => $m['email'] ? 'ente' : 'anonimo', 'nome' => $m['mittente'] ?: 'Mittente sconosciuto', 'recapito' => $m['email']]],
            'mezzo' => $m['pec'] ? 'pec' : 'email', 'arrivata_il' => $m['data'], 'testo' => Str::limit($m['testo'], 2000), 'tipo_documento' => $m['pec'] ? 'PEC' : 'Email',
        ]));
    }

    private function crea(string $chiave, string $oggetto, array $documenti, array $dati): Attesa
    {
        if ($gia = Attesa::firstWhere('chiave', $chiave)) {
            return $gia;
        }
        if ($r = Registrazione::firstWhere('chiave', $chiave)) {
            return new Attesa(['stato' => 'protocollata', 'registrazione_id' => $r->id, 'oggetto' => $r->oggetto]);
        }

        return Attesa::create(['stato' => 'attesa', 'tipo' => 'posta', 'verso' => 'entrata', 'oggetto' => mb_substr(trim($oggetto), 0, 1000), 'chiave' => $chiave, 'dati' => $dati + ['documenti' => array_map(fn ($d) => collect($this->protocollo->congela($d))->except('gia')->all(), $documenti)], 'autore_id' => auth()->id()]);
    }

    /** Un allegato .eml caricato dalla posta si scarta con i suoi file. */
    public function scarta(Attesa $a): void
    {
        app(ArchivioProtocollo::class)->scarta(array_column($a->dati['documenti'] ?? [], 'percorso'));
    }

    /** @return array{id: ?string, mittente: string, email: ?string, oggetto: string, data: ?string, testo: string, pec: bool, allegati: list<array{nome: string, mime: string, contenuto: string}>} */
    public static function leggi(string $eml): array
    {
        $m = Message::from($eml, false);
        $id = $m->getHeaderValue(HeaderConsts::MESSAGE_ID);
        $data = $m->getHeader(HeaderConsts::DATE)?->getDateTime();
        // La PEC chiude il messaggio originale in una busta firmata dal gestore: mittente e oggetto veri sono dentro.
        $pec = (bool) ($m->getHeaderValue('X-Trasporto') || $m->getHeaderValue('X-Ricevuta'));
        if ($pec) {
            foreach ($m->getAllAttachmentParts() as $p) {
                if (in_array(strtolower((string) $p->getContentType()), ['message/rfc822'], true) || strtolower((string) $p->getFilename()) === 'postacert.eml') {
                    $dentro = $p->getBinaryContentStream()?->getContents();
                    $m = $dentro ? Message::from($dentro, false) : $m;
                    break;
                }
            }
        }
        $da = $m->getHeader(HeaderConsts::FROM);
        $allegati = [];
        foreach ($m->getAllAttachmentParts() as $i => $p) {
            $contenuto = $p->getBinaryContentStream()?->getContents() ?? '';
            if ($contenuto !== '' && strtolower((string) $p->getFilename()) !== 'smime.p7s') {
                $allegati[] = ['nome' => self::nome($p->getFilename() ?: 'allegato-'.($i + 1)), 'mime' => $p->getContentType() ?: 'application/octet-stream', 'contenuto' => $contenuto];
            }
        }
        $testo = trim((string) ($m->getTextContent() ?: html_entity_decode(strip_tags((string) $m->getHtmlContent()), ENT_QUOTES | ENT_HTML5)));
        $email = $da && method_exists($da, 'getEmail') ? $da->getEmail() : null;

        return ['id' => $id, 'mittente' => trim((string) ($da && method_exists($da, 'getPersonName') ? $da->getPersonName() : '')) ?: (string) $email, 'email' => $email, 'oggetto' => trim((string) $m->getHeaderValue(HeaderConsts::SUBJECT)), 'data' => $data ? Carbon::instance($data)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null, 'testo' => $testo, 'pec' => $pec, 'allegati' => $allegati];
    }

    private static function nome(string $n): string
    {
        return mb_substr(preg_replace('#[\\\\/\x00-\x1f]#u', '-', $n) ?? 'allegato', 0, 200);
    }
}
