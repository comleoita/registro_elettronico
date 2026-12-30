<?php

namespace App\Support;

use App\Models\Impostazione;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Chi era il dirigente scolastico in una certa data. Un documento porta sempre la firma di chi era in servizio quando è stato fatto.
 * Il nome attuale sta in "istituto_dirigente"; quelli di prima in "dirigenti_precedenti", ognuno con l'ultimo momento in cui ha firmato.
 */
class Dirigenti
{
    private const CHIAVE = 'dirigenti_precedenti';

    /** @return list<array{nome: string, al: string}> dal più vecchio al più recente */
    public static function precedenti(): array
    {
        return json_decode((string) impostazione(self::CHIAVE), true) ?: [];
    }

    public static function alla(?DateTimeInterface $quando): string
    {
        $giorno = $quando?->format('Y-m-d H:i:s');
        foreach ($giorno ? self::precedenti() : [] as $p) {
            if ($giorno <= $p['al']) {
                return $p['nome'];
            }
        }

        return (string) impostazione('istituto_dirigente');
    }

    /** Arriva un nuovo dirigente: chi c'era prima resta su tutto quello che ha fatto fino a quel momento. */
    public static function cambia(string $nuovo, DateTimeInterface $ultimo): void
    {
        if ($prima = impostazione('istituto_dirigente')) {
            self::scriviPrecedenti([...self::precedenti(), ['nome' => $prima, 'al' => $ultimo->format('Y-m-d H:i:s')]]);
        }
        Impostazione::scrivi('istituto_dirigente', $nuovo);
    }

    /**
     * Correzioni a mano dei nomi e delle date. Le righe senza nome si tolgono.
     *
     * @param  list<array{nome: ?string, al: ?string}>  $righe  "al" è l'ultimo giorno di servizio
     */
    public static function correggi(array $righe): void
    {
        $orari = array_column(self::precedenti(), 'al');
        $buone = [];
        foreach ($righe as $r) {
            if (filled($r['nome'] ?? null)) {
                // Se il giorno non cambia resta anche l'ora esatta del passaggio.
                $al = collect($orari)->first(fn ($o) => str_starts_with($o, $r['al']));
                $buone[] = ['nome' => trim($r['nome']), 'al' => $al ?? CarbonImmutable::parse($r['al'])->endOfDay()->format('Y-m-d H:i:s')];
            }
        }
        self::scriviPrecedenti($buone);
    }

    private static function scriviPrecedenti(array $righe): void
    {
        usort($righe, fn ($a, $b) => $a['al'] <=> $b['al']);
        Impostazione::scrivi(self::CHIAVE, $righe ? json_encode($righe, JSON_UNESCAPED_UNICODE) : null);
    }
}
