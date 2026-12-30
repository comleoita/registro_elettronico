<?php

namespace App\Models\Protocollo;

use App\Services\ArchivioProtocollo;
use FirmaTessera\Modelli\Documento as DocumentoFirma;
use FirmaTessera\Modelli\Firma;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Collection;
use LogicException;
use RuntimeException;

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

    public function verifica(): HasOne
    {
        return $this->hasOne(Verifica::class);
    }

    public function marche(): MorphMany
    {
        return $this->morphMany(Marca::class, 'oggetto')->orderBy('id');
    }

    /** Copia con il timbro su cui si mettono le firme digitali. */
    public function copiaFirma(): MorphOne
    {
        return $this->morphOne(DocumentoFirma::class, 'modello');
    }

    /** Firme digitali chieste e fatte. @return Collection<int, Firma> */
    public function firme(): Collection
    {
        return collect($this->copiaFirma?->firme)->where('stato', '!=', 'tolta')->sortBy('id')->values();
    }

    /** Legge il file e controlla che l'impronta sia ancora quella della registrazione. */
    public function contenuto(): string
    {
        if ($this->registrazione->scartata_il) {
            throw new RuntimeException('Il file è stato eliminato con lo scarto del '.$this->registrazione->scartata_il->format('d/m/Y').'.');
        }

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
