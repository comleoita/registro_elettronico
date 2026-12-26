<?php

namespace App\Models\Sito;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Messaggio in evidenza in cima alla home, con scadenza. */
class AvvisoSito extends Model
{
    protected $table = 'sito_avvisi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class];
    }

    public function scopeAttivi(Builder $q): void
    {
        $oggi = today()->format('Y-m-d');
        $q->where(fn ($w) => $w->whereNull('dal')->orWhere('dal', '<=', $oggi))->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi))->latest('id');
    }
}
