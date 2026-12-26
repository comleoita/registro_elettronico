<?php

namespace App\Models;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Periodo extends Model
{
    protected $table = 'periodi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inizio' => Giorno::class, 'fine' => Giorno::class, 'finale' => 'boolean'];
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public static function per(mixed $data): ?self
    {
        $g = Carbon::parse($data)->format('Y-m-d');

        return anno_corrente()?->periodi->first(fn ($p) => $p->inizio->format('Y-m-d') <= $g && $p->fine->format('Y-m-d') >= $g);
    }
}
