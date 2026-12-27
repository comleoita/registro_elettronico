<?php

namespace App\Http\Api\Risorse;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Api\Dispositivo;
use App\Models\User;
use App\Support\ModuliRegistro;

class Profilo extends Risorsa
{
    private const GRUPPI = ['famiglia', 'personale', 'insegnante', 'gestione', 'dirigenza', 'dirigente'];

    public static function io(User $u, int $avvisi): array
    {
        return [
            'id' => $u->id, 'nome' => $u->nome, 'cognome' => $u->cognome, 'nome_utente' => $u->username, 'ruolo' => $u->ruolo->value, 'ruolo_testo' => $u->ruolo->etichetta(),
            'email' => $u->email, 'email_confermata' => $u->email_verificata_il !== null,
            'gruppi' => array_values(array_filter(self::GRUPPI, fn ($g) => $u->$g())),
            'alunni' => $u->famiglia() ? self::tutte($u->alunniSeguiti(), fn ($a) => self::seguito($a, $u)) : [],
            'avvisi_da_leggere' => $avvisi,
        ];
    }

    private static function seguito(Alunno $a, User $u): array
    {
        return ['id' => $a->id, 'nome' => $a->nome, 'cognome' => $a->cognome, 'classe' => self::classe($a->classe), 'classe_completa' => $a->classe?->nome_completo, 'maggiorenne' => $a->maggiorenne(), 'puo_agire' => $a->rappresentatoDa($u)];
    }

    public static function istituto(?AnnoScolastico $a, iterable $ore, iterable $chiusure): array
    {
        return [
            'nome' => impostazione('istituto_nome'), 'anno' => $a?->nome,
            'periodi' => self::tutte($a?->periodi ?? [], fn ($p) => ['id' => $p->id, 'nome' => $p->nome, 'inizio' => self::giorno($p->inizio), 'fine' => self::giorno($p->fine)]),
            'ore' => self::tutte($ore, fn ($o) => ['numero' => $o->numero, 'inizio' => self::ora($o->inizio), 'fine' => self::ora($o->fine)]),
            'giorni' => self::voci(config('registro.giorni')),
            'chiusure' => self::tutte($chiusure, fn ($c) => ['dal' => self::giorno($c->dal), 'al' => self::giorno($c->al), 'descrizione' => (string) $c->descrizione]),
            'moduli' => ModuliRegistro::accesi(),
        ];
    }

    public static function dispositivo(Dispositivo $d, ?Dispositivo $questo): array
    {
        return ['id' => $d->id, 'nome' => $d->nome, 'app' => $d->applicazione->nome, 'collegato_il' => self::momento($d->created_at), 'ultimo_uso' => self::momento($d->ultimo_uso), 'scade_il' => self::momento($d->scade_il),
            'questo' => $d->id === $questo?->id, 'spinta' => $d->spinta_token !== null];
    }
}
