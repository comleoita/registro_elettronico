<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Circolare extends Model
{
    use Protocollabile, SoftDeletes, Tracciabile;

    protected $table = 'circolari';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'pubblicata_il' => 'datetime', 'firma_richiesta_il' => 'datetime', 'visibile_fino' => Giorno::class, 'richiede_conferma' => 'boolean', 'richiede_adesione' => 'boolean'];
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function regole(): HasMany
    {
        return $this->hasMany(RegolaDestinatari::class);
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    public function destinatari(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'circolare_utente')->withPivot('letta_il', 'confermata_il', 'adesione');
    }

    /** Ha già numero e protocollo, ma si pubblica solo dopo la firma digitale del dirigente. */
    public function inFirma(): bool
    {
        return $this->firma_richiesta_il !== null && $this->pubblicata_il === null;
    }

    /** Pubblicate anche sul sito: solo quelle che hanno "Al sito web" tra i destinatari. */
    public function scopeSulSito(Builder $q): void
    {
        $q->whereNotNull('pubblicata_il')->where(fn ($w) => $w->whereNull('visibile_fino')->orWhere('visibile_fino', '>=', today()->format('Y-m-d')))->whereHas('regole', fn ($r) => $r->where('gruppo', 'sito_web'));
    }

    public function alSito(): bool
    {
        return $this->regole->contains('gruppo', 'sito_web');
    }

    /** A chi si rivolge, in generale: sul sito non compaiono mai nomi di persone o classi. */
    public function getPubblicoAttribute(): string
    {
        $g = $this->regole->pluck('gruppo');
        $personale = $g->contains(fn ($x) => $x === 'tutti' || str_contains($x, 'docent') || in_array($x, ['ata', 'segreteria', 'collaboratori', 'dirigenza', 'coordinatori', 'rsu'], true));
        $famiglie = $g->contains(fn ($x) => $x === 'tutti' || str_contains($x, 'student') || str_contains($x, 'genitor') || str_contains($x, 'rappresentanti'));

        return $personale && ! $famiglie ? 'Personale scolastico' : ($famiglie && ! $personale ? 'Famiglie e studenti' : 'Tutti');
    }

    /** Numero per la prossima: prima quelli liberati da una circolare eliminata, poi il successivo. */
    public static function prossimoNumero(int $anno, string $tipo): int
    {
        $usati = self::where(['anno_scolastico_id' => $anno, 'tipo' => $tipo])->whereNotNull('numero')->pluck('numero');
        $liberi = self::onlyTrashed()->where(['anno_scolastico_id' => $anno, 'tipo' => $tipo])->whereNotNull('numero_eliminato')->pluck('numero_eliminato')->diff($usati);

        return $liberi->isNotEmpty() ? (int) $liberi->min() : 1 + (int) $usati->max();
    }

    public function getProtocolloAttribute(): string
    {
        $tipo = $this->tipo === 'circolare' ? 'Circolare' : 'Comunicazione';

        return $this->numero ? "$tipo n. {$this->numero}" : "$tipo (bozza)";
    }
}
