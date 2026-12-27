<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Esame di Stato superato, del primo o del secondo ciclo. */
class EsameStato extends Model
{
    use Tracciabile;

    /** Ordine di scuola => [voto minimo, voto massimo]. */
    public const VOTI = ['primo_grado' => [6, 10], 'secondo_grado' => [60, 100]];

    protected $table = 'esami_stato';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['voto' => 'integer', 'lode' => 'boolean', 'data' => Giorno::class];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    /** Dal 2025/2026 l'esame del secondo ciclo si chiama esame di maturità. */
    public function getNomeAttribute(): string
    {
        return match (true) {
            $this->ordine === 'primo_grado' => 'l\'esame di Stato conclusivo del primo ciclo di istruzione',
            (int) $this->anno_scolastico >= 2025 => 'l\'esame di maturità, conclusivo del secondo ciclo di istruzione',
            default => 'l\'esame di Stato conclusivo del secondo ciclo di istruzione',
        };
    }

    public function getPunteggioAttribute(): string
    {
        return $this->voto.'/'.self::VOTI[$this->ordine][1].($this->lode ? ' e lode' : '');
    }
}
