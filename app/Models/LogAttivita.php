<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogAttivita extends Model
{
    protected $table = 'log_attivita';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['dati' => 'array', 'creato_il' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function scrivi(string $azione, ?Model $oggetto = null, array $dati = [], ?int $userId = null): void
    {
        // Da riga di comando (installazione, dati dimostrativi) non c'è un utente da tracciare.
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        $chiave = $oggetto?->getKey();
        if ($chiave !== null && ! is_numeric($chiave)) {
            $dati += ['chiave' => $chiave]; // la colonna accetta solo numeri
            $chiave = null;
        }
        static::create([
            'user_id' => $userId ?? auth()->id(),
            'azione' => $azione,
            'oggetto' => $oggetto ? class_basename($oggetto) : null,
            'oggetto_id' => $chiave,
            'dati' => $dati ?: null,
            'ip' => request()->ip(),
            'creato_il' => now(),
        ]);
    }
}
