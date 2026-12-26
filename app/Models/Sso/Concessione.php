<?php

namespace App\Models\Sso;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Codice monouso e token rilasciati a un servizio: si conservano solo le impronte. */
class Concessione extends Model
{
    protected $table = 'sso_concessioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['accesso_il' => 'datetime', 'scade_il' => 'datetime', 'usato' => 'boolean'];
    }

    public function applicazione(): BelongsTo
    {
        return $this->belongsTo(Applicazione::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
