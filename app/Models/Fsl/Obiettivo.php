<?php

namespace App\Models\Fsl;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Monte ore deciso per un solo studente, per esempio dopo un trasferimento o un esame di idoneità. */
class Obiettivo extends Model
{
    use Tracciabile;

    protected $table = 'fsl_obiettivi';

    protected $guarded = ['id'];

    protected $casts = ['ore' => 'integer'];
}
