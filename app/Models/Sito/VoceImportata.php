<?php

namespace App\Models\Sito;

use App\Services\Importa\Voce;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una pagina trovata nel vecchio sito. Stati: trovata, attesa, copiata, collegata, vuota, errore. */
class VoceImportata extends Model
{
    protected $table = 'sito_importazione_voci';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['dati' => 'array', 'data' => 'datetime'];
    }

    public function contenuto(): BelongsTo
    {
        return $this->belongsTo(Contenuto::class);
    }

    public function voce(): Voce
    {
        return new Voce($this->origine, $this->tipo, $this->titolo, $this->url, $this->data?->format('Y-m-d H:i:s'), $this->dati ?? []);
    }
}
