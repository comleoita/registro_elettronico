<?php

namespace App\Models\Sito;

use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Trasferimento dei contenuti dal sito che la scuola aveva prima. */
class Importazione extends Model
{
    use Tracciabile;

    /** analisi: cerca i contenuti; pronta: si sceglie; copia e collegamenti: in corso; finita. */
    public const STATI = ['analisi' => 'Ricerca dei contenuti', 'pronta' => 'Da avviare', 'copia' => 'Copia in corso', 'collegamenti' => 'Sistemazione dei collegamenti', 'finita' => 'Finita'];

    protected $table = 'sito_importazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cursore' => 'array', 'scelte' => 'array', 'sezioni' => 'array'];
    }

    public function voci(): HasMany
    {
        return $this->hasMany(VoceImportata::class)->orderBy('id');
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inCorso(): bool
    {
        return in_array($this->stato, ['analisi', 'copia', 'collegamenti'], true);
    }

    public function getHostAttribute(): string
    {
        return (string) parse_url($this->indirizzo, PHP_URL_HOST);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['cursore', 'sezioni', 'messaggio', 'created_at', 'updated_at']));
    }
}
