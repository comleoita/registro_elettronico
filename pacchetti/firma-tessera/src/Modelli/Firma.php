<?php

namespace FirmaTessera\Modelli;

use FirmaTessera\Contratti\Archivio;
use FirmaTessera\Contratti\Firmatario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Firma elettronica qualificata chiesta a una persona su un documento. */
class Firma extends Model
{
    public const STATI = ['da_firmare' => 'Da firmare', 'firmata' => 'Firmata', 'rifiutata' => 'Rifiutata', 'tolta' => 'Tolta'];

    protected $guarded = ['id'];

    public function getTable(): string
    {
        return config('firma-tessera.tabelle.firme');
    }

    protected function casts(): array
    {
        return ['certificato' => 'array', 'firmata_il' => 'datetime', 'ordine' => 'integer'];
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class);
    }

    public function firmatario(): MorphTo
    {
        return $this->morphTo();
    }

    public function richiedente(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeDi(Builder $q, Firmatario&Model $persona): void
    {
        $q->whereMorphedTo('firmatario', $persona);
    }

    public function scopeDaFirmare(Builder $q): void
    {
        $q->where('stato', 'da_firmare');
    }

    /** Il file con questa firma e quelle precedenti. */
    public function contenuto(): string
    {
        return app(Archivio::class)->leggi($this->percorso, $this->sha256);
    }
}
