<?php

namespace App\Models;

use App\Services\Notifiche;
use App\Services\Sms;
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
        return ['email' => 'array', 'telegram' => 'array', 'sms' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vuole(string $canale, string $evento): bool
    {
        // La scuola può togliere un avviso dagli SMS anche dopo che qualcuno lo ha scelto.
        return ($canale !== 'telegram' || $this->telegram_chat) && ($canale !== 'sms' || in_array(Notifiche::voce($evento), Sms::eventi(), true)) && in_array(Notifiche::voce($evento), $this->$canale ?? [], true);
    }
}
