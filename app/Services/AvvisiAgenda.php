<?php

namespace App\Services;

use App\Models\AvvisoAgenda;
use App\Models\EventoAgenda;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Compiti, verifiche e comunicazioni in agenda: l'avviso parte dopo il ritardo scelto dalla scuola.
 * Una modifica fa ripartire l'attesa e si invia il testo aggiornato; una cancellazione annulla l'invio
 * oppure, se l'avviso era già partito, avvisa che l'evento è annullato.
 */
class AvvisiAgenda
{
    public const RITARDO = 30;

    public function __construct(private Notifiche $notifiche, private DestinatariCircolare $destinatari) {}

    private function quando(string $tipo)
    {
        return now()->addMinutes($tipo === 'comunicazione' ? 0 : (int) impostazione('notifiche_ritardo_agenda', (string) self::RITARDO));
    }

    private function descrivi(EventoAgenda $e): string
    {
        return Str::limit(implode(' - ', array_filter([$e->materia?->nome, $e->titolo])), 245);
    }

    public function salvato(EventoAgenda $e): void
    {
        $avviso = AvvisoAgenda::firstWhere('evento_id', $e->id);
        if (! $avviso && $e->data->isBefore(today())) {
            return;
        }
        AvvisoAgenda::updateOrCreate(['evento_id' => $e->id], ['classe_id' => $e->classe_id, 'gruppo_id' => $e->gruppo_id, 'materia_id' => $e->materia_id, 'tipo' => $e->tipo, 'azione' => $avviso?->inviato ? 'modificato' : 'nuovo', 'descrizione' => $this->descrivi($e), 'data' => $e->data, 'invia_dal' => $this->quando($e->tipo)]);
    }

    public function eliminato(EventoAgenda $e): void
    {
        AvvisoAgenda::where('evento_id', $e->id)->where('inviato', false)->delete();
        AvvisoAgenda::where('evento_id', $e->id)->update(['azione' => 'annullato', 'invia_dal' => $this->quando($e->tipo)]);
    }

    /** Famiglie della classe, oppure solo quelle del gruppo o di chi ha fatto quella scelta sull'ora di religione. */
    private function interessati(AvvisoAgenda $a): Collection
    {
        $evento = new EventoAgenda(['classe_id' => $a->classe_id, 'gruppo_id' => $a->gruppo_id, 'materia_id' => $a->materia_id]);
        if ($evento->interaClasse()) {
            return $this->destinatari->utenti([(object) ['gruppo' => 'classe_studenti', 'riferimento_id' => $a->classe_id], (object) ['gruppo' => 'classe_genitori', 'riferimento_id' => $a->classe_id]]);
        }

        return $this->destinatari->utenti($evento->classe->alunniIl()->filter(fn ($x) => $evento->riguarda($x))
            ->flatMap(fn ($x) => [(object) ['gruppo' => 'alunno', 'riferimento_id' => $x->id], (object) ['gruppo' => 'alunno_genitori', 'riferimento_id' => $x->id]]));
    }

    public function invia(): int
    {
        $n = 0;
        foreach (AvvisoAgenda::where('invia_dal', '<=', now())->orderBy('id')->limit(200)->get() as $a) {
            // Prenota l'avviso: se intanto è cambiato, o lo sta inviando un altro processo, si salta.
            if (! AvvisoAgenda::whereKey($a->id)->where('invia_dal', $a->getRawOriginal('invia_dal'))->update(['invia_dal' => null, 'inviato' => true])) {
                continue;
            }
            if ($a->data->gte(today())) {
                $nome = etichetta('tipi_evento', $a->tipo);
                $quando = ' per il '.$a->data->format('d/m/Y');
                $utenti = $this->interessati($a);
                $this->notifiche->invia($utenti, $a->tipo, match ($a->azione) {
                    'modificato' => "$nome: cambiamento$quando", 'annullato' => "$nome: annullamento$quando", default => "$nome$quando",
                }, $a->descrizione, route('avvisi.agenda', $a->classe_id));
                $n++;
            }
            if ($a->azione === 'annullato') {
                $a->delete();
            }
        }

        return $n;
    }
}
