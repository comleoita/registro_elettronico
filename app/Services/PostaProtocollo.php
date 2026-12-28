<?php

namespace App\Services;

use App\Jobs\ConfermaPosta;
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

    /**
     * @param  string  $eml  messaggio completo, anche PEC
     * @param  string|null  $casella  peo o pec se il messaggio arriva da una casella collegata: solo allora si può rispondere
     * @return Attesa|null niente da protocollare se è la ricevuta di un'email spedita da qui
     */
    public function messaggio(string $eml, ?string $casella = null): ?Attesa
    {
        if ($casella && app(PostaProtocollata::class)->ricevuta($eml, $casella)) {
            return null;
        }
        // Lo stesso file, byte per byte, non entra due volte.
        if ($gia = Attesa::where('impronta', hash('sha256', $eml))->oldest('id')->first()) {
            return $gia;
        }
        try {
            $m = self::leggi($eml, $casella !== 'peo');
        } catch (Throwable $e) {
            // Un messaggio malformato non blocca gli altri: si conserva intero e i dati li scrive la segreteria.
            report($e);
            $m = ['id' => null, 'mittente' => '', 'email' => null, 'a' => '', 'oggetto' => 'Messaggio da leggere', 'data' => null, 'testo' => '', 'pec' => false, 'rispondi' => false, 'riferimenti' => [], 'allegati' => []];
        }
        $documenti = [['nome' => 'messaggio.eml', 'mime' => 'message/rfc822', 'contenuto' => $eml], ...$m['allegati']];

        $posta = $casella && $m['rispondi'] && ! $this->nostro((string) $m['email']) ? ['casella' => $casella, 'a' => $m['email'], 'oggetto' => Str::limit($m['oggetto'] ?: 'senza oggetto', 150), 'id' => $m['id_originale']] : null;

        $a = $this->crea(hash('sha256', 'posta|'.($m['id'] ?: $eml)), $m['oggetto'] ?: 'Messaggio senza oggetto', $documenti, array_filter([
            'corrispondenti' => [['ruolo' => 'mittente', 'tipo' => $m['email'] ? 'ente' : 'anonimo', 'nome' => $m['mittente'] ?: 'Mittente sconosciuto', 'recapito' => $m['email']]],
            'mezzo' => $m['pec'] ? 'pec' : 'email', 'arrivata_il' => $m['data'], 'testo' => Str::limit($m['testo'], 20000), 'tipo_documento' => $m['pec'] ? ($casella ? 'PEC' : 'PEC da verificare') : 'Email', 'posta' => $posta,
            'risponde_a' => PostaProtocollata::aCosaRisponde($m['riferimenti'])?->id,
        ]), hash('sha256', $eml));
        if ($a->wasRecentlyCreated) {
            ConfermaPosta::manda($posta, 'ricezione');
        }

        return $a;
    }

    private function nostro(string $email): bool
    {
        return in_array(strtolower($email), array_map(fn ($c) => strtolower((string) impostazione($c)), ['posta_mittente', 'pec_mittente', 'casella_peo_utente', 'casella_pec_utente']), true);
    }

    /** Mai a ricevute, liste, risponditori automatici e messaggi non recapitati. */
    private static function rispondibile(Message $busta, Message $m, ?string $email): bool
    {
        $auto = strtolower((string) $m->getHeaderValue('Auto-Submitted'));

        return $email && filter_var($email, FILTER_VALIDATE_EMAIL) && ($auto === '' || $auto === 'no')
            && ! $busta->getHeaderValue('X-Ricevuta') && strtolower((string) $busta->getHeaderValue('X-Trasporto')) !== 'errore'
            && ! $m->getHeaderValue('List-Id') && ! $m->getHeaderValue('List-Unsubscribe') && ! in_array(strtolower((string) $m->getHeaderValue('Precedence')), ['bulk', 'junk', 'list'], true)
            && trim((string) $busta->getHeader('Return-Path')?->getRawValue()) !== '<>'
            && ! preg_match('/^(no-?reply|non-?rispondere|mailer-daemon|postmaster|bounce)/i', $email);
    }

    private function crea(string $chiave, string $oggetto, array $documenti, array $dati, ?string $impronta = null): Attesa
    {
        if ($gia = Attesa::firstWhere('chiave', $chiave)) {
            return $gia;
        }
        if ($r = Registrazione::firstWhere('chiave', $chiave)) {
            return new Attesa(['stato' => 'protocollata', 'registrazione_id' => $r->id, 'oggetto' => $r->oggetto]);
        }

        return Attesa::create(['stato' => 'attesa', 'tipo' => 'posta', 'verso' => 'entrata', 'oggetto' => mb_substr(trim($oggetto), 0, 1000), 'chiave' => $chiave, 'impronta' => $impronta, 'dati' => $dati + ['documenti' => array_map(fn ($d) => collect($this->protocollo->congela($d))->except('gia')->all(), $documenti)], 'autore_id' => auth()->id()]);
    }

    /** Un allegato .eml caricato dalla posta si scarta con i suoi file. */
    public function scarta(Attesa $a): void
    {
        app(ArchivioProtocollo::class)->scarta(array_column($a->dati['documenti'] ?? [], 'percorso'));
    }

    /** @return array{id: ?string, id_originale: ?string, rispondi: bool, riferimenti: list<string>, mittente: string, email: ?string, a: string, oggetto: string, data: ?string, testo: string, pec: bool, allegati: list<array{nome: string, mime: string, contenuto: string}>} */
    public static function leggi(string $eml, bool $busta = true): array
    {
        $apri = $busta;
        $m = $busta = Message::from($eml, false);
        $id = $m->getHeaderValue(HeaderConsts::MESSAGE_ID);
        $data = $m->getHeader(HeaderConsts::DATE)?->getDateTime();
        // La PEC chiude il messaggio originale in una busta firmata dal gestore: mittente e oggetto veri sono dentro.
        // Le intestazioni le può scrivere chiunque: valgono solo per ciò che arriva dalla casella PEC o carica la scuola.
        $trasporto = strtolower(trim((string) $m->getHeaderValue('X-Trasporto')));
        $chiusa = $apri && ($trasporto !== '' || $m->getHeaderValue('X-Ricevuta'));
        $pec = $chiusa && $trasporto !== 'errore'; // "errore": email ordinaria arrivata alla casella PEC.
        if ($chiusa) {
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

        return ['id' => $id, 'id_originale' => $m->getHeaderValue(HeaderConsts::MESSAGE_ID), 'rispondi' => self::rispondibile($busta, $m, $email), 'riferimenti' => self::riferimenti($m), 'mittente' => trim((string) ($da && method_exists($da, 'getPersonName') ? $da->getPersonName() : '')) ?: (string) $email, 'email' => $email, 'a' => trim((string) $m->getHeader(HeaderConsts::TO)?->getRawValue()), 'oggetto' => trim((string) $m->getHeaderValue(HeaderConsts::SUBJECT)), 'data' => $data ? Carbon::instance($data)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null, 'testo' => $testo, 'pec' => $pec, 'allegati' => $allegati];
    }

    /** Messaggi a cui risponde, dal più recente. */
    private static function riferimenti(Message $m): array
    {
        preg_match_all('/<([^\s<>]+)>/', $m->getHeader('References')?->getRawValue().' '.$m->getHeader('In-Reply-To')?->getRawValue(), $x);

        return array_slice(array_values(array_unique(array_reverse($x[1]))), 0, 20);
    }

    private static function nome(string $n): string
    {
        return mb_substr(preg_replace('#[\\\\/\x00-\x1f]#u', '-', $n) ?? 'allegato', 0, 200);
    }
}
