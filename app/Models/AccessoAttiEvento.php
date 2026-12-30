<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Riga dello storico di una richiesta di accesso: si aggiunge e basta. */
class AccessoAttiEvento extends Model
{
    protected $table = 'accessi_atti_eventi';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nota' => 'encrypted', 'creato_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Lo storico non si modifica.'));
        static::deleting(fn () => throw new LogicException('Lo storico non si cancella.'));
    }
}
