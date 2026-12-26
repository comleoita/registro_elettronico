<?php

namespace App\Models;

use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CertificazioneCompetenze extends Model
{
    use Protocollabile, Tracciabile;

    protected $table = 'certificazioni_competenze';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['livelli' => 'array', 'lingue' => 'array', 'nota' => 'encrypted', 'da_rilasciare' => 'boolean'];
    }

    public function scrutinio(): BelongsTo
    {
        return $this->belongsTo(Scrutinio::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['nota', 'created_at', 'updated_at'])) + (array_key_exists('nota', $dati) ? ['nota' => 'aggiornata'] : []);
    }
}
