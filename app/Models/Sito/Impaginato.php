<?php

namespace App\Models\Sito;

use App\Models\User;
use App\Services\Giornalino\Gioco;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un numero del giornalino in lavorazione nell'impaginatore. */
class Impaginato extends Model
{
    protected $table = 'minisito_impaginati';

    protected $guarded = ['id'];

    protected $casts = ['documento' => 'array', 'data' => 'date', 'pubblicato_il' => 'datetime', 'versione' => 'integer'];

    public function minisito(): BelongsTo
    {
        return $this->belongsTo(Minisito::class);
    }

    /** Il numero pubblicato sul minisito, se c'è. */
    public function contenuto(): BelongsTo
    {
        return $this->belongsTo(MinisitoContenuto::class);
    }

    public function redattore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Immagini usate nelle pagine. @return list<int> */
    public function immagini(): array
    {
        return collect($this->documento['pagine'] ?? [])->flatMap(fn ($p) => $p['blocchi'] ?? [])->flatMap(fn ($b) => [$b['file'] ?? null, $b['logo'] ?? null, ...Gioco::immagini($b['dati'] ?? [])])->filter()->unique()->values()->all();
    }
}
