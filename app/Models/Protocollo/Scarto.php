<?php

namespace App\Models\Protocollo;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Proposta di scarto: dall'elenco dei documenti scaduti all'eliminazione autorizzata dalla Soprintendenza archivistica. */
class Scarto extends Model
{
    use Tracciabile;

    public const STATI = ['proposta' => 'Da controllare', 'inviata' => 'In attesa dell\'autorizzazione', 'autorizzata' => 'Autorizzata', 'eseguita' => 'Eseguita', 'annullata' => 'Annullata'];

    protected $table = 'protocollo_scarti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inviata_il' => Giorno::class, 'autorizzata_il' => Giorno::class, 'eseguito_il' => 'datetime'];
    }

    public function righe(): HasMany
    {
        return $this->hasMany(RigaScarto::class);
    }

    public function verbale(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    public function scopeAperti(Builder $q): void
    {
        $q->whereIn('stato', ['proposta', 'inviata', 'autorizzata']);
    }
}
