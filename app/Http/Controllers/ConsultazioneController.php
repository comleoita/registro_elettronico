<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Consultazione;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\User;
use App\Services\EsportaTabella;
use App\Services\Notifiche;
use App\Support\Campi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Consultazioni: questionari nominali o anonimi per famiglie, studenti e docenti. */
class ConsultazioneController extends Controller
{
    public function __construct(private Notifiche $notifiche) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $oggi = today()->format('Y-m-d');
        $ricevute = Consultazione::ricevuteDa($u)->where('anno_scolastico_id', anno_corrente()?->id)->orderByDesc('chiude')->orderByDesc('id')->get();

        return view('moduli.consultazioni.index', [
            'ricevute' => $ricevute, 'daFare' => Consultazione::daCompilare($u)->pluck('id'), 'oggi' => $oggi,
            'gestite' => $u->gestione() ? Consultazione::where('anno_scolastico_id', anno_corrente()?->id)->orderByDesc('id')->paginate(20) : null,
        ]);
    }

    private function modulo(Consultazione $c)
    {
        return view('moduli.consultazioni.form', ['c' => $c, 'classi' => Classe::correnti()->get()]);
    }

    public function create()
    {
        return $this->modulo(new Consultazione(['anonima' => true, 'apre' => today(), 'chiude' => today()->addDays(14), 'domande' => [], 'ruoli' => ['genitori'], 'classi' => []]));
    }

    public function edit(Consultazione $consultazione)
    {
        abort_if($consultazione->pubblicata_il, 422, 'Dopo la pubblicazione la consultazione non si modifica.');

        return $this->modulo($consultazione);
    }

    private function salva(Request $request, Consultazione $c): Consultazione
    {
        $dati = $request->validate([
            'titolo' => 'required|string|max:150', 'descrizione' => 'nullable|string|max:50000', 'ruoli' => 'required|array', 'ruoli.*' => Rule::in(array_keys(Consultazione::RUOLI)),
            'classi' => 'nullable|array', 'classi.*' => Rule::in(Classe::correnti()->pluck('id')), 'apre' => 'required|date_format:Y-m-d', 'chiude' => 'required|date_format:Y-m-d|after_or_equal:apre|after_or_equal:today', 'anonima' => 'required|boolean',
        ] + Campi::regole('domande', Campi::CONSULTAZIONE), ['ruoli.required' => 'Indica a chi è rivolta.']);
        [$domande, $errore] = Campi::componi($dati['domande'] ?? [], $c->domande ?? []);
        if ($errore || ! $domande) {
            throw ValidationException::withMessages(['domande' => $errore ?? 'Aggiungi almeno una domanda.']);
        }
        $c->fill(['domande' => $domande, 'ruoli' => array_values($dati['ruoli']), 'classi' => array_map('intval', array_values($dati['classi'] ?? [])), 'per_classe' => $request->boolean('per_classe'), 'esiti_pubblici' => $request->boolean('esiti_pubblici')] + $dati)->save();

        return $c;
    }

    public function store(Request $request)
    {
        abort_unless(anno_corrente(), 422, 'Definire l\'anno scolastico corrente.');

        return $this->fatto('Bozza salvata: controlla le domande e pubblica.', 'moduli.consultazioni.show', $this->salva($request, new Consultazione(['anno_scolastico_id' => anno_corrente()->id, 'autore_id' => $request->user()->id])));
    }

    public function update(Request $request, Consultazione $consultazione)
    {
        abort_if($consultazione->pubblicata_il, 422, 'Dopo la pubblicazione la consultazione non si modifica.');

        return $this->fatto('Bozza salvata.', 'moduli.consultazioni.show', $this->salva($request, $consultazione));
    }

    public function show(Request $request, Consultazione $consultazione)
    {
        $u = $request->user();
        $c = $consultazione;
        $mia = $c->destinatari()->where('user_id', $u->id)->first();
        $destinatario = $mia && $c->pubblicata_il && $c->apre <= today();
        $this->consenti($u->gestione() || $destinatario);
        $esiti = $u->gestione() ? $c->pubblicata_il && $c->esitiLeggibili() : $c->esiti_pubblici && $c->chiusa() && $c->partecipazione()[0] >= $c->soglia;

        return view('moduli.consultazioni.show', [
            'c' => $c, 'gestione' => $u->gestione(), 'puoRispondere' => $destinatario && $c->aperta() && ! $mia->risposto, 'risposto' => (bool) $mia?->risposto,
            'esiti' => $esiti ? $c->esiti($u->gestione()) : null, 'partecipazione' => $c->partecipazione(), 'perRuolo' => $u->gestione() ? $c->partecipazionePerRuolo() : [],
        ]);
    }

    public function rispondi(Request $request, Consultazione $consultazione)
    {
        $u = $request->user();
        $this->consenti($consultazione->destinatari()->where('user_id', $u->id)->exists());
        if (! $consultazione->aperta()) {
            return back()->withErrors('La consultazione non è aperta.');
        }
        [$regole, $nomi] = Campi::validazione($consultazione->domande);
        $dati = $request->validate($regole, [], $nomi);
        $risposte = Campi::risposte($consultazione->domande, $dati['risposte'] ?? []);
        if (! $risposte) {
            return back()->withErrors('Rispondi ad almeno una domanda.');
        }

        return $consultazione->rispondi($u, $risposte) ? $this->fatto('Grazie, le tue risposte sono state registrate.', 'moduli.consultazioni.show', $consultazione) : back()->withErrors('Hai già risposto: le risposte non si possono cambiare.');
    }

    public function pubblica(Consultazione $consultazione)
    {
        $c = $consultazione;
        abort_if($c->pubblicata_il, 422);
        if ($c->chiude < today()) {
            return back()->withErrors('La data di chiusura è già passata.');
        }
        $destinatari = $c->calcolaDestinatari();
        // La soglia si fissa qui: abbassarla dopo renderebbe riconoscibile chi ha già risposto.
        $c->soglia = Consultazione::sogliaScuola();
        if ($destinatari->count() < ($c->anonima ? $c->soglia : 1)) {
            return back()->withErrors($c->anonima ? "Per una consultazione anonima servono almeno {$c->soglia} destinatari." : 'Nessun destinatario ha un\'utenza attiva.');
        }
        $c->pubblica($destinatari);
        $this->avvisa($c, User::whereIn('id', $destinatari->keys())->get(), 'Nuova consultazione');

        return $this->fatto('Consultazione pubblicata per '.$destinatari->count().' persone.');
    }

    private function avvisa(Consultazione $c, iterable $utenti, string $titolo): void
    {
        $this->notifiche->invia($utenti, 'consultazione', $titolo, "{$c->titolo}. Si risponde dal {$c->apre->format('d/m/Y')} al {$c->chiude->format('d/m/Y')}.", route('moduli.consultazioni.show', $c));
    }

    /** Il promemoria raggiunge chi non ha risposto, senza mostrare a nessuno i nomi. */
    public function promemoria(Consultazione $consultazione)
    {
        if (! $consultazione->aperta() || $consultazione->promemoria_il?->isToday()) {
            return back()->withErrors($consultazione->aperta() ? 'Oggi hai già inviato un promemoria.' : 'La consultazione non è aperta.');
        }
        $this->avvisa($consultazione, User::whereIn('id', $consultazione->destinatari()->where('risposto', false)->select('user_id'))->where('attivo', true)->get(), 'Promemoria: consultazione aperta');
        $consultazione->update(['promemoria_il' => today()]);

        return $this->fatto('Promemoria inviato a chi non ha ancora risposto.');
    }

    public function proroga(Request $request, Consultazione $consultazione)
    {
        abort_if(! $consultazione->pubblicata_il || $consultazione->chiusa(), 422, 'Una consultazione chiusa non si può riaprire.');
        $consultazione->update($request->validate(['chiude' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'after_or_equal:'.$consultazione->apre->format('Y-m-d')]]));

        return $this->fatto('Data di chiusura aggiornata.');
    }

    public function chiudi(Consultazione $consultazione)
    {
        abort_unless($consultazione->aperta(), 422);
        $consultazione->update(['chiusa_il' => now()]);
        $consultazione->consolida();

        return $this->fatto('Consultazione chiusa.');
    }

    public function destroy(Consultazione $consultazione)
    {
        abort_if($consultazione->pubblicata_il, 422, 'Si eliminano solo le bozze.');
        $consultazione->delete();

        return $this->fatto('Bozza eliminata.', 'moduli.consultazioni.index');
    }

    public function soglia(Request $request)
    {
        $dati = $request->validate(['soglia' => 'required|integer|between:'.Consultazione::SOGLIA_MINIMA.',100']);
        Impostazione::scrivi('consultazioni_soglia', (string) $dati['soglia']);
        LogAttivita::scrivi('impostazioni', null, ['consultazioni_soglia' => $dati['soglia']]);

        return $this->fatto('Soglia salvata: vale per le consultazioni pubblicate da ora.');
    }

    private function leggibili(Consultazione $c): array
    {
        abort_unless($c->pubblicata_il && $c->esitiLeggibili(), 422, 'Gli esiti di una consultazione anonima sono disponibili dopo la chiusura e con abbastanza risposte.');

        return $c->esiti();
    }

    public function pdf(Consultazione $consultazione)
    {
        return Pdf::loadView('pdf.consultazione', ['c' => $consultazione, 'esiti' => $this->leggibili($consultazione), 'partecipazione' => $consultazione->partecipazione(), 'perRuolo' => $consultazione->partecipazionePerRuolo()])->download("consultazione-{$consultazione->id}.pdf");
    }

    public function esporta(Request $request, Consultazione $consultazione, string $formato, EsportaTabella $esporta)
    {
        $esiti = $this->leggibili($consultazione);
        if ($request->boolean('nominale')) {
            abort_if($consultazione->anonima, 422, 'La consultazione è anonima.');

            return $esporta->risposta($formato, "Risposte - {$consultazione->titolo}", ['Nominativo', 'Ruolo', ...array_column($consultazione->domande, 'etichetta')],
                $consultazione->nominali()->map(fn ($r) => [$r['nome'], ucfirst($r['ruolo']), ...array_map(fn ($d) => Campi::leggibile($d, $r['risposte'][$d['id']] ?? null), $consultazione->domande)]));
        }
        $righe = [];
        foreach ($esiti as $e) {
            $d = $e['domanda']['etichetta'];
            if ($e['nascosta']) {
                $righe[] = [$d, 'Troppo poche risposte', '', ''];
            }
            foreach ($e['valori'] as [$nome, $n, $p]) {
                $righe[] = [$d, $nome, $n, str_replace('.', ',', (string) $p).'%'];
            }
            foreach ($e['testi'] as $t) {
                $righe[] = [$d, $t, '', ''];
            }
        }

        return $esporta->risposta($formato, "Esiti - {$consultazione->titolo}", ['Domanda', 'Risposta', 'Numero', 'Percentuale'], $righe);
    }
}
