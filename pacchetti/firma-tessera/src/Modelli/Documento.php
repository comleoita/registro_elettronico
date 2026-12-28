<?php

namespace FirmaTessera\Modelli;

use FirmaTessera\Contratti\Archivio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Un file da firmare, collegato se serve a un modello dell'applicazione. */
class Documento extends Model
{
    protected $guarded = ['id'];

    public function getTable(): string
    {
        return config('firma-tessera.tabelle.documenti');
    }

    public function modello(): MorphTo
    {
        return $this->morphTo();
    }

    public function firme(): HasMany
    {
        return $this->hasMany(Firma::class);
    }

    public function ultimaFirma(): ?Firma
    {
        return $this->firme()->where('stato', 'firmata')->orderByDesc('ordine')->first();
    }

    /** Il file senza firme. */
    public function originale(): string
    {
        return app(Archivio::class)->leggi($this->percorso, $this->sha256);
    }

    /** Il file con tutte le firme fatte finora. */
    public function contenuto(): string
    {
        return $this->ultimaFirma()?->contenuto() ?? $this->originale();
    }

    public function nomeAttuale(): string
    {
        return $this->ultimaFirma()?->nome ?? $this->nome;
    }

    /** Vero quando c'è almeno una firma e nessuno deve ancora firmare o ha rifiutato. */
    public function completo(): bool
    {
        $stati = $this->firme()->pluck('stato')->countBy();

        return $stati->has('firmata') && ! $stati->has('da_firmare') && ! $stati->has('rifiutata');
    }
}
