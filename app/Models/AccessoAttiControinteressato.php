<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Support\TerminiAccesso;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Chi potrebbe essere danneggiato dall'accesso: va avvisato e può opporsi entro dieci giorni. */
class AccessoAttiControinteressato extends Model
{
    protected $table = 'accessi_atti_controinteressati';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recapito' => 'encrypted', 'opposizione' => 'encrypted', 'avvisato_il' => Giorno::class, 'ricevuto_il' => Giorno::class, 'opposizione_il' => Giorno::class, 'esito_comunicato_il' => Giorno::class];
    }

    /** Ultimo giorno per opporsi: dieci giorni da quando ha ricevuto l'avviso. */
    public function getTermineAttribute(): ?Carbon
    {
        return $this->avvisato_il ? TerminiAccesso::dopo($this->ricevuto_il ?? $this->avvisato_il, 10) : null;
    }

    /** Si può ancora opporre: non si decide di dare i documenti. */
    public function inAttesa(?Carbon $giorno = null): bool
    {
        return ! $this->opposizione_il && (! $this->avvisato_il || $this->termine->gte($giorno ?? today()));
    }
}
