<?php

namespace App\Models\Fsl;

use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Copia firmata o documento di una convenzione o di un percorso. Il contenuto non si modifica: una nuova copia sostituisce la precedente. */
class Documento extends Model
{
    use Tracciabile;

    public const TIPI = ['firmato' => 'Copia firmata', 'rischi' => 'Valutazione dei rischi', 'presenze' => 'Foglio presenze firmato', 'valutazione' => 'Valutazione della struttura', 'altro' => 'Altro documento'];

    /** Dalla scansione di una firma su carta o da un file già firmato con un dispositivo di firma digitale. */
    public const FIRME = ['carta' => 'Firmata su carta', 'digitale' => 'Firmata digitalmente'];

    protected $table = 'fsl_documenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['conforme_il' => 'datetime', 'sostituito_il' => 'datetime'];
    }

    public function soggetto(): MorphTo
    {
        return $this->morphTo();
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confrontatore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conforme_da');
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['percorso', 'created_at', 'updated_at']));
    }
}
