<?php

namespace App\Http\Controllers\Mensa;

use App\Http\Controllers\Controller;
use App\Models\Mensa\Iscrizione;
use App\Models\Mensa\Piatto;
use App\Services\Mensa;
use Illuminate\Http\Request;

/** Menu a rotazione, con gli allergeni. */
class MenuController extends Controller
{
    public function index(Request $request, Mensa $mensa)
    {
        $corrente = $mensa->settimana(today());
        $settimana = max(1, min($mensa->settimane(), $request->integer('settimana') ?: $corrente));
        $sabato = Iscrizione::where('anno_scolastico_id', anno_corrente()?->id)->get()->contains(fn ($i) => in_array(6, $i->giorni));

        return view('mensa.menu', [
            'settimana' => $settimana, 'corrente' => $corrente, 'settimane' => $mensa->settimane(), 'gestisce' => $request->user()->gestisceMensa(),
            'giorni' => array_slice(Iscrizione::GIORNI, 0, $sabato ? 6 : 5, true), 'piatti' => Piatto::where('settimana', $settimana)->get()->keyBy('giorno'),
        ]);
    }

    public function salva(Request $request, Mensa $mensa)
    {
        $dati = $request->validate([
            'settimana' => 'required|integer|between:1,'.$mensa->settimane(),
            'piatti' => 'required|array', 'piatti.*' => 'nullable|string|max:500',
            'allergeni' => 'array', 'allergeni.*' => 'array', 'allergeni.*.*' => 'in:'.implode(',', array_keys(Piatto::ALLERGENI)),
        ]);
        foreach (array_intersect_key($dati['piatti'], Iscrizione::GIORNI) as $giorno => $testo) {
            $chiave = ['settimana' => $dati['settimana'], 'giorno' => $giorno];
            $testo = trim((string) $testo);
            $testo === ''
                ? Piatto::where($chiave)->get()->each->delete()
                : Piatto::updateOrCreate($chiave, ['piatti' => $testo, 'allergeni' => array_values($dati['allergeni'][$giorno] ?? [])]);
        }

        return $this->fatto('Menu salvato.', 'mensa.menu', ['settimana' => $dati['settimana']]);
    }
}
