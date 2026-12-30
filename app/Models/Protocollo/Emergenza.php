<?php

namespace App\Models\Protocollo;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Periodo in cui il protocollo si è tenuto sul registro di emergenza. */
class Emergenza extends Model
{
    use Tracciabile;

    protected $table = 'protocollo_emergenze';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => 'datetime', 'al' => 'datetime', 'conteggi' => 'array'];
    }

    /** Dopo 24 ore serve un provvedimento per proseguire (art. 63, c. 2, D.P.R. 445/2000). */
    public function oltre(): bool
    {
        return ! $this->al && ! $this->proroga && $this->dal < now()->subDay();
    }

    public function registrazioni(): HasMany
    {
        return $this->hasMany(Registrazione::class)->orderBy('emergenza_numero');
    }
}
