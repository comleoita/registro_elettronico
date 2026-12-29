<?php

namespace App\Support;

use App\Models\Classe;
use App\Models\Impostazione;
use Illuminate\Support\Collection;

/** Ordini di scuola dell'istituto. Chi non ha mai scelto il tipo li vede tutti. */
class TipoScuola
{
    /** Codice => nome e ordini. */
    public const TUTTI = [
        'primaria' => ['Scuola primaria', ['primaria']],
        'primo_grado' => ['Scuola secondaria di I grado', ['primo_grado']],
        'comprensivo' => ['Istituto comprensivo: primaria e secondaria di I grado', ['primaria', 'primo_grado']],
        'secondo_grado' => ['Scuola secondaria di II grado', ['secondo_grado']],
        'omnicomprensivo' => ['Istituto omnicomprensivo: dalla primaria alla secondaria di II grado', ['primaria', 'primo_grado', 'secondo_grado']],
    ];

    public static function attuale(): ?string
    {
        $t = impostazione('istituto_tipo');

        return isset(config('registro.tipi_scuola')[$t]) ? $t : null;
    }

    /** @return array<string, string> codice => nome */
    public static function ordini(): array
    {
        $tutti = config('registro.ordini');
        $t = self::attuale();

        return $t ? array_intersect_key($tutti, array_flip(config("registro.tipi_scuola.$t")[1])) : $tutti;
    }

    /** Ordini che la scuola ha davvero: quelli del tipo scelto o, se nessuno l'ha scelto, quelli delle classi di quest'anno. @return list<string> */
    public static function presenti(): array
    {
        if (self::attuale()) {
            return array_keys(self::ordini());
        }

        return once(fn () => Classe::correnti()->reorder()->distinct()->pluck('ordine')->all()) ?: array_keys(self::ordini());
    }

    /** Ordini fra cui scegliere, più quello che la classe ha già. */
    public static function ordiniPer(?string $altro): array
    {
        return self::ordini() + array_intersect_key(config('registro.ordini'), [$altro => 1]);
    }

    public static function ha(string $ordine): bool
    {
        return isset(self::ordini()[$ordine]);
    }

    public static function imposta(string $tipo): void
    {
        Impostazione::scrivi('istituto_tipo', $tipo);
    }

    /** Ordini con classi quest'anno che il tipo scelto lascerebbe fuori. @return list<string> */
    public static function esclusi(string $tipo): array
    {
        return array_values(array_diff(Classe::correnti()->reorder()->distinct()->pluck('ordine')->all(), config("registro.tipi_scuola.$tipo")[1]));
    }

    /** Aggiunta al nome della classe quando lo stesso nome vale per ordini o plessi diversi: "1ª A primaria". */
    public static function distintivo(Classe $c): string
    {
        $anno = $c->anno_scolastico_id;
        $noti = app()->bound('classi.nomi') ? app('classi.nomi') : [];
        if (! isset($noti[$anno])) {
            $righe = Classe::where('anno_scolastico_id', $anno)->toBase()->get(['anno', 'sezione', 'ordine', 'sede']);
            $noti[$anno] = [$righe->pluck('ordine')->unique()->values()->all(), self::ripetute($righe)];
            app()->scoped('classi.nomi', fn () => $noti);
        }
        [$ordini, $ripetute] = $noti[$anno];
        $parti = [];
        if (count($ordini) > 1) {
            $parti[] = match (true) {
                $c->ordine === 'primaria' => 'primaria',
                count(array_diff($ordini, ['primaria'])) === 1 => 'secondaria',
                default => $c->ordine === 'primo_grado' ? 'sec. I' : 'sec. II',
            };
        }
        if ($c->sede && isset($ripetute["{$c->ordine}|{$c->anno}|{$c->sezione}"])) {
            $parti[] = $c->sede;
        }

        return implode(' ', $parti);
    }

    /** @return array<string, true> classi con lo stesso nome in plessi diversi */
    private static function ripetute(Collection $righe): array
    {
        return $righe->groupBy(fn ($r) => "{$r->ordine}|{$r->anno}|{$r->sezione}")->filter(fn ($l) => $l->count() > 1)->map(fn () => true)->all();
    }

    public static function dimentica(): void
    {
        app()->forgetInstance('classi.nomi');
        app()->offsetUnset('classi.nomi');
    }
}
