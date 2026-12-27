<?php

namespace App\Http\Api\Risorse;

use App\Models\Alunno;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Corso;
use App\Models\Corsi\Elemento;
use App\Models\User;
use Illuminate\Support\Collection;

class ClasseVirtuale extends Risorsa
{
    public static function riga(Corso $c): array
    {
        return ['id' => $c->id, 'nome' => $c->nome, 'sottotitolo' => $c->sottotitolo, 'archiviato' => $c->archiviato_il !== null];
    }

    private static function stato(string $s): array
    {
        return ['stato' => $s, 'stato_testo' => Consegna::STATI[$s]];
    }

    /** $famiglia: lo stato della consegna, altrimenti quanti lavori ci sono. */
    public static function elemento(Elemento $e, bool $famiglia): array
    {
        $stato = $famiglia && $e->valutabile() ? Consegna::situazione($e, $e->consegne->first()) : null;

        return ['id' => $e->id, 'tipo' => $e->tipo, 'titolo' => $e->titolo, 'corso' => $e->corso->nome, 'corso_id' => $e->corso_id, 'scadenza' => self::momento($e->scadenza), 'pubblicato' => $e->pubblicato(), 'stato' => $stato, 'stato_testo' => $stato ? Consegna::STATI[$stato] : null,
            'consegnati' => $famiglia || ! isset($e->consegnati) ? null : (int) $e->consegnati, 'da_correggere' => $famiglia || ! isset($e->attesa) ? null : (int) $e->attesa];
    }

    public static function annuncio(Annuncio $a, User $u, bool $gestisce, bool $commenta): array
    {
        // I genitori non vedono i commenti dei ragazzi.
        $commenti = $a->commentiPer($u, $gestisce);

        return ['id' => $a->id, 'autore' => $a->autore?->nominativo ?? 'Docente', 'data' => self::momento($a->created_at), 'testo' => $a->testo === null ? null : (string) $a->testo, 'in_alto' => (bool) $a->in_alto, 'allegati' => self::allegati($a->allegati), 'commentabile' => $a->commenti && $commenta,
            'commenti' => self::tutte($commenti, fn ($m) => ['id' => $m->id, 'autore' => $m->autore?->nominativo ?? 'Utente', 'data' => self::momento($m->created_at), 'testo' => $m->testo, 'nascosto' => $m->nascosto_il !== null, 'eliminato' => $m->eliminato_il !== null, 'risposta_a' => $m->risposta_a, 'livello' => $m->livello, 'menzioni' => $m->menzioni ?? []])];
    }

    /** @param Collection<int, Elemento> $elementi */
    public static function valutazioni(Alunno $a, Collection $elementi): array
    {
        return ['studente' => self::alunno($a), 'elementi' => self::tutte($elementi->filter(fn ($e) => $e->destinatoA($a)), function ($e) use ($a) {
            $c = $e->consegne->firstWhere('alunno_id', $a->id);
            $restituita = $c?->stato === 'restituita';

            return ['elemento_id' => $e->id, 'titolo' => $e->titolo] + self::stato(Consegna::situazione($e, $c)) + ['voto' => $restituita && $c->voto !== null ? $c->voto_testo : null, 'giudizio' => $restituita ? $c->giudizio : null];
        })];
    }

    public static function completo(array $d, User $u): array
    {
        $e = $d['elemento'];
        $m = $e->materiale;

        return [
            'id' => $e->id, 'tipo' => $e->tipo, 'titolo' => $e->titolo, 'corso' => $d['corso']->nome, 'corso_id' => $e->corso_id, 'argomento' => $e->argomento?->titolo, 'autore' => $e->autore?->nominativo, 'scadenza' => self::momento($e->scadenza), 'pubblicato' => $e->pubblicato(), 'testo' => $e->testo === null ? null : (string) $e->testo, 'link' => $e->link, 'allegati' => self::allegati($e->allegati),
            'materiale' => $m ? ['titolo' => $m->titolo, 'descrizione' => $m->descrizione, 'link' => $m->link, 'allegati' => self::tutte($m->allegati, fn ($f) => ['url' => self::url('file.materiale', [$e, $f])] + self::allegati([$f])[0])] : null,
            'criteri' => self::tutte($e->griglia['criteri'] ?? [], fn ($c) => ['nome' => $c['nome'], 'descrizione' => $c['descrizione'] ?? null]), 'pagina' => route('corsi.elementi.show', $e),
            'lavoro' => $u->famiglia() && $e->tipo !== 'materiale' ? self::lavoro($d, $u) : null, 'lavori' => $u->famiglia() ? null : self::lavori($d),
        ];
    }

    private static function lavoro(array $d, User $u): array
    {
        $e = $d['elemento'];
        $c = $d['consegna'];
        $studente = $d['studente'];
        $compito = $e->tipo === 'compito' && $e->da_consegnare;
        // Il genitore vede il lavoro solo quando è stato consegnato.
        $leggibile = $c && ($studente || $c->leggibile());
        $restituita = $c?->stato === 'restituita';
        $chiusi = $d['tentativi']->reject->aperto();
        $migliore = $e->tipo === 'quiz' && $chiusi->isNotEmpty() && $d['quiz']->risultatiVisibili($e, $c) ? $d['quiz']->migliore($d['tentativi']) : null;

        return ['studente' => self::alunno($d['alunno'])] + self::stato(Consegna::situazione($e, $c)) + [
            'consegnato_il' => self::momento($c?->consegnata_il), 'testo' => $leggibile && $c->testo !== null ? (string) $c->testo : null, 'allegati' => $leggibile ? self::allegati($c->allegati) : [],
            'puo_consegnare' => $studente && $compito && ($c ? $c->modificabile() : $e->aperto()), 'puo_ritirare' => $studente && $compito && $c?->stato === 'consegnata' && $e->aperto() && ! $c->valutata(), 'puo_scrivere' => $studente && $e->valutabile() && $d['corso']->scrivibile(),
            'valutazione' => $restituita ? ['voto' => $c->voto === null ? null : $c->voto_testo, 'giudizio' => $c->giudizio, 'nel_registro' => $c->voto_id !== null, 'da_rifare' => (bool) $c->rifare] : null,
            'quiz' => $e->tipo === 'quiz' ? ['tentativi' => $chiusi->count(), 'punti' => $migliore ? (float) $migliore->punti : null, 'massimo' => $migliore ? (float) $d['quiz']->massimo($e) : null, 'completo' => $migliore ? (bool) $migliore->corretto() : false] : null,
            'messaggi' => self::tutte($d['messaggi'], fn ($m) => ['id' => $m->id, 'autore' => $m->autore?->nominativo, 'mio' => $m->autore_id === $u->id, 'data' => self::momento($m->created_at), 'testo' => $m->testo]),
        ];
    }

    private static function lavori(array $d): array
    {
        $e = $d['elemento'];
        if (! $e->valutabile() || ! $e->pubblicato()) {
            return [];
        }

        return self::tutte($d['alunni'], function ($a) use ($d, $e) {
            $c = $d['consegne'][$a->id] ?? null;
            $s = Consegna::situazione($e, $c);

            // La bozza di uno studente non si annuncia al docente.
            return ['studente' => self::alunno($a)] + self::stato($s === 'bozza' ? 'da_fare' : $s) + ['consegnato_il' => self::momento($c?->consegnata_il), 'voto' => $c?->voto === null ? null : $c->voto_testo];
        });
    }
}
