<?php

namespace App\Models\Inventario;

use App\Models\Concerns\Tracciabile;
use App\Models\Magazzino\Bene;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Variazione comunicata da un sub-consegnatario al consegnatario. */
class Segnalazione extends Model
{
    use Tracciabile;

    protected $table = 'inventario_segnalazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['vista_il' => 'datetime'];
    }

    public function bene(): BelongsTo
    {
        return $this->belongsTo(Bene::class);
    }
}
