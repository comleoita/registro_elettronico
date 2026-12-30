<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Situazione dei voti che il Consiglio di classe consegna alle famiglie a metà periodo. */
class Pagellina extends Model
{
    use Tracciabile;

    protected $table = 'pagelline';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['al' => Giorno::class, 'pubblicata_il' => 'datetime'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    public function studenti(): HasMany
    {
        return $this->hasMany(PagellinaStudente::class);
    }
}
