<?php

namespace App\Models\Protocollo;

use App\Casts\Giorno;
use App\Services\ArchivioProtocollo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

/** Registro giornaliero di protocollo: il file generato non cambia più. */
class Giornaliero extends Model
{
    protected $table = 'protocollo_giornalieri';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['giorno' => Giorno::class, 'creato_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Il registro giornaliero non si modifica.'));
        static::deleting(fn () => throw new LogicException('Il registro giornaliero non si elimina.'));
    }

    public function marche(): MorphMany
    {
        return $this->morphMany(Marca::class, 'oggetto')->orderBy('id');
    }

    public function contenuto(): string
    {
        return app(ArchivioProtocollo::class)->leggi($this->percorso, $this->sha256);
    }
}
