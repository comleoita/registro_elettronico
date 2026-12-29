<?php

namespace App\Models\Erasmus;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Certificato di qualità, premio o titolo di Scuola eTwinning. */
class Riconoscimento extends Model
{
    use Tracciabile;

    public const TIPI = ['ql_nazionale' => 'Certificato di qualità nazionale', 'ql_europeo' => 'Certificato di qualità europeo', 'premio' => 'Premio eTwinning', 'scuola' => 'Scuola eTwinning'];

    public const STATI = ['richiesto' => 'Richiesto', 'ottenuto' => 'Ottenuto', 'negato' => 'Non ottenuto'];

    protected $table = 'etwinning_riconoscimenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class];
    }

    public function progetto(): BelongsTo
    {
        return $this->belongsTo(Progetto::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
