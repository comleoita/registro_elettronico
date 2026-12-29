<?php

namespace App\Models\Inventario;

use App\Models\Aula;
use App\Models\Concerns\Tracciabile;
use App\Models\Magazzino\Bene;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bene controllato in una ricognizione, oppure trovato e non ancora iscritto. */
class Rilievo extends Model
{
    use Tracciabile;

    public const ESITI = ['trovato' => 'Trovato', 'mancante' => 'Mancante', 'inservibile' => 'Non più utilizzabile', 'non_iscritto' => 'Trovato, non iscritto'];

    public $timestamps = false;

    protected $table = 'inventario_rilievi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valore_prima' => 'decimal:2', 'valore_nuovo' => 'decimal:2'];
    }

    public function ricognizione(): BelongsTo
    {
        return $this->belongsTo(Ricognizione::class);
    }

    public function bene(): BelongsTo
    {
        return $this->belongsTo(Bene::class);
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }
}
