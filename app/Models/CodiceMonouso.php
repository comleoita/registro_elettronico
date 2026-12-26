<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Codice casuale a scadenza, valido una sola volta: password dimenticata, conferma dell'email, collegamento a Telegram. */
class CodiceMonouso extends Model
{
    protected $table = 'codici_monouso';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['scade_il' => 'datetime', 'usato_il' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Il codice in chiaro si ottiene solo qui; uno nuovo annulla i precedenti dello stesso tipo. */
    public static function crea(User $u, string $tipo, int $minuti, ?string $dato = null): string
    {
        $codice = bin2hex(random_bytes(24));
        static::where(['user_id' => $u->id, 'tipo' => $tipo])->delete();
        static::create(['user_id' => $u->id, 'tipo' => $tipo, 'impronta' => hash('sha256', $codice), 'dato' => $dato, 'scade_il' => now()->addMinutes($minuti)]);

        return $codice;
    }

    public static function trova(string $tipo, string $codice): ?self
    {
        return static::with('user')->where('tipo', $tipo)->where('impronta', hash('sha256', $codice))->whereNull('usato_il')->where('scade_il', '>', now())->first();
    }

    /** Vero solo per la prima richiesta che lo usa, anche se ne arrivano due insieme. */
    public function consuma(): bool
    {
        return static::whereKey($this->id)->whereNull('usato_il')->where('scade_il', '>', now())->update(['usato_il' => now()]) === 1;
    }
}
