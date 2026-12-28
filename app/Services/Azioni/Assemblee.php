<?php

namespace App\Services\Azioni;

use App\Enums\Ruolo;
use App\Models\Assemblea;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\User;
use App\Services\Assemblee as Regole;
use App\Services\Notifiche;
use App\Services\Protocollo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Richiesta, decisione e annullamento delle assemblee studentesche. */
class Assemblee extends Azione
{
    public function __construct(private Regole $regole, private Notifiche $notifiche, private Protocollo $protocollo) {}

    public function chiedi(Request $request): Esito
    {
        $u = $request->user();
        $this->consenti($this->regole->puoChiedere($u) && anno_corrente() !== null);
        $dati = $request->validate([
            'per' => 'required', 'data' => 'required|date_format:Y-m-d', 'ora' => 'required|integer|min:1|max:12', 'durata' => 'required|integer|min:1|max:12',
            'ordine_giorno' => 'required|string|max:3000', 'luogo' => 'nullable|string|max:150', 'esperti' => 'nullable|string|max:1000', 'consenso' => 'accepted',
        ], ['consenso.accepted' => 'Per inviare la richiesta devi spuntare la conferma.']);
        $classe = (string) $dati['per'] === 'istituto' ? null : $this->regole->classi($u)->firstWhere('id', (int) $dati['per']);
        $this->consenti($classe !== null || ((string) $dati['per'] === 'istituto' && $this->regole->istituto($u)));
        $a = new Assemblea(['anno_scolastico_id' => anno_corrente()->id, 'classe_id' => $classe?->id, 'autore_id' => $u->id, 'data' => $dati['data'], 'ora' => $dati['ora'], 'durata' => $dati['durata'],
            'ordine_giorno' => $dati['ordine_giorno'], 'luogo' => $classe ? null : $dati['luogo'] ?? null, 'esperti' => $classe ? null : $dati['esperti'] ?? null, 'stato' => 'inviata']);
        $a->setRelation('classe', $classe);
        $lezioni = $this->regole->occupate($a);
        $a->docenti = $lezioni->map(fn ($l) => $l->cattedra->docente->nominativo)->unique()->values()->all();
        // Due rappresentanti insieme non devono ottenere due assemblee nello stesso mese.
        Cache::lock('assemblee', 20)->block(10, function () use ($a) {
            if ($m = $this->regole->impedimento($a)) {
                $this->rifiuta(['data' => $m]);
            }
            $a->save();
        });
        $this->protocollo->evento('richiesta_assemblea', $a);
        $url = route('moduli.assemblee.show', $a);
        $quando = $a->data->format('d/m/Y').', '.$a->orario;
        $this->notifiche->invia($this->dirigenza(), 'richiesta', $this->nome($a).' da approvare', $quando, $url);
        $this->notifiche->invia($lezioni->map(fn ($l) => $l->cattedra->docente->user)->filter(), 'richiesta', $this->nome($a).' nelle tue ore', "$quando. Chi la chiede dichiara che sei d'accordo: se non è così avvisa la dirigenza.", $url);

        return $this->fatto('Richiesta inviata: la dirigenza deve approvarla.', 'moduli.assemblee.show', $a);
    }

    public function decidi(Request $request, Assemblea $a): Esito
    {
        $this->consenti($request->user()->dirigenza());
        $dati = $request->validate(['esito' => 'required|in:accolta,respinta', 'nota' => 'nullable|required_if:esito,respinta|string|max:1000'], ['nota.required_if' => 'Scrivi perché non è approvata.']);
        DB::transaction(function () use ($request, $a, $dati) {
            $a->setRawAttributes(Assemblea::lockForUpdate()->findOrFail($a->id)->getAttributes(), true);
            if ($a->stato !== 'inviata') {
                $this->rifiuta(['esito' => 'Su questa richiesta è già stato deciso.']);
            }
            if ($dati['esito'] === 'accolta' && ($m = $this->regole->impedimento($a, false))) {
                $this->rifiuta(['esito' => $m]);
            }
            $a->update(['stato' => $dati['esito'], 'nota' => $dati['nota'] ?? null, 'decisa_da_id' => $request->user()->id, 'decisa_il' => now()]);
            if ($a->stato === 'accolta') {
                foreach ($this->regole->classiCoinvolte($a) as $c) {
                    EventoAgenda::create(['assemblea_id' => $a->id, 'classe_id' => $c->id, 'autore_id' => $request->user()->id, 'tipo' => 'comunicazione', 'data' => $a->data, 'ora' => $a->ora, 'titolo' => "{$a->titolo}, {$a->orario}",
                        'descrizione' => '<p>'.($a->luogo ? 'Luogo: '.e($a->luogo).'.<br>' : '').'Ordine del giorno:<br>'.nl2br(e($a->ordine_giorno)).'</p>']);
                }
            }
        });
        $this->protocollo->evento('esito_assemblea', $a);
        $url = route('moduli.assemblee.show', $a);
        $quando = $a->data->format('d/m/Y').', '.$a->orario;
        $this->notifiche->invia([$a->autore_id], 'richiesta', $this->nome($a).($a->stato === 'accolta' ? ' approvata' : ' non approvata'), $a->nota ?? $quando, $url);
        if ($a->stato === 'accolta') {
            $this->notifiche->invia($this->docenti($a), 'richiesta', $this->nome($a), $quando, $url);
        }

        return $this->fatto($a->stato === 'accolta' ? 'Assemblea approvata: è in agenda e le famiglie saranno avvisate.' : 'Richiesta non approvata.');
    }

    public function annulla(Request $request, Assemblea $a): Esito
    {
        $u = $request->user();
        $this->consenti($a->annullabile($u));
        $approvata = $a->stato === 'accolta';
        DB::transaction(function () use ($a) {
            $a->update(['stato' => 'annullata']);
            // Uno per volta: chi aveva ricevuto l'avviso saprà che non si tiene più.
            $a->eventi->each->delete();
        });
        $avvisa = collect($approvata ? $this->docenti($a) : [])->merge($this->dirigenza())->push($a->autore)->filter(fn ($x) => $x && ! $x->is($u));
        $this->notifiche->invia($avvisa, 'richiesta', $this->nome($a).' annullata', $a->data->format('d/m/Y').', '.$a->orario, route('moduli.assemblee.show', $a));

        return $this->fatto('Assemblea annullata.');
    }

    private function nome(Assemblea $a): string
    {
        return $a->titolo.($a->classe ? ' della '.$a->classe->nome : '');
    }

    private function dirigenza()
    {
        return User::whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente])->where('attivo', true)->get();
    }

    /** Docenti delle ore occupate; per l'istituto, o senza orario, quelli delle classi coinvolte. */
    private function docenti(Assemblea $a)
    {
        $ore = $this->regole->occupate($a)->map(fn ($l) => $l->cattedra->docente->user)->filter();

        return $ore->isNotEmpty() ? $ore : Docente::with('user')->where('attivo', true)->whereHas('cattedre', fn ($q) => $q->valideIl($a->data->format('Y-m-d'))->whereIn('classe_id', $this->regole->classiCoinvolte($a)->pluck('id')))->get()->map->user->filter();
    }
}
