<?php

namespace App\Models\Protocollo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** Marca temporale (RFC 3161): prova che un file esisteva in un certo momento. */
class Marca extends Model
{
    protected $table = 'protocollo_marche';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ora' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Una marca temporale non si modifica.'));
    }

    public function oggetto(): MorphTo
    {
        return $this->morphTo();
    }
}
