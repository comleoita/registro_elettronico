<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Sostituzione extends Model
{
    use Tracciabile;

    protected $table = 'sostituzioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class];
    }

    public function cattedra(): BelongsTo
    {
        return $this->belongsTo(Cattedra::class);
    }

    public function supplente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    /** Righe valide in una certa data (estremi inclusi, null = senza limite). */
    public function scopeValideIl(Builder $q, mixed $data = null): void
    {
        $g = Carbon::parse($data ?? today())->format('Y-m-d');
        $q->where(fn ($w) => $w->whereNull($this->getTable().'.dal')->orWhere($this->getTable().'.dal', '<=', $g))
            ->where(fn ($w) => $w->whereNull($this->getTable().'.al')->orWhere($this->getTable().'.al', '>=', $g));
    }
}
