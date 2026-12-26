<?php

namespace App\Models\Sito;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Argomento extends Model
{
    protected $table = 'sito_argomenti';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['nel_menu' => 'boolean'];
    }

    public function contenuti(): BelongsToMany
    {
        return $this->belongsToMany(Contenuto::class, 'sito_argomento_contenuto');
    }

    public function getUrlAttribute(): string
    {
        return url('argomenti/'.$this->slug);
    }

    /** Dai nomi separati da virgola agli argomenti, creando quelli nuovi. */
    public static function daTesto(?string $testo): Collection
    {
        return collect(explode(',', (string) $testo))->map(fn ($n) => Str::limit(trim($n), 60, ''))->filter(fn ($n) => Str::slug($n) !== '')->unique(fn ($n) => Str::slug($n))->take(12)
            ->map(fn ($n) => self::firstOrCreate(['slug' => Str::slug($n)], ['nome' => Str::ucfirst($n)]))->values();
    }
}
