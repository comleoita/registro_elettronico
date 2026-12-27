<?php

namespace App\Support;

use RuntimeException;

/** Lettura di una casella POP3 con il minimo indispensabile (RFC 1939). Non cancella i messaggi dal server. */
class ClientePop
{
    /** @var resource */
    private $canale;

    private const MASSIMO = 40_000_000;

    public function __construct(string $host, int $porta, string $utente, string $password, bool $cifrata = true)
    {
        $c = @stream_socket_client(($cifrata ? 'ssl' : 'tcp')."://$host:$porta", $e, $motivo, 15);
        if (! $c) {
            throw new RuntimeException("Il server della posta non risponde ($host).");
        }
        stream_set_timeout($c, 30);
        $this->canale = $c;
        if (preg_match('/[\r\n\x00]/', $utente.$password)) {
            throw new RuntimeException('Un dato della casella contiene caratteri non validi.');
        }
        if (! str_starts_with($this->riga(), '+OK')) {
            throw new RuntimeException('Il server della posta non accetta la connessione.');
        }
        try {
            $this->comando("USER $utente");
            $this->comando("PASS $password");
        } catch (RuntimeException) {
            throw new RuntimeException('Nome utente o password della casella non accettati.');
        }
    }

    /** @return array<int, string> numero del messaggio => identificativo che non cambia fra una lettura e l'altra */
    public function elenco(): array
    {
        $this->comando('UIDL');
        $id = [];
        foreach (explode("\n", $this->blocco()) as $r) {
            if (preg_match('/^(\d+) (\S+)$/', trim($r), $m)) {
                $id[(int) $m[1]] = $m[2];
            }
        }

        return $id;
    }

    public function messaggio(int $numero): string
    {
        $this->comando("RETR $numero");

        return $this->blocco();
    }

    public function chiudi(): void
    {
        try {
            $this->comando('QUIT');
        } catch (RuntimeException) {
            // Il server può chiudere per primo.
        }
        fclose($this->canale);
    }

    private function comando(string $c): void
    {
        fwrite($this->canale, "$c\r\n");
        if (! str_starts_with($this->riga(), '+OK')) {
            throw new RuntimeException('Il server della posta ha rifiutato la richiesta.');
        }
    }

    /** Risposta su più righe, chiusa da un punto; le righe che iniziano con un punto lo hanno raddoppiato. */
    private function blocco(): string
    {
        $dati = '';
        while (true) {
            $r = $this->riga(false);
            if (rtrim($r, "\r\n") === '.') {
                return $dati;
            }
            $dati .= str_starts_with($r, '..') ? substr($r, 1) : $r;
            if (strlen($dati) > self::MASSIMO) {
                throw new RuntimeException('Il messaggio è troppo grande.');
            }
        }
    }

    private function riga(bool $pulita = true): string
    {
        $r = fgets($this->canale);
        if ($r === false) {
            throw new RuntimeException('Il server della posta ha interrotto la connessione.');
        }

        return $pulita ? rtrim($r, "\r\n") : $r;
    }
}
