<?php

namespace App\Models\Erasmus;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Partner extends Model
{
    use Tracciabile;

    public const RUOLI = ['ospitante' => 'Scuola o ente ospitante', 'partner' => 'Partner di progetto', 'capofila' => 'Capofila', 'corso' => 'Ente che organizza corsi', 'invio' => 'Scuola che invia'];

    protected $table = 'erasmus_partner';

    protected $guarded = ['id'];

    public function progetto(): BelongsTo
    {
        return $this->belongsTo(Progetto::class);
    }

    public function getDoveAttribute(): string
    {
        return implode(', ', array_filter([$this->citta, config("erasmus.paesi.{$this->paese}.0")]));
    }
}
