<?php

namespace App\Models;

use App\Support\Collegamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        static::where('user_id', $u->id)->whereNull('letto_il')->where('url', Collegamento::relativo($url))->update(['letto_il' => now()]);
    }
}
