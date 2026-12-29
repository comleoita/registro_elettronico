<?php

namespace App\Models\Inventario;

use App\Casts\Giorno;
use App\Models\Allegato;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

/** Provvedimento del dirigente che toglie dei beni dall'inventario (artt. 33 e 34, D.I. 129/2018). */
class Discarico extends Model
{
    use Protocollabile, Tracciabile;

    public const CAUSE = [
        'furto' => 'Furto', 'forza_maggiore' => 'Causa di forza maggiore', 'inservibile' => 'Non più utilizzabile, da smaltire',
        'vendita' => 'Vendita', 'gratuita' => 'Cessione gratuita dopo gara deserta', 'trattativa' => 'Trattativa privata dopo gara deserta', 'ente' => 'Cessione a un\'altra scuola o ente pubblico', 'restituzione' => 'Restituzione al proprietario',
    ];

    protected $table = 'inventario_discarichi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'verbale_il' => Giorno::class, 'avviso_il' => Giorno::class, 'offerte_entro' => Giorno::class, 'commissione' => 'array', 'offerte' => 'array', 'gara_deserta' => 'boolean', 'corrispettivo' => 'decimal:2'];
    }

    /** Dopo l'emissione il provvedimento resta com'è. */
    protected static function booted(): void
    {
        $vieta = fn (self $d) => $d->getOriginal('stato') === 'emesso' ? throw new LogicException('Un provvedimento emesso non si modifica.') : null;
        static::updating($vieta);
        static::deleting($vieta);
    }

    public function righe(): HasMany
    {
        return $this->hasMany(DiscaricoBene::class);
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    public function emesso(): bool
    {
        return $this->stato === 'emesso';
    }
}
