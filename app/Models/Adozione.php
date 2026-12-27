<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un libro nell'elenco di una classe. */
class Adozione extends Model
{
    use Tracciabile;

    protected $table = 'libri_adozioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prezzo' => 'float', 'nuova' => 'boolean', 'da_acquistare' => 'boolean', 'consigliato' => 'boolean'];
    }

    public function elenco(): BelongsTo
    {
        return $this->belongsTo(ElencoLibri::class, 'elenco_id');
    }

    public function libro(): BelongsTo
    {
        return $this->belongsTo(Libro::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function proponente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposto_da');
    }

    /** Conta nella spesa della classe: i consigliati sono facoltativi e i libri già posseduti si sono pagati prima. */
    public function conta(): bool
    {
        return $this->da_acquistare && ! $this->consigliato;
    }
}
