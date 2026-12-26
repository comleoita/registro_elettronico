<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpzioneVoto extends Model
{
    protected $table = 'votazione_opzioni';

    protected $guarded = ['id'];

    public $timestamps = false;
}
