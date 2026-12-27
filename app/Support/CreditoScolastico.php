<?php

namespace App\Support;

/** Attribuzione del credito scolastico: tabella dell'Allegato A al D.Lgs. 62/2017. */
class CreditoScolastico
{
    private const TABELLA = [
        // media massima => [terzo, quarto, quinto] come [minimo, massimo] della banda
        6 => [[7, 8], [8, 9], [9, 10]],
        7 => [[8, 9], [9, 10], [10, 11]],
        8 => [[9, 10], [10, 11], [11, 12]],
        9 => [[10, 11], [11, 12], [13, 14]],
        10 => [[11, 12], [12, 13], [14, 15]],
    ];

    /** @return array{0:int,1:int}|null banda di oscillazione, null se la media non dà diritto a credito */
    public static function banda(int $anno, ?float $media): ?array
    {
        if ($media === null || $anno < 3 || $anno > 5) {
            return null;
        }
        if ($media < 6) {
            return $anno === 5 ? [7, 8] : null;
        }
        foreach (self::TABELLA as $max => $bande) {
            if ($media <= $max) {
                return $bande[$anno - 3];
            }
        }

        return null;
    }

    /**
     * Il punteggio massimo della banda è attribuibile solo con comportamento di almeno 9/10
     * (art. 15, comma 2-bis, D.Lgs. 62/2017, introdotto dalla L. 150/2024).
     */
    public static function massimo(int $anno, ?float $media, ?int $comportamento): ?int
    {
        $banda = self::banda($anno, $media);

        return $banda === null ? null : (($comportamento ?? 0) >= 9 ? $banda[1] : $banda[0]);
    }

    /** Criterio più diffuso: media nella metà alta della fascia. */
    public static function decimale(?float $media): bool
    {
        return $media !== null && ($media - floor($media) >= 0.5 || $media === 10.0);
    }

    /** Proposta: massimo della banda se bastano i criteri della scuola e il comportamento è da 9. */
    public static function proposta(int $anno, ?float $media, ?int $comportamento, bool $criteri): ?int
    {
        $banda = self::banda($anno, $media);

        return $criteri ? self::massimo($anno, $media, $comportamento) : ($banda[0] ?? null);
    }
}
