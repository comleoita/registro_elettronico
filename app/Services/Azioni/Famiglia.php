<?php

namespace App\Services\Azioni;

use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Certificato;
use App\Models\CertificazioneCompetenze;
use App\Models\Classe;
use App\Models\DisponibilitaColloquio;
use App\Models\DocumentoDidattico;
use App\Models\EventoAgenda;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\Materiale;
use App\Models\Nota;
use App\Models\Osservazione;
use App\Models\PrenotazioneColloquio;
use App\Models\PresenzaOra;
use App\Models\Recuperi\Prova;
use App\Models\RegistroArchiviato;
use App\Services\Competenze;
use App\Services\Frequenza;
use App\Services\LettureScrutinio;
use App\Services\Notifiche;
use App\Services\ScuolaLavoro;
use App\Support\Valutazione;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Ciò che studenti e genitori vedono e fanno per ogni alunno. Vale per le pagine e per le API. */
class Famiglia extends Azione
{
    public const SEZIONI = ['voti' => 'Voti', 'assenze' => 'Assenze', 'agenda' => 'Agenda', 'lezioni' => 'Argomenti', 'note' => 'Note', 'materiali' => 'Materiali', 'scrutini' => 'Scrutini', 'documenti' => 'Documenti', 'colloqui' => 'Colloqui'];

    /** Dati di una sezione della pagina dell'alunno. */
    public function sezione(Request $request, Alunno $alunno, string $sezione): array
    {
        $this->consenti($request->user()->vedeAlunno($alunno));
        abort_unless(isset(self::SEZIONI[$sezione]), 404);
        $classe = $alunno->classe;
        abort_unless($classe, 404, 'Nessuna iscrizione nell\'anno in corso.');
        $oggi = today()->format('Y-m-d');
        $dati = match ($sezione) {
            'voti' => ['periodi' => anno_corrente()->periodi->map(fn ($p) => ['periodo' => $p,
                'materie' => $alunno->voti()->with(['materia', 'classe', 'docente'])->whereIn('classe_id', $classe->dellAnno())->whereBetween('data', [$p->inizio->format('Y-m-d'), $p->fine->format('Y-m-d')])->orderBy('data')->get()
                    ->groupBy('materia_id')->map(fn ($v) => ['materia' => $v[0]->materia, 'voti' => $v, 'media' => Valutazione::media($v)])->sortBy('materia.ordine')])],
            'assenze' => ['frequenza' => app(Frequenza::class)->alunno($alunno, $classe), 'eventi' => $alunno->eventiPresenza()->with('giustificatore')->whereIn('classe_id', $classe->dellAnno())->orderByDesc('data')->get(), 'singole' => PresenzaOra::where('alunno_id', $alunno->id)->whereIn('classe_id', $classe->dellAnno())->whereIn('stato', ['assente', 'fuori'])->orderByDesc('data')->orderBy('ora')->get(), 'giustifica' => $this->puoGiustificare($request, $alunno)],
            'agenda' => ['eventi' => EventoAgenda::with(['materia', 'autore'])->perAlunno($alunno, $classe)->where('data', '>=', $request->boolean('passati') ? '1900-01-01' : $oggi)->orderBy('data')->orderBy('ora')->get()->groupBy(fn ($e) => $e->data->format('Y-m-d'))],
            // Le attività di sostegno compaiono solo ai genitori dell'alunno e solo se il docente ha scelto di mostrarle.
            'lezioni' => ['attivita' => $request->user()->genitore ? $alunno->attivitaSostegno()->with('docente')->where('visibile_famiglia', true)->orderByDesc('data')->limit(30)->get() : collect(),
                'lezioni' => $lezioni = Lezione::with(['materia', 'docente'])->perAlunno($alunno, $classe)->orderByDesc('data')->orderBy('ora')->paginate(30),
                'materiali' => Materiale::with('allegati')->perFamiglia($alunno, $classe)->whereIn('lezione_id', $lezioni->pluck('id'))->get()->groupBy('lezione_id')],
            'note' => ['note' => $this->note($alunno, $classe), 'osservazioni' => Osservazione::with('autore')->where('alunno_id', $alunno->id)->where('visibile_famiglia', true)->orderByDesc('data')->get()],
            'materiali' => ['materiali' => Materiale::with(['materia', 'docente', 'allegati'])->perFamiglia($alunno, $classe)->orderByDesc('id')->get()],
            'documenti' => [
                'documenti' => $alunno->documenti()->with('allegati')->where('visibile_famiglia', true)->get(), 'formazione' => modulo('fsl') ? app(ScuolaLavoro::class)->alunno($alunno) : null,
                'didattici' => DocumentoDidattico::perFamiglia($alunno, $classe),
                'certificati' => Certificato::where('alunno_id', $alunno->id)->where('visibile', true)->whereNull('annullato_il')->latest('id')->get(),
                'certificazioni' => CertificazioneCompetenze::with('scrutinio.classe.annoScolastico')->where('alunno_id', $alunno->id)->get()->filter(fn ($c) => app(Competenze::class)->visibileAllaFamiglia($c)),
            ] + $this->valutazione($request, $alunno, $classe),
            'scrutini' => $this->valutazione($request, $alunno, $classe),
            'colloqui' => $this->colloqui($request, $alunno, $classe),
        };

        return $dati + ['alunno' => $alunno, 'classe' => $classe, 'sezione' => $sezione];
    }

    /** Pagelle, comunicazioni dei recuperi, pagelline e prove, con le conferme di lettura di chi guarda. */
    private function valutazione(Request $request, Alunno $alunno, Classe $classe): array
    {
        return [
            'letture' => app(LettureScrutinio::class)->per($request->user(), $alunno, $classe),
            'prove' => Prova::with(['materia', 'aula'])->whereRelation('studenti', 'alunno_id', $alunno->id)->whereHas('sessione', fn ($q) => $q->whereNotNull('pubblicata_il')->where('anno_scolastico_id', anno_corrente()?->id))->orderBy('data')->orderBy('inizio')->get(),
            'recuperi' => app(LettureScrutinio::class)->recuperi($alunno, $classe),
            'archiviati' => RegistroArchiviato::visibiliA($request->user())->with('annoScolastico')->where('alunno_id', $alunno->id)->where('anno_scolastico_id', '!=', anno_corrente()->id)->orderByDesc('anno_scolastico_id')->get(),
        ];
    }

    /** Ogni genitore e lo studente confermano per sé, dopo aver aperto il documento. */
    public function confermaLettura(Request $request, Alunno $alunno): Esito
    {
        $u = $request->user();
        $this->consenti($u->famiglia() && $u->vedeAlunno($alunno));
        $dati = $request->validate(['tipo' => ['required', Rule::in(array_keys(LettureScrutinio::TIPI))], 'id' => 'required|integer']);
        if ($errore = app(LettureScrutinio::class)->conferma($u, $alunno, $dati['tipo'], (int) $dati['id'])) {
            $this->rifiuta(['documento' => $errore]);
        }

        return $this->fatto('Lettura confermata.');
    }

    /** Note personali di tutto l'anno e note di classe dei giorni in cui l'alunno era in quella classe. */
    private function note(Alunno $alunno, Classe $classe): Collection
    {
        $iscrizioni = $alunno->iscrizioni()->whereIn('classe_id', $classe->dellAnno())->get();

        return Nota::with(['autore', 'gruppo'])->whereIn('classe_id', $classe->dellAnno())->whereNull('annullata_il')->where('solo_docenti', false)->where(function ($q) use ($alunno, $iscrizioni) {
            $q->where('alunno_id', $alunno->id);
            foreach ($iscrizioni as $i) {
                $q->orWhere(fn ($w) => $w->whereNull('alunno_id')->where('classe_id', $i->classe_id)->where('data', '>=', $i->dal->format('Y-m-d'))
                    ->when($i->al, fn ($x) => $x->where('data', '<=', $i->al->format('Y-m-d')))
                    ->where(fn ($x) => $x->whereNull('gruppo_id')->orWhere('gruppo_id', $i->gruppo_id)));
            }
        })->orderByDesc('data')->get();
    }

    /** Lo studente maggiorenne giustifica da sé; i genitori solo se la scuola lo consente ancora. */
    private function puoGiustificare(Request $request, Alunno $alunno): bool
    {
        $u = $request->user();

        return $alunno->rappresentatoDa($u);
    }

    public function giustifica(Request $request, EventoPresenza $evento): Esito
    {
        $this->consenti($this->puoGiustificare($request, $evento->alunno));
        abort_if($evento->giustificata(), 422, 'Evento già giustificato.');
        $evento->update($request->validate(['motivazione' => 'required|string|max:255']) + ['giustificata_da' => $request->user()->id, 'giustificata_il' => now()]);

        return $this->fatto('Giustificazione inviata.');
    }

    private function colloqui(Request $request, Alunno $alunno, $classe): array
    {
        // Il docente di sostegno compare solo alla famiglia dell'alunno che segue.
        $sostegno = $alunno->cattedreSostegno()->pluck('cattedre.id');
        $docenti = Cattedra::where('classe_id', $classe->id)->valideIl()->with(['docente', 'materia', 'sostituzioni' => fn ($q) => $q->valideIl()])->get()
            ->filter(fn ($c) => $c->sostegno() ? $sostegno->contains($c->id) : $c->riguarda($alunno, $classe))
            ->flatMap(fn ($c) => collect([$c->docente_id])->merge($c->sostituzioni->pluck('supplente_id'))->map(fn ($id) => ['id' => $id, 'materia' => $c->materia->nome]))
            ->groupBy('id')->map(fn ($r) => $r->pluck('materia')->unique()->join(', '));

        return [
            'materie' => $docenti,
            'disponibilita' => DisponibilitaColloquio::with('docente')->withCount('prenotazioni')->whereIn('docente_id', $docenti->keys())->where('attiva', true)->where('data', '>', today()->format('Y-m-d'))->orderBy('data')->orderBy('inizio')->get(),
            'prenotazioni' => PrenotazioneColloquio::with('disponibilita.docente')->where('alunno_id', $alunno->id)->get()->sortByDesc('disponibilita.data'),
            'prenota' => $alunno->rappresentatoDa($request->user()),
        ];
    }

    public function prenota(Request $request, Alunno $alunno, DisponibilitaColloquio $disponibilita): Esito
    {
        $u = $request->user();
        $this->consenti($alunno->rappresentatoDa($u) && $alunno->classe);
        $ammessa = $this->colloqui($request, $alunno, $alunno->classe)['disponibilita']->contains('id', $disponibilita->id);
        $this->consenti($ammessa);
        $dati = $request->validate(['messaggio' => 'nullable|string|max:255']);
        DB::transaction(function () use ($disponibilita, $alunno, $u, $dati) {
            $bloccata = DisponibilitaColloquio::lockForUpdate()->find($disponibilita->id);
            if ($bloccata->prenotazioni()->where('alunno_id', $alunno->id)->exists()) {
                throw ValidationException::withMessages(['colloquio' => 'Colloquio già prenotato.']);
            }
            if ($bloccata->prenotazioni()->count() >= $bloccata->posti) {
                throw ValidationException::withMessages(['colloquio' => 'Posti esauriti.']);
            }
            $bloccata->prenotazioni()->create($dati + ['genitore_id' => $u->genitore?->id, 'alunno_id' => $alunno->id]);
        });

        $this->avvisaDocente($disponibilita, $alunno, 'Nuova prenotazione di un colloquio');

        return $this->fatto('Colloquio prenotato.');
    }

    private function avvisaDocente(DisponibilitaColloquio $d, Alunno $alunno, string $titolo): void
    {
        app(Notifiche::class)->invia([$d->docente?->user_id], 'colloquio', $titolo, "Famiglia di {$alunno->nominativo}, ".$d->data->format('d/m/Y').' alle '.substr($d->inizio, 0, 5), route('colloqui.index'));
    }

    public function disdici(Request $request, PrenotazioneColloquio $prenotazione): Esito
    {
        $this->consenti($prenotazione->di($request->user()));
        abort_unless($prenotazione->disponibilita->data->isFuture(), 422, 'Il colloquio non si può più disdire.');
        $prenotazione->delete();
        $this->avvisaDocente($prenotazione->disponibilita, $prenotazione->alunno, 'Colloquio disdetto dalla famiglia');

        return $this->fatto('Prenotazione annullata.');
    }
}
