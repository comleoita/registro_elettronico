<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrutinioEsito extends Model
{
    use Tracciabile;

    protected $table = 'scrutinio_esiti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['comportamento' => 'integer', 'credito' => 'integer', 'criteri_credito' => 'array', 'deroga_frequenza' => 'boolean', 'elaborato_superato' => 'boolean'];
    }

    public function scrutinio(): BelongsTo
    {
        return $this->belongsTo(Scrutinio::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }
}
