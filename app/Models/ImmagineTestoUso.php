<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Documento e campo in cui compare un'immagine. */
class ImmagineTestoUso extends Model
{
    protected $table = 'immagini_testi_usi';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['attuale' => 'boolean'];
    }

    public function documento(): MorphTo
    {
        return $this->morphTo();
    }
}
