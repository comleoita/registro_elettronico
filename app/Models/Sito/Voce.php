<?php

namespace App\Models\Sito;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Voce del menu. Quelle con una chiave sono previste dal modello ministeriale: si nascondono, ma non si eliminano. */
class Voce extends Model
{
    protected $table = 'sito_menu';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['visibile' => 'boolean'];
    }

    public function genitore(): BelongsTo
    {
        return $this->belongsTo(self::class, 'genitore_id');
    }

    public function voci(): HasMany
    {
        return $this->hasMany(self::class, 'genitore_id')->orderBy('ordine')->orderBy('id');
    }

    public function contenuto(): BelongsTo
    {
        return $this->belongsTo(Contenuto::class);
    }

    public function getDestinazioneAttribute(): string
    {
        return $this->contenuto?->url ?? (preg_match('#^[a-z]+:#i', (string) $this->url) ? $this->url : url((string) $this->url));
    }

    public function esterna(): bool
    {
        return ! str_starts_with($this->destinazione, url('/'));
    }
}
