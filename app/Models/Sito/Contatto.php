<?php

namespace App\Models\Sito;

use App\Casts\Giorno;
use App\Enums\Ruolo;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Modulo di contatto del sito: nasce spento e i messaggi che raccoglie non passano dal protocollo. */
class Contatto extends Model
{
    use Tracciabile;

    public const ASPETTI = ['modulo' => 'Il modulo già aperto nella pagina', 'pulsante' => 'Un pulsante che porta al modulo'];

    public const TELEFONO = ['no' => 'Non chiederlo', 'facoltativo' => 'Facoltativo', 'obbligatorio' => 'Obbligatorio'];

    /** Chi può ricevere i messaggi: personale che apre queste pagine. */
    private const RUOLI = [Ruolo::Dirigente, Ruolo::Vicedirigente, Ruolo::Dsga, Ruolo::Segreteria, Ruolo::Docente];

    protected $table = 'sito_contatti';

    protected $guarded = ['id'];

    protected $attributes = ['attivo' => false, 'aspetto' => 'modulo', 'telefono' => 'facoltativo', 'conserva_mesi' => 12];

    protected function casts(): array
    {
        return ['attivo' => 'boolean', 'in_home' => 'boolean', 'nel_piede' => 'boolean', 'argomenti' => 'array', 'dal' => Giorno::class, 'al' => Giorno::class];
    }

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            $base = Str::limit(Str::slug($c->titolo) ?: 'contatto', 100, '');
            for ($n = 1, $c->slug = $base; self::where('slug', $c->slug)->exists(); $c->slug = $base.'-'.++$n);
        });
    }

    public function destinatari(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'sito_contatti_destinatari')->orderBy('cognome')->orderBy('nome');
    }

    public function pagine(): BelongsToMany
    {
        return $this->belongsToMany(Contenuto::class, 'sito_contatti_pagine');
    }

    public function messaggi(): HasMany
    {
        return $this->hasMany(MessaggioContatto::class);
    }

    public static function possibili(): Builder
    {
        return User::where('attivo', true)->whereIn('ruolo', self::RUOLI)->orderBy('cognome')->orderBy('nome');
    }

    /** Destinatari che lavorano ancora qui. */
    public function riceventi(): Collection
    {
        return $this->destinatari()->where('attivo', true)->whereIn('ruolo', self::RUOLI)->get();
    }

    /** Compare solo se è acceso, nel suo periodo e se qualcuno riceve i messaggi. */
    public function scopeVisibili(Builder $q): void
    {
        $oggi = today()->format('Y-m-d');
        $q->where('attivo', true)->where(fn ($w) => $w->whereNull('dal')->orWhere('dal', '<=', $oggi))->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi))
            ->whereHas('destinatari', fn ($d) => $d->where('attivo', true)->whereIn('ruolo', self::RUOLI))->orderBy('titolo');
    }

    /** I messaggi li legge chi li riceve, oltre al dirigente: curare il sito non basta. */
    public static function letti(User $u): Builder
    {
        return self::when(! $u->dirigente(), fn ($q) => $q->whereHas('destinatari', fn ($d) => $d->whereKey($u->id)));
    }

    public static function riceve(User $u): bool
    {
        return modulo('sito') && $u->personale() && self::letti($u)->exists();
    }

    public function indirizzo(): string
    {
        return route('sito.contatto', $this->slug);
    }
}
