<?php

namespace App\Models\Scioperi;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Persona scelta per un servizio da garantire durante lo sciopero (contingente). */
class Servizio extends Model
{
    public const TIPI = ['Scrutini finali', 'Esami finali e di idoneità', 'Vigilanza durante la mensa', 'Pagamento degli stipendi', 'Vigilanza di impianti e apparecchiature', 'Rifiuti tossici e nocivi', 'Cura degli animali nell\'azienda agraria', 'Vigilanza notturna in convitto'];

    protected $table = 'sciopero_servizi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sostituzione_chiesta_il' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
