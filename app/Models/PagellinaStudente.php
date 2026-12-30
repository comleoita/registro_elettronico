<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nota del Consiglio e voti di uno studente, fermati alla pubblicazione. */
class PagellinaStudente extends Model
{
    public $timestamps = false;

    protected $table = 'pagelline_studenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dati' => 'array'];
    }

    public function pagellina(): BelongsTo
    {
        return $this->belongsTo(Pagellina::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }
}
