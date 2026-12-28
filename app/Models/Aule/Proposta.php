<?php

namespace App\Models\Aule;

use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Disposizione delle classi da guardare e ritoccare: vale solo dopo la conferma. */
class Proposta extends Model
{
    use Tracciabile;

    protected $table = 'aule_proposte';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['assegnazioni' => 'array', 'bloccate' => 'array', 'prima' => 'array', 'confermata_il' => 'datetime'];
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function datiPerLog(array $dati): array
    {
        return array_intersect_key($dati, array_flip(['nome', 'confermata_il']));
    }
}
