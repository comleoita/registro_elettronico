<?php

namespace App\Models;

use App\Services\Notifiche;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Eventi che l'utente vuole ricevere su ciascun canale. Senza una scelta esplicita non parte nulla. */
class PreferenzaNotifiche extends Model
{
    protected $table = 'preferenze_notifiche';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['email' => 'array', 'telegram' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vuole(string $canale, string $evento): bool
    {
        return ($canale !== 'telegram' || $this->telegram_chat) && in_array(Notifiche::voce($evento), $this->$canale ?? [], true);
    }
}
