<?php

namespace App\Models\Fsl;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Presenza presso la struttura. Le ore valgono solo dopo la convalida. */
class Giornata extends Model
{
    use Tracciabile;

    protected $table = 'fsl_giornate';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'convalidata_il' => 'datetime', 'minuti' => 'integer'];
    }

    public function percorso(): BelongsTo
    {
        return $this->belongsTo(Percorso::class);
    }

    public function convalida(): BelongsTo
    {
        return $this->belongsTo(User::class, 'convalidata_da');
    }
}
