<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Services\Giua\Analisi as GiuaAnalisi;
use App\Services\Giua\Archivio as GiuaArchivio;
use App\Services\Giua\Copia as GiuaCopia;
use App\Services\Importazione\Copia;
use App\Services\Lamp\Analisi as LampAnalisi;
use App\Services\Lamp\Archivio as LampArchivio;
use App\Services\Lamp\Copia as LampCopia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trasferimento di un anno scolastico da un altro registro (il nome della classe e della tabella ricorda il primo).
 * I dati letti stanno in un archivio provvisorio, tolto alla fine.
 */
class ImportazioneLamp extends Model
{
    use Tracciabile;

    public const STATI = ['scelte' => 'Da controllare', 'copia' => 'Copia in corso', 'finita' => 'Finita'];

    /** Registri da cui si può importare: codice => [nome, archivio, analisi, copia]. */
    public const PROVENIENZE = [
        'lampschool' => ['LAMPSchool', LampArchivio::class, LampAnalisi::class, LampCopia::class],
        'giua' => ['giua@school', GiuaArchivio::class, GiuaAnalisi::class, GiuaCopia::class],
    ];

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

    public function nomeProvenienza(): string
    {
        return self::PROVENIENZE[$this->provenienza][0];
    }

    public function copiatore(): Copia
    {
        return app(self::PROVENIENZE[$this->provenienza][3]);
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
