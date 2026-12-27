<?php

namespace App\Models\Corsi;

use Illuminate\Database\Eloquent\Model;

/** Studente o gruppo a cui è riservato un elemento del corso. */
class Destinatario extends Model
{
    protected $table = 'corso_elemento_destinatari';

    protected $guarded = ['id'];

    public $timestamps = false;
}
