<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Services\GestoreScrutinio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Iscrizione extends Model
{
    use Tracciabile;

    protected $table = 'iscrizioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class];
    }

    protected static function booted(): void
    {
        static::updated(fn (self $i) => $i->wasChanged('gruppo_id') && $i->al === null ? GestoreScrutinio::allinea($i->alunno) : null);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function gruppo(): BelongsTo
    {
        return $this->belongsTo(GruppoClasse::class, 'gruppo_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }
}
