<?php

namespace App\Models\Api;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Token di accesso o di rinnovo: si conserva solo l'impronta. */
class Token extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'api_token';

    protected $guarded = ['id'];

    protected $hidden = ['impronta'];

    protected function casts(): array
    {
        return ['scade_il' => 'datetime', 'usato_il' => 'datetime'];
    }

    public function dispositivo(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class);
    }
}
