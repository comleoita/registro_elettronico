<?php

namespace App\Models\Aule;

use App\Models\Aula;
use App\Services\Aule\Geometria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Parte del disegno di un piano. I punti sono in metri, con le y che crescono verso il basso. */
class Spazio extends Model
{
    /** Tipo => nome, si collega a un'aula, si può mostrare fuori dalla scuola. */
    public const TIPI = [
        'perimetro' => ['Perimetro', false, true],
        'aula' => ['Aula', true, false],
        'laboratorio' => ['Laboratorio', true, false],
        'palestra' => ['Palestra', true, false],
        'altro' => ['Altro locale', true, false],
        'corridoio' => ['Corridoio o atrio', false, true],
        'scala' => ['Scala', false, true],
        'ascensore' => ['Ascensore', false, true],
        'servizi' => ['Servizi igienici', false, true],
        'ufficio' => ['Ufficio', false, false],
        'tecnico' => ['Locale tecnico o riservato', false, false],
    ];

    protected $table = 'spazi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['punti' => 'array', 'porte' => 'array', 'ordine' => 'integer'];
    }

    /** @return list<string> tipi che si vedono anche fuori, senza nome */
    public static function comuni(): array
    {
        return array_keys(array_filter(self::TIPI, fn ($t) => $t[2]));
    }

    public function piano(): BelongsTo
    {
        return $this->belongsTo(Piano::class);
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function getAreaAttribute(): float
    {
        return Geometria::area($this->punti);
    }

    public function getEtichettaAttribute(): string
    {
        return $this->aula?->nome ?? ($this->nome ?: self::TIPI[$this->tipo][0]);
    }
}
