<?php

namespace App\Http\Api\Risorse;

use App\Models\Partecipante;
use App\Models\Riunione;
use App\Models\User;
use App\Models\Votazione;

/** Riunioni viste da chi vi partecipa. */
class Seduta extends Risorsa
{
    public static function riga(Riunione $r): array
    {
        return ['id' => $r->id, 'titolo' => $r->titolo, 'tipo' => $r->tipo?->nome, 'classe' => $r->classe?->nome, 'data' => self::giorno($r->data), 'inizio' => self::ora($r->inizio), 'fine' => self::ora($r->fine), 'sede' => $r->sede_riunione, 'stato' => $r->stato, 'stato_testo' => Riunione::STATI[$r->stato]];
    }

    public static function riunione(Riunione $r, ?Partecipante $io, User $u): array
    {
        $chiusa = in_array($r->stato, ['in_firma', 'terminata'], true);
        $conduce = $r->conduce($u);

        return self::riga($r) + [
            'in_diretta' => $r->live(), 'collegamento' => $r->collegamento && ! $r->live() && ! $chiusa && $r->stato !== 'annullata' ? $r->collegamento : null,
            'ordine_del_giorno' => $r->punti->pluck('titolo')->values()->all(), 'convocazione' => $r->convocazione && $r->stato !== 'terminata' ? (string) $r->convocazione : null, 'convocazione_pdf' => $r->convocazione ? self::url('file.riunione', [$r, 'convocazione']) : null, 'verbale_pdf' => $r->vedeVerbale($u) ? self::url('file.riunione', [$r, 'verbale']) : null,
            'partecipanti' => self::tutte($r->partecipanti, fn ($p) => ['nome' => $p->nome, 'ruolo' => Riunione::RUOLI[$p->ruolo], 'presenza' => $chiusa ? Riunione::PRESENZE[$p->presenza] ?? null : null]),
            'votazioni' => self::tutte($r->votazioni, fn ($v) => self::votazione($v, $r, $io, $conduce)),
            'delibere' => self::tutte($r->delibere, fn ($d) => ['id' => $d->id, 'numero' => (int) $d->numero, 'oggetto' => $d->oggetto, 'testo' => $d->testo === null ? null : (string) $d->testo, 'approvata' => (bool) $d->approvata, 'favorevoli' => (int) $d->favorevoli, 'contrari' => (int) $d->contrari, 'astenuti' => (int) $d->astenuti,
                'pdf' => $conduce || $r->stato === 'terminata' ? self::url('file.delibera', $d) : null]),
            'allegati' => self::allegati($r->allegati), 'da_firmare' => $r->stato === 'in_firma' && $io?->deve_firmare && ! $io->firmata_il,
        ];
    }

    private static function votazione(Votazione $v, Riunione $r, ?Partecipante $io, bool $conduce): array
    {
        $votato = (bool) $v->haVotato($io);
        // Nel voto segreto i parziali non si mostrano mai: osservandoli si potrebbe capire chi ha votato che cosa.
        $esito = $v->aperta_il && ($v->conclusa() || ($conduce && ! $v->segreta));
        $nomi = $esito ? $v->nominativi() : [];

        return ['id' => $v->id, 'domanda' => $v->domanda, 'segreta' => (bool) $v->segreta, 'stato' => $v->conclusa() ? 'conclusa' : ($v->aperta_il ? 'in_corso' : 'da_avviare'), 'scade_il' => self::momento($v->scade_il), 'votanti' => $v->aperta_il ? $v->votanti() : 0, 'aventi_diritto' => $v->aventi_diritto, 'hai_votato' => $votato,
            'puoi_votare' => $r->stato === 'in_corso' && $v->inCorso() && ! $v->segreta && $io?->vota && $io->presente() && ! $votato,
            'opzioni' => self::tutte($v->opzioni, fn ($o) => ['id' => $o->id, 'nome' => $o->nome, 'voti' => $esito ? (int) $o->voti : null, 'nomi' => collect($nomi[$o->id] ?? [])->values()->all()])];
    }

    public static function daFirmare(Riunione $r, User $u): array
    {
        $io = $r->partecipazione($u);
        $firmati = $io->firme->pluck('documento')->all();
        $documenti = $r->documentiDaFirmare();

        return ['riunione_id' => $r->id, 'titolo' => $r->titolo, 'data' => self::giorno($r->data), 'firma' => $io->tipoFirma($r), 'documenti' => self::tutte(array_keys($documenti), function ($k) use ($r, $documenti, $firmati) {
            [$tipo, $id] = explode('-', $k) + [1 => null];
            $url = match ($tipo) {
                'delibera' => self::url('file.delibera', $id),
                'allegato' => self::url('file.allegato', $id),
                default => self::url('file.riunione', [$r, $tipo]),
            };

            return ['codice' => $k, 'nome' => $documenti[$k][0], 'url' => $url, 'firmato' => in_array($k, $firmati, true)];
        })];
    }
}
