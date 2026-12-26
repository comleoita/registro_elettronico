<?php

namespace App\Models\Protocollo;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Traccia di ogni variazione consentita e delle annotazioni: si può solo aggiungere. */
class Variazione extends Model
{
    protected $table = 'protocollo_variazioni';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['creata_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La storia di un protocollo non si modifica.'));
        static::deleting(fn () => throw new LogicException('La storia di un protocollo non si elimina.'));
    }
}
