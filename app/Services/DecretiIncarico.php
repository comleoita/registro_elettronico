<?php

namespace App\Services;

use App\Models\Incarico;
use App\Models\Modello;
use App\Models\User;
use App\Support\Segnaposto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Decreti di nomina per gli incarichi: si preparano sempre, si inviano e si protocollano se lo sceglie chi nomina. */
class DecretiIncarico
{
    public function __construct(private Protocollo $protocollo, private Notifiche $notifiche, private CopieProtocollate $copie) {}

    public function testo(Incarico $i): string
    {
        $i->loadMissing(['user', 'classe', 'annoScolastico']);
        $durata = match (true) {
            $i->al !== null => 'Termina il '.$i->al->format('d/m/Y').'.',
            in_array($i->tipo, Incarico::pluriennali(), true) => 'Resta valido fino a nuova disposizione o alla scadenza dell\'organo.',
            default => "Vale per l'anno scolastico {$i->annoScolastico->nome}.",
        };

        return Segnaposto::applica(Modello::scelto('decreto_incarico', $i->modello_id)->testo, [
            'nominativo' => $i->user->nominativo, 'incarico' => $i->nome.($i->classe ? " {$i->classe->nome}" : ''), 'classe' => $i->classe?->nome,
            'decorrenza' => $i->dal->format('d/m/Y'), 'durata' => $durata, 'note' => $i->note, 'anno_scolastico' => $i->annoScolastico->nome, 'oggi' => ($i->decreto_il ?? now())->format('d/m/Y'),
        ]);
    }

    /** Prima il numero, poi l'invio: chi lo apre trova già la copia con il timbro. @return string che cosa è successo, per il messaggio */
    public function emetti(Collection $incarichi, bool $invia, bool $protocolla): string
    {
        $protocolla = $protocolla && modulo('protocollo');
        $senza = 0;
        foreach ($incarichi as $i) {
            // Un decreto protocollato o già consegnato non si riscrive, a meno che i dati siano cambiati.
            $testo = $this->testo($i);
            if ($i->decreto !== $testo) {
                $i->update(['decreto' => $testo, 'decreto_il' => now(), 'inviato_il' => null]);
            }
            if ($protocolla && ! $this->protocollo->trova('nomina_incarico', $i) && ! $this->protocollo->tenta($this->protocollo->proponi('nomina_incarico', $i))) {
                $senza++;
            }
            $i->unsetRelation('protocolli');
            if ($invia) {
                $i->update(['inviato_il' => now()]);
                $this->notifiche->invia([$i->user_id], 'incarico', 'La tua nomina', $i->nome.($i->classe ? ", classe {$i->classe->nome}" : '').'. Apri per scaricare il decreto.', route('incarichi.decreto', $i));
            }
        }

        return ($invia ? ' Decreto inviato.' : '').($protocolla ? ($senza ? ' Il protocollo non è riuscito: lo trovi tra i documenti da protocollare.' : ' Decreto protocollato.') : '');
    }

    public function scarica(Incarico $i): Response
    {
        $nome = Str::slug('nomina '.$i->user->nominativo).'.pdf';

        // Con il timbro solo se questo testo è protocollato; scaricarlo non lo protocolla.
        $file = $this->copie->file($this->protocollo->trova('nomina_incarico', $i));

        return $file !== null ? CopieProtocollate::risposta($file, $nome) : Pdf::loadView('pdf.incarico', ['i' => $i])->setPaper('a4')->download($nome);
    }

    public function elimina(Incarico $i, User $u): int
    {
        return DB::transaction(function () use ($i, $u) {
            $registrazioni = $i->protocolli()->get();
            foreach ($registrazioni as $r) {
                $this->protocollo->annulla($r, 'Incarico inserito per errore ed eliminato.', "Eliminazione disposta da {$u->nominativo} il ".now()->format('d/m/Y').'.', $u);
            }
            $i->delete();

            return $registrazioni->count();
        });
    }
}
