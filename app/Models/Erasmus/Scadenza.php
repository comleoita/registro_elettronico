<?php

namespace App\Models\Erasmus;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Adempimento di un progetto. Il registro ne propone alcuni, la scuola li corregge. */
class Scadenza extends Model
{
    use Tracciabile;

    /** Giorni prima della scadenza in cui parte l'avviso. */
    public const PREAVVISO = 10;

    protected $table = 'erasmus_scadenze';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scade_il' => Giorno::class, 'fatta_il' => Giorno::class];
    }

    public function progetto(): BelongsTo
    {
        return $this->belongsTo(Progetto::class);
    }

    public function responsabile(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getStatoAttribute(): string
    {
        return match (true) {
            $this->fatta_il !== null => 'fatta',
            $this->scade_il === null => 'senza_data',
            $this->scade_il < today() => 'scaduta',
            $this->scade_il <= today()->addDays(self::PREAVVISO) => 'vicina',
            default => 'futura',
        };
    }

    public function scopeAperte(Builder $q): void
    {
        $q->whereNull('fatta_il');
    }
}
