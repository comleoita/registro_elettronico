<?php

namespace App\Models\Protocollo;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Raccomandata spedita e ricevuta di ritorno. */
class Raccomandata extends Model
{
    public const ESITI = ['attesa' => 'In attesa della ricevuta', 'consegnata' => 'Consegnata', 'giacenza' => 'Compiuta giacenza', 'respinta' => 'Tornata indietro'];

    protected $table = 'protocollo_raccomandate';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['spedita_il' => Giorno::class, 'esito_il' => Giorno::class];
    }

    public function registrazione(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class);
    }

    public function scopeSenzaRicevuta(Builder $q): void
    {
        $q->where('esito', 'attesa')->where('spedita_il', '<=', today()->subDays(30)->format('Y-m-d'));
    }
}
