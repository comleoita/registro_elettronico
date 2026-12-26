<?php

namespace App\Models;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnnoScolastico extends Model
{
    protected $table = 'anni_scolastici';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inizio' => Giorno::class, 'fine' => Giorno::class, 'corrente' => 'boolean', 'attivato_il' => 'datetime'];
    }

    public function periodi(): HasMany
    {
        return $this->hasMany(Periodo::class);
    }

    public function classi(): HasMany
    {
        return $this->hasMany(Classe::class);
    }
}
