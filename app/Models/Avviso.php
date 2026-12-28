<?php

namespace App\Models;

use App\Support\Collegamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Avviso mostrato nel registro a un singolo utente. */
class Avviso extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'avvisi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['letto_il' => 'datetime', 'riepilogo' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Chi apre direttamente la pagina ha già visto l'avviso che la segnala. */
    public static function segnaLetti(User $u, string $url): void
    {
        self::visti($u, [Collegamento::relativo($url)]);
    }

    /** @param  list<?string>  $url  indirizzi interni */
    public static function visti(User $u, array $url): void
    {
        $q = fn () => static::where('user_id', $u->id)->whereNull('letto_il')->whereIn('url', array_filter($url));
        $q()->where('evento', '!=', 'elezione')->update(['letto_il' => now()]);
        // Per le elezioni l'ora vera farebbe capire quando una persona ha votato.
        $q()->where('evento', 'elezione')->toBase()->update(['letto_il' => DB::raw('created_at')]);
    }

    /** Riunioni passate e supplenze già fatte non sono più da leggere. */
    public static function scaduti(): void
    {
        static::whereNull('letto_il')->where('evento', 'riunione')->where('created_at', '<', today())
            ->whereIn('url', Riunione::whereDate('data', '<', today())->pluck('id')->map(fn ($id) => "/riunioni/$id"))
            ->update(['letto_il' => now()]);
        static::whereNull('letto_il')->where('evento', 'sostituzione')->select('id', 'titolo')->chunkById(500, function ($avvisi) {
            $fatte = $avvisi->filter(fn ($a) => preg_match('#(\d\d)/(\d\d)/(\d{4})#', $a->titolo, $m) && "$m[3]-$m[2]-$m[1]" < today()->format('Y-m-d'));
            static::whereIn('id', $fatte->modelKeys())->update(['letto_il' => now()]);
        });
    }
}
