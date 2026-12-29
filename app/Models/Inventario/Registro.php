<?php

namespace App\Models\Inventario;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\Magazzino\Bene;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Inventario di una categoria di beni della scuola, oppure dei beni che un altro ente le ha concesso. */
class Registro extends Model
{
    use Tracciabile;

    /** Art. 31, c. 1, D.I. 129/2018. */
    public const CATEGORIE = ['mobili' => 'Beni mobili', 'storici' => 'Beni di valore storico-artistico', 'libri' => 'Libri e materiale bibliografico', 'valori' => 'Valori mobiliari', 'veicoli' => 'Veicoli e natanti', 'immobili' => 'Beni immobili'];

    /** Dati in più che la categoria richiede: chiave => [etichetta, tipo, obbligatorio]. */
    public const DETTAGLI = [
        'mobili' => [], 'libri' => ['autore' => ['Autore', 'text', false], 'editore' => ['Editore e anno', 'text', false]],
        'storici' => ['autore' => ['Autore o epoca', 'text', false], 'perizia' => ['Perizia di stima', 'text', true]],
        'valori' => ['emittente' => ['Emittente', 'text', true], 'nominale' => ['Valore nominale (€)', 'number', true], 'borsa' => ['Prezzo di borsa del giorno precedente (€)', 'number', false], 'rendita' => ['Rendita', 'text', true], 'scadenza' => ['Scadenza', 'date', true]],
        'veicoli' => ['targa' => ['Targa', 'text', true], 'immatricolazione' => ['Anno di immatricolazione', 'number', false], 'cilindrata' => ['Cilindrata', 'text', false]],
        'immobili' => ['catasto' => ['Dati catastali', 'text', true], 'rendita' => ['Rendita annua (€)', 'number', false], 'diritti' => ['Diritti di altri', 'text', false], 'destinazione' => ['Destinazione d\'uso', 'text', true], 'utilizzo' => ['Utilizzo attuale', 'text', true]],
    ];

    /** Categorie i cui valori non si ammortizzano. */
    public const SENZA_AMMORTAMENTO = ['storici', 'valori', 'immobili'];

    protected $table = 'inventario_registri';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['aperto_il' => Giorno::class, 'chiuso_il' => Giorno::class, 'ultimo_numero' => 'integer'];
    }

    public function beni(): HasMany
    {
        return $this->hasMany(Bene::class);
    }

    public function variazioni(): HasMany
    {
        return $this->hasMany(Variazione::class);
    }

    public function precedente(): BelongsTo
    {
        return $this->belongsTo(self::class, 'precedente_id');
    }

    public function scopeAperti(Builder $q): void
    {
        $q->whereNull('chiuso_il');
    }

    public function getNomeAttribute(): string
    {
        return self::CATEGORIE[$this->categoria].($this->concedente ? " di {$this->concedente}" : '');
    }
}
