<?php

namespace App\Models\Sito;

use App\Casts\FormattatoSito;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Elemento extends Model
{
    protected $table = 'sito_elementi';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['testo' => FormattatoSito::class];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function contenuto(): BelongsTo
    {
        return $this->belongsTo(Contenuto::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function getDestinazioneAttribute(): ?string
    {
        return $this->contenuto?->url ?? ($this->url ?: null);
    }

    public function getNomeAttribute(): string
    {
        return $this->titolo ?: ($this->contenuto?->titolo ?? $this->file?->titolo ?? '');
    }
}
