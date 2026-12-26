<?php

namespace App\Models\Protocollo;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Mittente o destinatario di una registrazione, com'era quel giorno. */
class Soggetto extends Model
{
    public const RUOLI = ['mittente' => 'Mittente', 'destinatario' => 'Destinatario', 'conoscenza' => 'Per conoscenza'];

    protected $table = 'protocollo_soggetti';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Mittente e destinatari di un protocollo non si modificano.'));
        static::deleting(fn () => throw new LogicException('Mittente e destinatari di un protocollo non si eliminano.'));
    }
}
