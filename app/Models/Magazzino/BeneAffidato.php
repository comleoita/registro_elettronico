<?php

namespace App\Models\Magazzino;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un bene dentro un affidamento, dalla consegna alla restituzione. */
class BeneAffidato extends Model
{
    use Tracciabile;

    public $timestamps = false;

    protected $table = 'magazzino_beni_affidati';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['restituito_il' => Giorno::class];
    }

    public function bene(): BelongsTo
    {
        return $this->belongsTo(Bene::class);
    }

    public function affidamento(): BelongsTo
    {
        return $this->belongsTo(Affidamento::class);
    }
}
