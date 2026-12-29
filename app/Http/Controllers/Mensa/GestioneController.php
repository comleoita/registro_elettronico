<?php

namespace App\Http\Controllers\Mensa;

use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Models\Impostazione;
use App\Models\Mensa\Fascia;
use App\Models\Mensa\Iscrizione;
use App\Models\Mensa\Turno;
use App\Models\Plesso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Iscritti, turni, prezzi e orari della mensa. */
class GestioneController extends Controller
{
    public function iscritti(Request $request)
    {
        $classi = Classe::correnti()->get();
        $classe = $classi->firstWhere('id', $request->integer('classe'));
        $iscrizioni = Iscrizione::with('fascia', 'alunno.iscrizioneCorrente')->where('anno_scolastico_id', anno_corrente()?->id)->get()
            ->filter(fn ($i) => ! $i->al || $i->al >= today())->keyBy('alunno_id');

        return view('mensa.iscritti', [
            'classi' => $classi, 'classe' => $classe, 'alunni' => $classe?->alunniIl(), 'iscrizioni' => $iscrizioni,
            'conteggi' => $iscrizioni->countBy(fn ($i) => $i->alunno->iscrizioneCorrente?->classe_id), 'fasce' => Fascia::orderBy('nome')->pluck('nome', 'id'),
        ]);
    }

    /** Iscrive (o toglie) gli alunni scelti di una classe, tutti con le stesse scelte. */
    public function iscrivi(Request $request)
    {
        $anno = anno_corrente();
        abort_unless($anno, 422, 'Definire prima l\'anno scolastico corrente.');
        $togli = $request->input('azione') === 'togli';
        $dati = $request->validate([
            'classe_id' => 'required|integer',
            'alunni' => 'required|array', 'alunni.*' => 'integer',
            'giorni' => [Rule::requiredIf(! $togli), 'array'], 'giorni.*' => 'integer|between:1,6',
            'dal' => [Rule::requiredIf(! $togli), 'nullable', 'date'],
            'al' => 'nullable|date|after_or_equal:dal',
            'da_casa' => 'nullable|boolean',
            'fascia_id' => 'nullable|exists:mensa_fasce,id',
        ], ['alunni.required' => 'Scegli almeno un alunno.', 'giorni.required' => 'Scegli almeno un giorno.']);
        $classe = Classe::correnti()->findOrFail($dati['classe_id']);
        $alunni = $classe->iscrizioni()->whereIn('alunno_id', $dati['alunni'])->whereNull('al')->pluck('alunno_id');
        DB::transaction(function () use ($alunni, $dati, $togli, $anno, $request) {
            foreach ($alunni as $id) {
                if ($togli) {
                    if ($i = Iscrizione::where(['alunno_id' => $id, 'anno_scolastico_id' => $anno->id])->first()) {
                        // Chi ha già usato il servizio conserva il periodo; chi non ha ancora iniziato si cancella.
                        $i->dal < today() ? $i->update(['al' => $i->al && $i->al < today() ? $i->al : today()->subDay()]) : $i->delete();
                    }

                    continue;
                }
                Iscrizione::updateOrCreate(['alunno_id' => $id, 'anno_scolastico_id' => $anno->id], [
                    'giorni' => array_values(array_map('intval', $dati['giorni'])), 'dal' => $dati['dal'], 'al' => $dati['al'] ?? null,
                    'da_casa' => (bool) ($dati['da_casa'] ?? false), 'fascia_id' => $dati['fascia_id'] ?? null, 'autore_id' => $request->user()->id,
                ]);
            }
        });
        $n = $alunni->count();

        return $this->fatto(($n === 1 ? '1 alunno' : "$n alunni").($togli ? ' tolti dalla mensa.' : ' iscritti alla mensa.'), 'mensa.iscritti', ['classe' => $classe->id]);
    }

    public function impostazioni()
    {
        return view('mensa.impostazioni', ['turni' => Turno::with('classi')->orderBy('sede')->orderBy('ora')->get(), 'fasce' => Fascia::orderBy('nome')->get(), 'classi' => Classe::correnti()->get(), 'plessi' => Plesso::scelte()]);
    }

    public function salva(Request $request)
    {
        $dati = $request->validate([
            'mensa_ora_limite' => 'required|date_format:H:i', 'mensa_ora_pasto' => 'required|date_format:H:i',
            'mensa_prezzo' => 'nullable|numeric|between:0,100', 'mensa_settimane' => 'required|integer|between:1,8', 'mensa_rotazione_dal' => 'nullable|date',
        ]);
        foreach ($dati as $k => $v) {
            Impostazione::scrivi($k, (string) $v);
        }

        return $this->fatto('Impostazioni salvate.');
    }

    public function turno(Request $request)
    {
        $dati = $request->validate(['nome' => 'required|string|max:60', 'sede' => ['nullable', Rule::in(array_keys(Plesso::scelte()))], 'ora' => 'required|date_format:H:i', 'classi' => 'array', 'classi.*' => 'integer']);
        DB::transaction(function () use ($dati) {
            $t = Turno::create(['nome' => $dati['nome'], 'sede' => $dati['sede'] ?? null, 'ora' => $dati['ora']]);
            $ids = Classe::correnti()->whereIn('id', $dati['classi'] ?? [])->pluck('id');
            // Una classe ha un solo turno.
            DB::table('mensa_turno_classi')->whereIn('classe_id', $ids)->delete();
            $t->classi()->attach($ids);
        });

        return $this->fatto('Turno aggiunto.');
    }

    public function eliminaTurno(Turno $turno)
    {
        $turno->delete();

        return $this->fatto('Turno eliminato.');
    }

    public function fascia(Request $request)
    {
        Fascia::create($request->validate(['nome' => 'required|string|max:60', 'prezzo' => 'required|numeric|between:0,100']));

        return $this->fatto('Fascia di prezzo aggiunta.');
    }

    public function eliminaFascia(Fascia $fascia)
    {
        $fascia->delete();

        return $this->fatto('Fascia eliminata: chi l\'aveva torna al prezzo generale.');
    }
}
