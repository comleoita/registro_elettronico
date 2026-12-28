<?php

namespace App\Models\Aule;

use App\Models\Concerns\Tracciabile;
use App\Models\Plesso;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** Edificio disegnato. Il plesso è indicato per nome nel campo "sede", come per classi e aule. */
class Edificio extends Model
{
    use Tracciabile;

    protected $table = 'edifici';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['mappa' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $e) => Plesso::conosci($e->sede));
        static::deleted(fn (self $e) => isset($e->mappa['file']) ? Storage::delete($e->mappa['file']) : null);
    }

    public function piani(): HasMany
    {
        return $this->hasMany(Piano::class)->orderBy('livello');
    }

    public function plesso(): BelongsTo
    {
        return $this->belongsTo(Plesso::class, 'sede', 'nome');
    }
}
