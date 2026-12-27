<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\PerGruppo;
use App\Models\Concerns\Tracciabile;
use App\Services\IterRichieste;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lezione extends Model
{
    use PerGruppo, Tracciabile;

    protected $table = 'lezioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'educazione_civica' => 'boolean', 'orientamento' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::created(fn (self $s) => app(IterRichieste::class)->riallinea($s->classe_id, $s->data));
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }
}
