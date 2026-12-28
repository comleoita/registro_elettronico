<?php

namespace App\Models\Aule;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Piano di un edificio: 0 è il piano terra, i numeri negativi sono interrati. */
class Piano extends Model
{
    use Tracciabile;

    protected $table = 'edifici_piani';

    protected $guarded = ['id'];

    private ?bool $ascensore = null;

    protected function casts(): array
    {
        return ['livello' => 'integer', 'versione' => 'integer'];
    }

    public static function nomeDi(int $livello): string
    {
        return match (true) {
            $livello === 0 => 'Piano terra', $livello === -1 => 'Seminterrato', $livello < -1 => 'Interrato '.abs($livello), default => "Piano $livello"
        };
    }

    public function edificio(): BelongsTo
    {
        return $this->belongsTo(Edificio::class);
    }

    public function spazi(): HasMany
    {
        return $this->hasMany(Spazio::class)->orderBy('ordine')->orderBy('id');
    }

    public function ascensore(): bool
    {
        return $this->ascensore ??= $this->relationLoaded('spazi') ? $this->spazi->contains('tipo', 'ascensore') : $this->spazi()->where('tipo', 'ascensore')->exists();
    }

    /** "Piano 1", con il nome dell'edificio se la scuola ne ha più di uno. */
    public function getNomeCompletoAttribute(): string
    {
        return once(fn () => Edificio::count()) > 1 ? "{$this->edificio->nome}, {$this->nome}" : $this->nome;
    }
}
