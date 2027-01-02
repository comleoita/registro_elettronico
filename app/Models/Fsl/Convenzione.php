<?php

namespace App\Models\Fsl;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Convenzione con una struttura ospitante: si prepara qui, si firma fuori dal registro, la copia firmata torna qui. */
class Convenzione extends Model
{
    use Protocollabile, Tracciabile;

    public const STATI = ['bozza' => 'Bozza', 'da_firmare' => 'Da firmare', 'attiva' => 'Attiva', 'in_scadenza' => 'In scadenza', 'scaduta' => 'Scaduta', 'chiusa' => 'Chiusa'];

    /** Giorni prima della fine in cui compare "in scadenza". */
    public const PREAVVISO = 60;

    protected $table = 'fsl_convenzioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'testo' => Formattato::class, 'preparata_il' => 'datetime', 'chiusa_il' => 'datetime'];
    }

    public function struttura(): BelongsTo
    {
        return $this->belongsTo(Struttura::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function percorsi(): HasMany
    {
        return $this->hasMany(Percorso::class);
    }

    public function documenti(): MorphMany
    {
        return $this->morphMany(Documento::class, 'soggetto')->latest('id');
    }

    public function collegamenti(): HasMany
    {
        return $this->hasMany(Collegamento::class)->latest('id');
    }

    /** Il file firmato online dall'azienda, in attesa della firma del dirigente. */
    public function getDallAziendaAttribute(): ?Documento
    {
        return $this->documenti->first(fn ($d) => $d->tipo === 'azienda' && ! $d->sostituito_il);
    }

    /** La copia firmata in vigore; le precedenti restano in archivio. */
    public function getFirmataAttribute(): ?Documento
    {
        return $this->documenti->first(fn ($d) => $d->tipo === 'firmato' && ! $d->sostituito_il);
    }

    public function getStatoAttribute(): string
    {
        return match (true) {
            $this->chiusa_il !== null => 'chiusa',
            $this->firmata === null => $this->preparata_il || $this->testo === null ? 'da_firmare' : 'bozza',
            $this->al < today() => 'scaduta',
            $this->al <= today()->addDays(self::PREAVVISO) => 'in_scadenza',
            default => 'attiva',
        };
    }

    /** Firmate, non chiuse e non scadute: solo da queste può nascere un percorso. */
    public function scopeInVigore(Builder $q): void
    {
        $q->whereNull('chiusa_il')->where('fsl_convenzioni.al', '>=', today()->format('Y-m-d'))->whereHas('documenti', fn ($d) => $d->where('tipo', 'firmato')->whereNull('sostituito_il'));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at'])) + (isset($dati['testo']) ? ['testo' => 'aggiornato'] : []);
    }
}
