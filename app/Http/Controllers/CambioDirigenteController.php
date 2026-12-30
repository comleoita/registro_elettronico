<?php

namespace App\Http\Controllers;

use App\Enums\Ruolo;
use App\Models\User;
use App\Services\CambioDirigente;
use App\Services\Credenziali;
use App\Support\CodiceFiscale;
use Illuminate\Http\Request;

class CambioDirigenteController extends Controller
{
    public function __construct(private CambioDirigente $cambio) {}

    public function form()
    {
        return view('utenti.dirigente', ['corso' => $this->cambio->inCorso(), 'attuali' => User::where(['ruolo' => Ruolo::Dirigente, 'attivo' => true])->orderBy('id')->get(), 'password' => self::chiedePassword()]);
    }

    public function registra(Request $request)
    {
        $request->merge(['codice_fiscale' => CodiceFiscale::pulito(is_string($request->codice_fiscale) ? $request->codice_fiscale : null)]);
        $dati = $request->validate(CambioDirigente::regole() + (self::chiedePassword() ? ['password_attuale' => 'required|current_password'] : []), ['password_attuale.current_password' => 'La password non è corretta.'], ['atto' => 'atto di nomina', 'password_attuale' => 'password']);
        unset($dati['password_attuale']);
        [$u, $password] = $this->cambio->registra($request->user(), $dati);

        return redirect()->route('utenti.dirigente')->with('credenziali', [$u->username, $password, Credenziali::accountGoogle($u)]);
    }

    public function annulla(Request $request)
    {
        $this->cambio->annulla($request->user());

        return $this->fatto('Cambio annullato: la nuova utenza è disattivata.', 'utenti.dirigente');
    }

    /** Chi è entrato con SPID, CIE, CNS o Google può non conoscere la propria password. */
    private static function chiedePassword(): bool
    {
        return session('accesso.metodo', 'password') === 'password';
    }
}
