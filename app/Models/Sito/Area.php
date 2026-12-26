<?php

namespace App\Models\Sito;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Riquadro della home o di una pagina. */
class Area extends Model
{
    protected $table = 'sito_aree';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['opzioni' => 'array', 'visibile' => 'boolean'];
    }

    public function pagina(): BelongsTo
    {
        return $this->belongsTo(Contenuto::class, 'contenuto_id');
    }

    public function elementi(): HasMany
    {
        return $this->hasMany(Elemento::class)->orderBy('ordine')->orderBy('id');
    }

    public function opzione(string $nome, mixed $altrimenti = null): mixed
    {
        return $this->opzioni[$nome] ?? $altrimenti;
    }

    public function nome(): string
    {
        return config('sito.aree')[$this->tipo][0];
    }

    public function conElementi(): bool
    {
        return config('sito.aree')[$this->tipo][2];
    }
}
