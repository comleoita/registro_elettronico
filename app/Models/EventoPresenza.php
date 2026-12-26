<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventoPresenza extends Model
{
    use Tracciabile;

    protected $table = 'eventi_presenza';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'deroga' => 'boolean', 'giustificata_il' => 'datetime'];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function giustificatore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'giustificata_da');
    }

    public function giustificata(): bool
    {
        return $this->giustificata_il !== null;
    }
}
