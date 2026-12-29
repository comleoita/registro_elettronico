<?php

namespace App\Models\Mensa;

use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Iscrizione di un alunno al servizio mensa in un anno scolastico, con i giorni della settimana. */
class Iscrizione extends Model
{
    use Tracciabile;

    public const GIORNI = [1 => 'lunedì', 2 => 'martedì', 3 => 'mercoledì', 4 => 'giovedì', 5 => 'venerdì', 6 => 'sabato'];

    protected $table = 'mensa_iscrizioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['giorni' => 'array', 'dal' => Giorno::class, 'al' => Giorno::class, 'da_casa' => 'boolean'];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function fascia(): BelongsTo
    {
        return $this->belongsTo(Fascia::class);
    }

    /** Vero se in quel giorno l'alunno è atteso a mensa. */
    public function vale(Carbon $giorno): bool
    {
        return in_array($giorno->dayOfWeekIso, $this->giorni) && $this->dal <= $giorno && (! $this->al || $this->al >= $giorno);
    }

    public function scopeNelGiorno(Builder $q, Carbon $giorno): void
    {
        $g = $giorno->format('Y-m-d');
        $q->where('anno_scolastico_id', anno_corrente()?->id)->where('dal', '<=', $g)->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $g));
    }

    public function getGiorniTestoAttribute(): string
    {
        return collect($this->giorni)->map(fn ($g) => mb_substr(self::GIORNI[$g] ?? '', 0, 3))->join(', ');
    }
}
