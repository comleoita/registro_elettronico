<?php

namespace App\Models\Protocollo;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Voce del titolario di classificazione: titolo, classe o sottovoce aggiunta dalla scuola. */
class Voce extends Model
{
    use Tracciabile;

    protected $table = 'protocollo_voci';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ufficiale' => 'boolean', 'attiva' => 'boolean', 'conservazione' => 'integer'];
    }

    public function genitore(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    public function voci(): HasMany
    {
        return $this->hasMany(self::class, 'genitore_id')->orderBy('ordine')->orderBy('codice');
    }

    public static function trova(self|int|string|null $v): ?self
    {
        return match (true) {
            $v === null || $v === '' => null, $v instanceof self => $v, is_int($v) || ctype_digit($v) => self::find((int) $v), default => self::firstWhere('codice', $v)
        };
    }

    public function getEtichettaAttribute(): string
    {
        return "{$this->codice} {$this->nome}";
    }

    /** Voci utilizzabili per classificare un documento: dal secondo livello in giù. @return array<int, string> */
    public static function scelte(?int $anche = null): array
    {
        return self::where('livello', '>', 1)->where(fn ($q) => $q->where('attiva', true)->when($anche, fn ($w) => $w->orWhere('id', $anche)))->orderBy('ordine')->orderBy('codice')->get()->mapWithKeys(fn ($v) => [$v->id => $v->etichetta])->all();
    }

    public static function anni(?int $n): string
    {
        return $n === null ? 'Secondo il massimario' : ($n === 9999 ? 'Senza limite di tempo' : "$n ".($n === 1 ? 'anno' : 'anni'));
    }
}
