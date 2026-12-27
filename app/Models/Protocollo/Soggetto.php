<?php

namespace App\Models\Protocollo;

use App\Models\Alunno;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Mittente o destinatario di una registrazione, com'era quel giorno. */
class Soggetto extends Model
{
    public const RUOLI = ['mittente' => 'Mittente', 'destinatario' => 'Destinatario', 'conoscenza' => 'Per conoscenza'];

    protected $table = 'protocollo_soggetti';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    /** Codice fiscale di chi scrive o riceve: per un genitore è il suo, non quello del figlio. */
    public function getFiscaleAttribute(): ?string
    {
        return $this->user_id ? $this->user?->fiscale() : ($this->alunno?->codice_fiscale ?: null);
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Mittente e destinatari di un protocollo non si modificano.'));
        static::deleting(fn () => throw new LogicException('Mittente e destinatari di un protocollo non si eliminano.'));
    }
}
