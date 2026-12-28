<?php

namespace FirmaTessera\Tests;

use FirmaTessera\Tratti\SiFirma;
use Illuminate\Database\Eloquent\Model;

class Pratica extends Model
{
    use SiFirma;

    protected $table = 'pratiche';

    public $timestamps = false;
}
