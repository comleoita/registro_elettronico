<?php

namespace App\Http\Controllers\Scioperi;

use App\Http\Controllers\Controller;
use App\Models\Scioperi\Sciopero;
use App\Models\User;
use App\Services\Scioperi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Schede degli scioperi: dati, scadenze, inviti e circolari. */
class ScioperoController extends Controller
{
    public const SCHEDE = ['riepilogo' => 'Riepilogo', 'classi' => 'Classi', 'personale' => 'Personale', 'servizi' => 'Servizi da garantire', 'dati' => 'Dati finali'];

    public function __construct(private Scioperi $scioperi) {}

    public function index(Request $request)
    {
        $u = $request->user();
        if (! $u->gestisceScioperi()) {
            $miei = Sciopero::with(['risposte' => fn ($q) => $q->where('user_id', $u->id)])->where('stato', 'attivo')->whereNotNull('invitati_il')->where('data', '>=', today()->format('Y-m-d'))->orderBy('data')->get()->filter->riguarda($u);

            return view('scioperi.miei', ['scioperi' => $miei]);
        }

        return view('scioperi.index', ['scioperi' => Sciopero::orderByDesc('data')->paginate(30)]);
    }

    public function create()
    {
        return view('scioperi.form', ['s' => new Sciopero]);
    }

    public function edit(Sciopero $sciopero)
    {
        abort_unless($sciopero->attivo(), 422, 'Lo sciopero è chiuso o revocato: non si può modificare.');

        return view('scioperi.form', ['s' => $sciopero]);
    }

    private function valida(Request $request, ?Sciopero $s = null): array
    {
        $dati = $request->validate([
            'data' => ['required', 'date_format:Y-m-d', Rule::unique('scioperi', 'data')->where('stato', '!=', 'revocato')->ignore($s)],
            'durata' => ['required', Rule::in(array_keys(Sciopero::DURATE))], 'personale' => ['required', Rule::in(array_keys(Sciopero::PERSONALE))],
            'sigle' => 'required|string|max:2000', 'motivazioni' => 'nullable|string|max:3000', 'rappresentativita' => 'nullable|string|max:2000', 'voti_rsu' => 'nullable|string|max:2000',
            'precedenti' => 'nullable|string|max:2000', 'servizi' => 'nullable|string|max:2000', 'assenze_alunni' => ['required', Rule::in(array_keys(Sciopero::ASSENZE))], 'risposte_entro' => 'nullable|date_format:Y-m-d|before_or_equal:data',
        ], ['data.unique' => 'C\'è già uno sciopero in questa data: aggiungi i sindacati a quella scheda.', 'risposte_entro.before_or_equal' => 'Le risposte si raccolgono al massimo fino al giorno dello sciopero.']);
        // Dopo gli inviti, cambiare giorno, durata o personale renderebbe false le risposte già date.
        if ($s?->invitati_il && ($dati['data'] !== $s->data->format('Y-m-d') || $dati['durata'] !== $s->durata || $dati['personale'] !== $s->personale)) {
            back()->withInput()->withErrors('Il personale è già stato avvisato: per cambiare giorno, durata o personale revoca questo sciopero e creane un altro.')->throwResponse();
        }

        return $dati;
    }

    public function store(Request $request)
    {
        $s = Sciopero::create($this->valida($request) + ['autore_id' => $request->user()->id]);

        return $this->conAvvertenza($s, 'Sciopero inserito.');
    }

    public function update(Request $request, Sciopero $sciopero)
    {
        abort_unless($sciopero->attivo(), 422, 'Lo sciopero è chiuso o revocato: non si può modificare.');
        $sciopero->update($this->valida($request, $sciopero));

        return $this->conAvvertenza($sciopero, 'Modifiche salvate.');
    }

    private function conAvvertenza(Sciopero $s, string $ok)
    {
        $r = $this->fatto($ok, 'scioperi.show', $s);

        return ($a = Scioperi::periodoVietato($s->data)) ? $r->withErrors("Controlla la data. $a") : $r;
    }

    public function show(Request $request, Sciopero $sciopero)
    {
        $scheda = isset(self::SCHEDE[$request->query('scheda')]) ? $request->query('scheda') : 'riepilogo';
        $dati = match ($scheda) {
            'classi' => ['classi' => $this->scioperi->classi($sciopero)],
            'personale' => ['persone' => $sciopero->nominativi_eliminati_il ? collect() : $this->scioperi->persone($sciopero)],
            'servizi' => ['servizi' => $sciopero->servizi()->with('user')->get(), 'persone' => $sciopero->attivo() ? User::whereIn('id', $this->scioperi->persone($sciopero)->pluck('user_id')->filter())->orderBy('cognome')->orderBy('nome')->get() : collect()],
            'dati' => ['totali' => $sciopero->totali ?? ($sciopero->data->isFuture() ? null : $this->scioperi->totali($sciopero))],
            default => ['conta' => $this->conta($sciopero), 'scadenze' => $this->scadenze($sciopero), 'precedenti' => $this->scioperi->precedenti($sciopero)],
        };

        return view('scioperi.show', ['s' => $sciopero, 'scheda' => $scheda, 'schede' => self::SCHEDE, 'vietato' => $sciopero->attivo() ? Scioperi::periodoVietato($sciopero->data) : null] + $dati);
    }

    private function conta(Sciopero $s): array
    {
        if ($s->nominativi_eliminati_il || ! $s->attivo()) {
            return [];
        }
        $scelte = $this->scioperi->persone($s)->countBy(fn ($p) => $p->scelta ?? 'senza');

        return ['Aderiscono' => $scelte['aderisce'] ?? 0, 'Non aderiscono' => $scelte['non_aderisce'] ?? 0, 'Non hanno deciso' => $scelte['indeciso'] ?? 0, 'Non hanno risposto' => $scelte['senza'] ?? 0];
    }

    /** @return list<array{0: string, 1: Carbon, 2: bool}> che cosa, entro quando, fatto */
    private function scadenze(Sciopero $s): array
    {
        return [
            ['Invito al personale', $s->data->copy()->subDays(9), $s->invitati_il !== null],
            ['Avviso alle famiglie', $s->data->copy()->subDays(5), $s->circolareFamiglie?->pubblicata_il !== null],
            ['Nomi per i servizi da garantire, se ce ne sono', $s->data->copy()->subDays(5), $s->servizi()->exists()],
            ['Presenze e dati finali, da riportare nel SIDI', $s->data->copy(), $s->stato === 'chiuso'],
        ];
    }

    public function destroy(Sciopero $sciopero)
    {
        abort_if($sciopero->invitati_il || ! $sciopero->attivo() || $sciopero->presenze()->exists() || $sciopero->classi()->whereNotNull('variazione_id')->exists(), 422, 'Lo sciopero è già stato comunicato o gestito: si può solo revocare.');
        $sciopero->delete();

        return $this->fatto('Sciopero eliminato.', 'scioperi.index');
    }

    public function invita(Sciopero $sciopero)
    {
        abort_if(! $sciopero->attivo() || $sciopero->invitati_il || $sciopero->data->isPast() && ! $sciopero->data->isToday(), 422, 'Il personale è già stato avvisato, oppure lo sciopero è passato.');
        $n = $this->scioperi->invita($sciopero);

        return $this->fatto("Persone avvisate nel registro: $n. Possono rispondere fino al {$sciopero->risposte_entro->format('d/m/Y')}.");
    }

    public function revoca(Sciopero $sciopero)
    {
        abort_unless($sciopero->attivo(), 422, 'Lo sciopero è già chiuso o revocato.');
        $this->scioperi->revoca($sciopero);

        return $this->fatto('Sciopero revocato. Le classi tornano all\'orario normale; alle famiglie va comunque detto con una circolare.');
    }

    public function circolare(Request $request, Sciopero $sciopero, string $per)
    {
        abort_unless($sciopero->attivo(), 422, 'Lo sciopero è chiuso o revocato.');
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');

        return $this->fatto('Bozza pronta: controllala, correggila e pubblicala.', 'circolari.show', $this->scioperi->circolare($sciopero, $per, $request->user()));
    }
}
