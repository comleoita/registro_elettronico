<?php

namespace App\Models\Inventario;

use App\Models\Concerns\Tracciabile;
use App\Models\Magazzino\Bene;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bene compreso in un provvedimento di discarico. */
class DiscaricoBene extends Model
{
    use Tracciabile;

    public $timestamps = false;

    protected $table = 'inventario_discarichi_beni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valore_stimato' => 'decimal:2'];
    }

    public function discarico(): BelongsTo
    {
        return $this->belongsTo(Discarico::class);
    }

    public function bene(): BelongsTo
    {
        return $this->belongsTo(Bene::class);
    }
}
