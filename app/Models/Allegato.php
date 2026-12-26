<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Allegato extends Model
{
    protected $table = 'allegati';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cifrato' => 'boolean'];
    }

    public function allegabile(): MorphTo
    {
        return $this->morphTo();
    }
}
