<?php

namespace App\Models\Magazzino;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un articolo di una richiesta: quanto è stato chiesto e quanto è stato approvato. */
class RigaRichiesta extends Model
{
    public $timestamps = false;

    protected $table = 'magazzino_richieste_righe';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['chiesti' => 'integer', 'approvati' => 'integer'];
    }

    public function articolo(): BelongsTo
    {
        return $this->belongsTo(Articolo::class);
    }

    public function richiesta(): BelongsTo
    {
        return $this->belongsTo(RichiestaMateriale::class, 'richiesta_id');
    }
}
