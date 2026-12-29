<?php

namespace App\Models\Erasmus;

use App\Casts\Formattato;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Testo preparato da un modello: si modifica finché non viene emesso. Le firme si raccolgono fuori dal registro. */
class Atto extends Model
{
    use Protocollabile, Tracciabile;

    /** tipo => nome, modello, chi firma, solo per */
    public const TIPI = [
        'accordo' => ['Accordo di apprendimento', 'accordo_erasmus', ['partecipante', 'famiglia', 'scuola', 'ospitante']],
        'contratto' => ['Contratto formativo', 'contratto_erasmus', ['partecipante', 'famiglia', 'scuola']],
        'risultati' => ['Certificato dei risultati di apprendimento', 'risultati_erasmus', ['scuola', 'ospitante']],
        'attestato' => ['Attestato di partecipazione', 'attestato_erasmus', ['scuola']],
        'incarico' => ['Lettera di incarico', 'incarico_erasmus', ['scuola']],
        'programma' => ['Programma di apprendimento del gruppo', 'programma_erasmus', ['scuola', 'ospitante']],
    ];

    protected $table = 'erasmus_atti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'emesso_il' => 'datetime'];
    }

    public function soggetto(): MorphTo
    {
        return $this->morphTo();
    }

    public function getNomeAttribute(): string
    {
        return self::TIPI[$this->tipo][0];
    }

    public function mobilitaDi(): Mobilita
    {
        return $this->soggetto instanceof Mobilita ? $this->soggetto : $this->soggetto->mobilita;
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at'])) + (isset($dati['testo']) ? ['testo' => 'aggiornato'] : []);
    }
}
