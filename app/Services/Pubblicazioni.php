<?php

namespace App\Services;

use App\Models\Protocollo\Pubblicazione;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Pubblicazione degli atti protocollati: numerazione dell'albo, durata e voci. */
class Pubblicazioni
{
    /** Voci della trasparenza: sezioni e sottosezioni. @return list<string> */
    public static function voci(string $dove): array
    {
        return $dove === 'albo' ? config('sito.albo') : collect(config('sito.trasparenza'))->flatMap(fn ($v, $k) => [$k, ...$v[0]])->unique()->values()->all();
    }

    /** @param list<int> $documenti */
    public function pubblica(Registrazione $r, string $dove, string $voce, string $titolo, array $documenti, Carbon $dal, ?Carbon $al, ?User $autore): Pubblicazione
    {
        // Albo: 15 giorni. Trasparenza: cinque anni dal 1° gennaio successivo (art. 8, c. 3, D.Lgs. 33/2013).
        $al ??= $dove === 'albo' ? $dal->copy()->addDays(15) : $dal->copy()->addYears(5)->endOfYear();
        $dati = ['registrazione_id' => $r->id, 'dove' => $dove, 'voce' => $voce, 'titolo' => $titolo, 'documenti' => $documenti, 'dal' => $dal, 'al' => $al, 'autore_id' => $autore?->id];
        if ($dove !== 'albo') {
            return Pubblicazione::create($dati);
        }

        return Cache::lock('numerazione-albo', 10)->block(5, fn () => DB::transaction(function () use ($dati) {
            $anno = now()->year;

            return Pubblicazione::create($dati + ['anno' => $anno, 'numero' => 1 + (int) Pubblicazione::where('anno', $anno)->max('numero')]);
        }));
    }

    /** Voce proposta secondo il documento da cui nasce la registrazione. */
    public static function proposta(Registrazione $r): ?string
    {
        $voce = ['delibera' => 'Organi collegiali', 'verbale' => 'Organi collegiali', 'convocazione' => 'Organi collegiali', 'documento_maggio' => 'Esami', 'circolare' => 'Avvisi'][$r->tipo] ?? (str_starts_with((string) $r->tipo, 'elezion') ? 'Elezioni' : null);

        return $voce ? "albo:$voce" : null;
    }
}
