<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Trasferimento di un anno scolastico da LAMPSchool. I dati letti stanno in un archivio provvisorio, tolto alla fine. */
class ImportazioneLamp extends Model
{
    use Tracciabile;

    public const STATI = ['scelte' => 'Da controllare', 'copia' => 'Copia in corso', 'finita' => 'Finita'];

    protected $table = 'lampschool_importazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fino' => Giorno::class, 'analisi' => 'array', 'scelte' => 'array', 'risultato' => 'array'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $i) => $i->pulisci());
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function percorso(): string
    {
        return storage_path("app/private/lampschool/{$this->id}.sqlite");
    }

    public function pulisci(): void
    {
        if (is_file($this->percorso())) {
            @unlink($this->percorso());
        }
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['analisi', 'scelte', 'risultato', 'messaggio', 'created_at', 'updated_at']));
    }
}
