<?php

namespace App\Http\Api\Risorse;

use App\Models\Avviso;
use App\Models\Circolare;
use App\Models\User;

class Comunicazione extends Risorsa
{
    public static function avviso(Avviso $a): array
    {
        return ['id' => $a->id, 'argomento' => $a->evento, 'titolo' => $a->titolo, 'testo' => $a->testo, 'data' => self::momento($a->created_at), 'letto' => $a->letto_il !== null, 'pagina' => $a->url ? url($a->url) : null];
    }

    /** @return array{0: ?string, 1: ?string, 2: ?bool} letta il, risposta il, adesione */
    private static function risposta(mixed $p): array
    {
        return [self::momento($p?->letta_il), self::momento($p?->confermata_il), $p?->adesione === null ? null : (bool) $p->adesione];
    }

    public static function ricevuta(Circolare $c): array
    {
        [$letta, $risposta, $adesione] = self::risposta($c->destinatari->first()?->pivot);

        return ['id' => $c->id, 'protocollo' => $c->protocollo, 'titolo' => $c->titolo, 'categoria' => $c->categoria, 'pubblicata_il' => self::momento($c->pubblicata_il), 'richiede_conferma' => $c->richiede_conferma, 'richiede_adesione' => $c->richiede_adesione, 'letta' => $letta !== null, 'risposta_il' => $risposta, 'adesione' => $adesione];
    }

    public static function gestita(Circolare $c): array
    {
        return ['id' => $c->id, 'protocollo' => $c->protocollo, 'titolo' => $c->titolo, 'categoria' => $c->categoria, 'pubblicata_il' => self::momento($c->pubblicata_il), 'letture' => (int) $c->lette_count, 'destinatari' => (int) $c->destinatari_count];
    }

    public static function circolare(array $d): array
    {
        $c = $d['circolare'];
        [$letta, $risposta, $adesione] = self::risposta($d['mia']);

        return [
            'id' => $c->id, 'tipo' => $c->tipo, 'protocollo' => $c->protocollo, 'titolo' => $c->titolo, 'categoria' => $c->categoria, 'testo' => (string) $c->testo, 'autore' => $c->autore->nominativo, 'pubblicata_il' => self::momento($c->pubblicata_il), 'visibile_fino' => self::giorno($c->visibile_fino),
            'richiede_conferma' => (bool) $c->richiede_conferma, 'richiede_adesione' => (bool) $c->richiede_adesione, 'allegati' => self::allegati($c->allegati), 'pdf' => self::url('file.circolare', $c), 'letta_il' => $letta, 'risposta_il' => $risposta, 'adesione' => $adesione, 'gestibile' => $d['gestibile'],
            'rivolta_a' => $d['gestibile'] ? $c->regole->pluck('etichetta')->values()->all() : [], 'letture' => $d['gestibile'] ? $d['lette'] : null, 'totale_destinatari' => $d['gestibile'] ? $d['destinatari']->total() : null,
        ];
    }

    public static function lettore(User $u): array
    {
        [$letta, $risposta, $adesione] = self::risposta($u->pivot);

        return ['nominativo' => $u->nominativo, 'ruolo' => $u->ruolo->etichetta(), 'letta_il' => $letta, 'risposta_il' => $risposta, 'adesione' => $adesione];
    }

    public static function destinatari(array $o): array
    {
        return ['gruppi' => array_values(collect($o['gruppi'])->map(fn ($g, $k) => ['codice' => $k, 'nome' => $g[0], 'riferimento' => $g[1]])->all()), 'riferimenti' => array_values(collect($o['riferimenti'])->map(fn ($v, $k) => ['elenco' => $k, 'voci' => self::voci($v)])->all())];
    }
}
