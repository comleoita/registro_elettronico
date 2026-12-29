<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Periodo di studio in una scuola straniera: vale come frequenza, quindi in quei giorni non ci sono assenze. */
class PeriodoEstero extends Model
{
    use Tracciabile;

    protected $table = 'periodi_estero';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    /** Periodi degli alunni indicati, per alunno. @return Collection<int, Collection<int, self>> */
    public static function di(iterable $alunni): Collection
    {
        return self::whereIn('alunno_id', collect($alunni))->orderBy('dal')->get()->groupBy('alunno_id')->toBase();
    }

    /** Viaggio Erasmus di pochi giorni: conta per le presenze, ma lo studente si valuta come sempre. */
    public function breve(): bool
    {
        return $this->mobilita_id !== null && $this->dal->diffInDays($this->al) < 29;
    }

    public function comprende(mixed $data): bool
    {
        $g = Carbon::parse($data)->format('Y-m-d');

        return $this->dal->format('Y-m-d') <= $g && $g <= $this->al->format('Y-m-d');
    }

    /** Alunni all'estero in un giorno. @return Collection<int, self> per alunno */
    public static function nelGiorno(iterable $alunni, mixed $data): Collection
    {
        return self::di($alunni)->map(fn ($p) => $p->first(fn ($x) => $x->comprende($data)))->filter();
    }
}
