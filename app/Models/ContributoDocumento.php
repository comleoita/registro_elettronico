<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Models\Concerns\ConVersioni;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Parte scritta da un docente per il documento del consiglio di classe. */
class ContributoDocumento extends Model
{
    use ConVersioni, Tracciabile;

    public const CAMPO_TESTO = 'testo';

    protected $table = 'documento_contributi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class];
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoDidattico::class);
    }

    public function cattedra(): BelongsTo
    {
        return $this->belongsTo(Cattedra::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at'])) + (isset($dati['testo']) ? ['testo' => 'aggiornato'] : []);
    }
}
