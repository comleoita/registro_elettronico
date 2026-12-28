<?php

namespace App\Models\Protocollo;

use App\Models\User;
use App\Services\ArchivioProtocollo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Firma elettronica qualificata chiesta a una persona su un documento protocollato. */
class Firma extends Model
{
    public const STATI = ['da_firmare' => 'Da firmare', 'firmata' => 'Firmata', 'rifiutata' => 'Rifiutata', 'tolta' => 'Tolta'];

    protected $table = 'protocollo_firme';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['certificato' => 'array', 'firmata_il' => 'datetime'];
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Copia con il timbro, com'era prima di qualsiasi firma. */
    public function base(): string
    {
        return app(ArchivioProtocollo::class)->leggi($this->base_percorso, $this->base_sha256);
    }

    public function contenuto(): string
    {
        return app(ArchivioProtocollo::class)->leggi($this->percorso, $this->sha256);
    }

    /** Ultima versione firmata di un documento: contiene anche le firme precedenti, quindi è sempre la più grande. */
    public static function ultima(Documento $d): ?self
    {
        return self::where(['documento_id' => $d->id, 'stato' => 'firmata'])->orderByDesc('dimensione')->orderByDesc('id')->first();
    }
}
