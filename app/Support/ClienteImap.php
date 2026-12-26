<?php

namespace App\Support;

use RuntimeException;

/**
 * Lettura di una casella IMAP con il minimo indispensabile (RFC 3501): accesso, elenco e scaricamento dei messaggi.
 * Non cancella, non sposta e non segna come letti i messaggi.
 */
class ClienteImap
{
    /** @var resource */
    private $canale;

    private int $n = 0;

    private const MASSIMO = 40_000_000;

    public function __construct(string $host, int $porta, string $utente, string $password, bool $cifrata = true)
    {
        $c = @stream_socket_client(($cifrata ? 'ssl' : 'tcp')."://$host:$porta", $e, $motivo, 15);
        if (! $c) {
            throw new RuntimeException("Il server della posta non risponde ($host).");
        }
        stream_set_timeout($c, 30);
        $this->canale = $c;
        if (! str_starts_with($this->riga(), '* OK')) {
            throw new RuntimeException('Il server della posta non accetta la connessione.');
        }
        try {
            $this->comando('LOGIN '.self::testo($utente).' '.self::testo($password));
        } catch (RuntimeException) {
            throw new RuntimeException('Nome utente o password della casella non accettati.');
        }
    }

    /** Apre la cartella in sola lettura. @return string identificativo che cambia se il server rinumera i messaggi */
    public function apri(string $cartella = 'INBOX'): string
    {
        $r = implode("\n", array_column($this->comando('EXAMINE '.self::testo($cartella)), 0));

        return preg_match('/UIDVALIDITY (\d+)/i', $r, $m) ? $m[1] : '0';
    }

    /** @return list<int> messaggi successivi a quello indicato */
    public function dopo(int $uid): array
    {
        $id = [];
        foreach ($this->comando('UID SEARCH UID '.($uid + 1).':*') as [$r]) {
            if (preg_match('/^\* SEARCH(.*)$/i', $r, $m)) {
                $id = array_map('intval', array_filter(explode(' ', trim($m[1]))));
            }
        }
        // "*" comprende sempre l'ultimo messaggio, anche se è già stato letto.
        $id = array_values(array_filter($id, fn ($x) => $x > $uid));
        sort($id);

        return $id;
    }

    public function messaggio(int $uid): string
    {
        foreach ($this->comando("UID FETCH $uid BODY.PEEK[]") as [, $dati]) {
            if ($dati !== null) {
                return $dati;
            }
        }
        throw new RuntimeException('Il messaggio non si può scaricare.');
    }

    public function chiudi(): void
    {
        try {
            $this->comando('LOGOUT');
        } catch (RuntimeException) {
            // Il server può chiudere per primo.
        }
        fclose($this->canale);
    }

    /** @return list<array{0: string, 1: ?string}> righe di risposta, con l'eventuale blocco di dati */
    private function comando(string $c): array
    {
        $sigla = 'A'.++$this->n;
        fwrite($this->canale, "$sigla $c\r\n");
        $righe = [];
        while (true) {
            $r = $this->riga();
            if (str_starts_with($r, "$sigla ")) {
                if (! str_starts_with($r, "$sigla OK")) {
                    throw new RuntimeException('Il server della posta ha rifiutato la richiesta.');
                }

                return $righe;
            }
            $dati = null;
            while (preg_match('/\{(\d+)\}$/', $r, $m)) {
                if ((int) $m[1] > self::MASSIMO) {
                    throw new RuntimeException('Il messaggio è troppo grande.');
                }
                $dati = $this->byte((int) $m[1]);
                $r = $this->riga();
            }
            $righe[] = [$r, $dati];
        }
    }

    private function riga(): string
    {
        $r = fgets($this->canale);
        if ($r === false) {
            throw new RuntimeException('Il server della posta ha interrotto la connessione.');
        }

        return rtrim($r, "\r\n");
    }

    private function byte(int $quanti): string
    {
        $dati = '';
        while (strlen($dati) < $quanti) {
            $pezzo = fread($this->canale, min(65536, $quanti - strlen($dati)));
            if ($pezzo === false || $pezzo === '') {
                throw new RuntimeException('Il messaggio non è arrivato per intero.');
            }
            $dati .= $pezzo;
        }

        return $dati;
    }

    private static function testo(string $t): string
    {
        if (preg_match('/[\r\n\x00]/', $t)) {
            throw new RuntimeException('Un dato della casella contiene caratteri non validi.');
        }

        return '"'.addcslashes($t, '"\\').'"';
    }
}
