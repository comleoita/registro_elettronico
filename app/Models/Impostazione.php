<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Impostazione extends Model
{
    protected $table = 'impostazioni';

    protected $primaryKey = 'chiave';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('impostazioni'));
        static::deleted(fn () => Cache::forget('impostazioni'));
    }

    public static function leggi(string $chiave, mixed $default = null): mixed
    {
        $tutte = Cache::rememberForever('impostazioni', fn () => static::pluck('valore', 'chiave')->all());

        return $tutte[$chiave] ?? $default;
    }

    public static function scrivi(string $chiave, ?string $valore): void
    {
        static::updateOrCreate(['chiave' => $chiave], ['valore' => $valore]);
    }
}
