<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrutinioPresenza extends Model
{
    protected $table = 'scrutinio_presenze';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['presente' => 'boolean'];
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function sostitutoDa(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'sostituito_da_id');
    }
}
