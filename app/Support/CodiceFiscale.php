<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Codice fiscale delle persone: di 16 caratteri, oppure quello provvisorio di 11 cifre dato a chi è appena arrivato.
 * Omocodia: se due persone avrebbero lo stesso codice, l'Agenzia delle Entrate cambia in lettere una o più cifre.
 * Le lettere si riportano a cifre solo per leggere i dati: due codici diversi restano sempre due persone diverse.
 */
class CodiceFiscale
{
    private const DISPARI = [1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23];

    /** La posizione nella stringa è la cifra che la lettera sostituisce. */
    private const OMOCODIA = 'LMNPQRSTUV';

    private const POSIZIONI = [6, 7, 9, 10, 12, 13, 14];

    private const MESI = 'ABCDEHLMPRST';

    /** Sotto questa età non si lavora a scuola e non si è genitori: serve a scegliere il secolo. */
    public const ETA_ADULTI = 14;

    public static function pulito(?string $cf): ?string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $cf)) ?: null;
    }

    /** Verifica formato (omocodie comprese), giorno di nascita e carattere di controllo. */
    public static function valido(?string $cf): bool
    {
        $cf = (string) self::pulito($cf);
        if (self::provvisorio($cf)) {
            return true;
        }
        $n = '[0-9'.self::OMOCODIA.']';
        if (! preg_match("/^[A-Z]{6}$n{2}[".self::MESI."]$n{2}[A-Z]$n{3}[A-Z]$/", $cf) || self::controllo(substr($cf, 0, 15)) !== $cf[15]) {
            return false;
        }
        [$anno, $mese, $giorno] = self::nascita($cf);

        // Il 29 febbraio è buono se lo è in uno dei due secoli possibili.
        return checkdate($mese, $giorno, 1900 + $anno) || checkdate($mese, $giorno, 2000 + $anno);
    }

    public static function controllo(string $primi15): string
    {
        $somma = 0;
        foreach (str_split($primi15) as $i => $c) {
            $v = ctype_digit($c) ? (int) $c : ord($c) - 65;
            $somma += $i % 2 === 0 ? self::DISPARI[$v] : $v;
        }

        return chr(65 + $somma % 26);
    }

    /** Codice numerico provvisorio: undici cifre, l'ultima di controllo. Non contiene dati della persona. */
    public static function provvisorio(?string $cf): bool
    {
        if (! preg_match('/^\d{11}$/', (string) $cf) || (int) $cf === 0) {
            return false;
        }
        $somma = 0;
        for ($i = 0; $i < 10; $i++) {
            $v = (int) $cf[$i] * ($i % 2 ? 2 : 1);
            $somma += $v > 9 ? $v - 9 : $v;
        }

        return (10 - $somma % 10) % 10 === (int) $cf[10];
    }

    /** I primi 15 caratteri con le lettere dell'omocodia riportate a cifre. */
    private static function senzaOmocodia(string $cf): string
    {
        foreach (self::POSIZIONI as $p) {
            $cifra = strpos(self::OMOCODIA, $cf[$p]);
            $cf[$p] = $cifra === false ? $cf[$p] : (string) $cifra;
        }

        return substr($cf, 0, 15);
    }

    /** @return array{int, int, int} anno di due cifre, mese, giorno */
    private static function nascita(string $cf): array
    {
        $b = self::senzaOmocodia($cf);

        return [(int) substr($b, 6, 2), strpos(self::MESI, $b[8]) + 1, (int) substr($b, 9, 2) % 40];
    }

    /**
     * Dati scritti nel codice. Restituisce null se il codice è provvisorio o non è valido.
     *
     * @return array{sesso: string, data_nascita: string, belfiore: string, luogo_nascita: ?string, provincia_nascita: ?string, omocodia: bool}|null
     */
    public static function dati(?string $cf, int $eta = 0): ?array
    {
        $cf = (string) self::pulito($cf);
        if (strlen($cf) !== 16 || ! self::valido($cf)) {
            return null;
        }
        [$anno, $mese, $giorno] = self::nascita($cf);
        $limite = today()->subYears($eta);
        $data = null;
        // Il codice ha solo due cifre per l'anno: vale il secolo più recente possibile per quella persona.
        foreach ([2000, 1900] as $secolo) {
            if (checkdate($mese, $giorno, $secolo + $anno) && ($d = Carbon::create($secolo + $anno, $mese, $giorno))->lte($limite)) {
                $data = $d->format('Y-m-d');
                break;
            }
        }
        if (! $data) {
            return null;
        }
        $base = self::senzaOmocodia($cf);
        $comune = Comuni::trova(substr($base, 11, 4), $data);

        return ['sesso' => (int) substr($base, 9, 2) > 40 ? 'F' : 'M', 'data_nascita' => $data, 'belfiore' => substr($base, 11, 4),
            'luogo_nascita' => $comune['nome'] ?? null, 'provincia_nascita' => $comune['provincia'] ?? null, 'omocodia' => $base !== substr($cf, 0, 15)];
    }

    /** Le prime sei lettere vengono da cognome e nome: se non tornano, di solito c'è un errore di battitura. */
    public static function corrisponde(string $cf, string $cognome, string $nome): bool
    {
        return self::provvisorio(self::pulito($cf)) || str_starts_with((string) self::pulito($cf), self::lettere($cognome).self::lettere($nome, true));
    }

    public static function calcola(string $cognome, string $nome, string $sesso, string $data, string $belfiore): string
    {
        $d = Carbon::parse($data);
        $p = self::lettere($cognome).self::lettere($nome, true).$d->format('y').self::MESI[$d->month - 1].str_pad((string) ($d->day + ($sesso === 'F' ? 40 : 0)), 2, '0', STR_PAD_LEFT).$belfiore;

        return $p.self::controllo($p);
    }

    private static function lettere(string $testo, bool $nome = false): string
    {
        $t = preg_replace('/[^A-Z]/', '', strtoupper(Str::ascii($testo)));
        $consonanti = preg_replace('/[AEIOU]/', '', $t);
        if ($nome && strlen($consonanti) > 3) {
            $consonanti = $consonanti[0].$consonanti[2].$consonanti[3];
        }

        return substr($consonanti.preg_replace('/[^AEIOU]/', '', $t).'XXX', 0, 3);
    }

    /** Regola per i moduli: obbligatorio, valido e, se si indica la tabella, di una persona sola. */
    public static function regole(?string $tabella = null, mixed $salvo = null): array
    {
        return ['required', 'string', fn ($campo, $v, $errore) => self::valido($v) || $errore('Il codice fiscale non è valido: controlla di averlo copiato bene.'),
            ...($tabella ? [Rule::unique($tabella, 'codice_fiscale')->ignore($salvo)] : [])];
    }
}
