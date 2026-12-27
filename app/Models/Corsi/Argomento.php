<?php

namespace App\Models\Corsi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Argomento che raccoglie materiali, compiti e quiz. */
class Argomento extends Model
{
    protected $table = 'corso_argomenti';

    protected $guarded = ['id'];

    public function corso(): BelongsTo
    {
        return $this->belongsTo(Corso::class);
    }

    public function elementi(): HasMany
    {
        return $this->hasMany(Elemento::class);
    }
}
