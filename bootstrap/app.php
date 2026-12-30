<?php

use App\Http\Api\Errori;
use App\Http\Middleware\ApplicaTema;
use App\Http\Middleware\AvvisiVisti;
use App\Http\Middleware\ControllaUtente;
use App\Http\Middleware\DominioMinisito;
use App\Http\Middleware\IntestazioniSicurezza;
use App\Http\Middleware\ModuloAcceso;
use App\Http\Middleware\SitoAttivo;
use App\Models\Sito\Reindirizzamento;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // I domini dei minisiti si fermano qui, prima di sessione, cookie e rotte del registro.
        $middleware->prepend(DominioMinisito::class);
        $middleware->web(append: [
            IntestazioniSicurezza::class,
            ApplicaTema::class,
            AvvisiVisti::class,
        ]);
        $middleware->alias(['utente' => ControllaUtente::class, 'sito' => SitoAttivo::class, 'modulo' => ModuloAcceso::class]);
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Password e chiavi non tornano mai nella sessione dopo un errore di compilazione.
        $exceptions->dontFlash(['attuale', 'token', 'password_email', 'password_codice', 'posta_password', 'telegram_token', 'sms_chiave', 'marca_password', 'sigillo_segreto', 'sigillo_pin', 'conservatore_password', 'google_segreto', 'spid_segreto', 'peo.in_password', 'peo.out_password', 'pec.in_password', 'pec.out_password']);
        // Le API rispondono sempre nella stessa forma, anche per indirizzi che non esistono.
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*') ? Errori::da($e) : null);
        // Gli indirizzi del vecchio sito della scuola portano alla pagina copiata.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->isMethod('GET') && ! $request->expectsJson() && ($u = Reindirizzamento::per($request)) ? redirect()->away($u, 301) : null);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
