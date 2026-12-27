<?php

namespace App\Http\Controllers;

use App\Services\Azioni\Comuni;
use App\Services\Azioni\Esito;
use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    use Comuni;

    protected function fatto(string $messaggio, ?string $rotta = null, mixed $parametri = []): RedirectResponse
    {
        return ($rotta ? redirect()->route($rotta, $parametri) : back())->with('ok', $messaggio);
    }

    /** Dal risultato di un'azione alla pagina successiva, con il messaggio e gli eventuali avvisi. */
    protected function prosegui(Esito $e): RedirectResponse
    {
        $r = $e->rotta ? redirect()->route($e->rotta, $e->parametri) : back();
        $r = $e->messaggio === '' ? $r : $r->with('ok', $e->messaggio);

        return $e->avvisi ? $r->withErrors($e->avvisi) : $r;
    }
}
