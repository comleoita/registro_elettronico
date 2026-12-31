<?php

namespace App\Support\Menu;

use App\Models\User;

/** Il foglio del giorno, per docenti e studenti quando la dirigenza lo rende visibile. */
class Sostituzioni
{
    public static function voci(User $u): array
    {
        return $u->vedeSostituzioni() && ! $u->dirigenza() ? ['Orario' => ['voci' => ['Sostituzioni del giorno' => route('sostituzioni.giorno')]]] : [];
    }
}
