<?php

namespace App\Models\Protocollo;

use App\Services\ArchivioProtocollo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** File protocollato: copia cifrata e immodificabile, con la sua impronta. */
class Documento extends Model
{
    protected $table = 'protocollo_documenti';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['principale' => 'boolean', 'inserito_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un documento protocollato non si modifica.'));
        static::deleting(fn () => throw new LogicException('Un documento protocollato non si elimina.'));
    }

    public function registrazione(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    public function firme(): HasMany
    {
        return $this->hasMany(Firma::class)->where('stato', '!=', 'tolta')->orderBy('id');
    }

    /** Legge il file e controlla che l'impronta sia ancora quella della registrazione. */
    public function contenuto(): string
    {
        return app(ArchivioProtocollo::class)->leggi($this->percorso, $this->sha256);
    }

    public function pdf(): bool
    {
        return $this->mime === 'application/pdf';
    }

    public function getPesoAttribute(): string
    {
        return $this->dimensione >= 1048576 ? number_format($this->dimensione / 1048576, 1, ',', '').' MB' : max(1, (int) round($this->dimensione / 1024)).' KB';
    }
}
