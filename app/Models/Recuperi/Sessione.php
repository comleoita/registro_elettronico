<?php

namespace App\Models\Recuperi;

use App\Casts\Giorno;
use App\Models\AnnoScolastico;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Prove di fine estate per chi ha avuto il giudizio sospeso: una sola sessione per anno scolastico. */
class Sessione extends Model
{
    use Tracciabile;

    protected $table = 'recuperi_sessioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'problemi' => 'array', 'calcolata_il' => 'datetime', 'pubblicata_il' => 'datetime'];
    }

    /** Date proposte: l'ultima settimana utile di agosto (O.M. 92/2007, art. 8). */
    public static function perAnno(AnnoScolastico $a): self
    {
        $fine = Carbon::create($a->inizio->year + 1, 8, 31);

        return self::firstWhere('anno_scolastico_id', $a->id) ?? new self(['anno_scolastico_id' => $a->id, 'dal' => $fine->copy()->subDays(7), 'al' => $fine, 'ora_inizio' => '08:30', 'ora_fine' => '13:30', 'minuti_scritta' => 120, 'minuti_pratica' => 120, 'minuti_orale' => 20, 'docenti_minimi' => 2, 'riempimento' => 100]);
    }

    /** Oltre il 31 agosto servono esigenze organizzative documentate. */
    public function oltreAgosto(): bool
    {
        return $this->al->gt(Carbon::create($this->dal->year, 8, 31));
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function prove(): HasMany
    {
        return $this->hasMany(Prova::class, 'sessione_id')->orderBy('data')->orderBy('inizio')->orderBy('id');
    }

    public function conEsiti(): bool
    {
        return Studente::whereIn('prova_id', $this->prove()->reorder()->select('id'))->where(fn ($q) => $q->whereNotNull('presente')->orWhereNotNull('voto'))->exists();
    }

    public function daConfermare(): int
    {
        return Incaricato::whereIn('prova_id', $this->prove()->reorder()->select('id'))->where('confermato', false)->count();
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['problemi', 'created_at', 'updated_at']));
    }
}
