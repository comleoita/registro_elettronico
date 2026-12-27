<?php

namespace App\Models\Google;

use Illuminate\Database\Eloquent\Model;

/** Una modifica da fare in Google Workspace. L'ordine dei tipi è quello in cui si eseguono. */
class Azione extends Model
{
    public const TIPI = [
        'unita' => 'Unità organizzative da creare', 'account' => 'Account da creare', 'sposta' => 'Account da spostare nella propria unità',
        'gruppo' => 'Gruppi da creare', 'aggiungi' => 'Persone da aggiungere ai gruppi', 'togli' => 'Persone da togliere dai gruppi',
    ];

    protected $table = 'google_azioni';

    protected $guarded = ['id'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['dati' => 'array', 'password' => 'encrypted'];
    }
}
