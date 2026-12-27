<?php

namespace App\Models\Api;

use App\Models\Sso\Applicazione;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Telefono o tablet collegato con un'app: vale finché non è scollegato o non scade. */
class Dispositivo extends Model
{
    protected $table = 'api_dispositivi';

    protected $guarded = ['id'];

    protected $hidden = ['versione', 'spinta_token'];

    protected function casts(): array
    {
        return ['ultimo_uso' => 'datetime', 'scade_il' => 'datetime', 'revocato_il' => 'datetime', 'spinta_token' => 'encrypted'];
    }

    public function applicazione(): BelongsTo
    {
        return $this->belongsTo(Applicazione::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function token(): HasMany
    {
        return $this->hasMany(Token::class);
    }

    public function valido(): bool
    {
        return $this->revocato_il === null && $this->scade_il > now();
    }

    public function scopeValidi(Builder $q): void
    {
        $q->whereNull('revocato_il')->where('scade_il', '>', now());
    }
}
