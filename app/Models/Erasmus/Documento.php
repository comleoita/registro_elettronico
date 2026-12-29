<?php

namespace App\Models\Erasmus;

use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** File cifrato di un progetto, di una mobilità, di un partecipante o di una candidatura. */
class Documento extends Model
{
    use Protocollabile, Tracciabile;

    /** Che cosa si può caricare, secondo a chi appartiene il file. */
    public const TIPI = [
        'progetto' => ['convenzione' => 'Convenzione di sovvenzione firmata', 'delibera' => 'Delibera degli organi collegiali', 'mandato' => 'Mandato o accordo con i partner', 'rapporto' => 'Rapporto all\'Agenzia nazionale', 'risultato' => 'Prodotto o risultato del progetto', 'altro' => 'Altro documento'],
        'mobilita' => ['programma' => 'Programma firmato', 'presenze' => 'Presenze o elenco firmato', 'polizza' => 'Polizza assicurativa', 'altro' => 'Altro documento'],
        'partecipante' => ['accordo' => 'Accordo di apprendimento firmato', 'contratto' => 'Contratto formativo firmato', 'finanziario' => 'Accordo finanziario con il partecipante', 'europass' => 'Europass Mobilità', 'presenza' => 'Attestato di presenza dell\'ente ospitante', 'viaggio' => 'Biglietti e carte d\'imbarco', 'spesa' => 'Fatture e ricevute', 'altro' => 'Altro documento'],
        'candidatura' => ['titolo' => 'Certificato o titolo', 'altro' => 'Altro documento'],
    ];

    /** Documenti con un valore amministrativo, che passano dal protocollo. */
    public const DA_PROTOCOLLARE = ['convenzione', 'mandato', 'rapporto', 'accordo', 'contratto', 'finanziario', 'programma'];

    protected $table = 'erasmus_documenti';

    protected $guarded = ['id'];

    public static function di(Model $m): string
    {
        return match ($m::class) {
            Progetto::class => 'progetto', Mobilita::class => 'mobilita', Partecipante::class => 'partecipante', Candidatura::class => 'candidatura',
        };
    }

    public function soggetto(): MorphTo
    {
        return $this->morphTo();
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getDescrizioneAttribute(): string
    {
        return self::TIPI[self::di($this->soggetto)][$this->tipo] ?? 'Documento';
    }

    public function progettoDi(): Progetto
    {
        $s = $this->soggetto;

        return match (true) {
            $s instanceof Progetto => $s, $s instanceof Mobilita => $s->progetto, $s instanceof Partecipante => $s->mobilita->progetto, default => $s->avviso->progetto,
        };
    }

    public function vede(User $u): bool
    {
        // Nel progetto ci sono contratti e rapporti: il gruppo di lavoro li legge, chi parte vede solo i propri file.
        return $this->soggetto->vede($u) && ! ($this->soggetto instanceof Mobilita && $u->famiglia());
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['percorso', 'created_at', 'updated_at']));
    }
}
