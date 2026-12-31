<?php

namespace App\Models\Concerns;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Incarico;
use App\Models\Lezione;
use App\Models\Materia;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\SupplenzaOraria;
use App\Models\Voto;
use App\Services\ScuolaLavoro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Regole di accesso del registro, tutte in un solo punto.
 *
 * Il coordinatore non è un ruolo dell'utente: lo è il docente indicato sulla classe.
 * Un supplente "lungo" eredita la cattedra del titolare solo nelle date della sostituzione;
 * chi copre una singola ora accede alla classe solo in quella giornata.
 */
trait HaPermessi
{
    public function dirigente(): bool
    {
        return $this->ruolo === Ruolo::Dirigente;
    }

    public function dirigenza(): bool
    {
        return in_array($this->ruolo, [Ruolo::Dirigente, Ruolo::Vicedirigente], true);
    }

    /** Personale amministrativo, compreso il DSGA che lo dirige. */
    public function segreteria(): bool
    {
        return in_array($this->ruolo, Ruolo::UFFICIO, true);
    }

    /** Direttore dei servizi generali e amministrativi. */
    public function dsga(): bool
    {
        return $this->ruolo === Ruolo::Dsga;
    }

    /** Scadenze e pagina di lavoro del DSGA: lui, chi lo sostituisce e il dirigente. */
    public function gestisceUfficioDsga(): bool
    {
        return $this->dirigente() || $this->dsga() || once(fn () => ($this->segreteria() || $this->ata()) && Incarico::attivi()->where('tipo', 'sostituto_consegnatario')->where('user_id', $this->id)->exists());
    }

    public function vedeUfficioDsga(): bool
    {
        return $this->dirigenza() || $this->gestisceUfficioDsga();
    }

    /** Collaboratore scolastico o assistente tecnico: apre solo le pagine elencate in ControllaUtente. */
    public function ata(): bool
    {
        return $this->ruolo === Ruolo::Ata;
    }

    /** Dirigenza o segreteria: gestione di anagrafiche, classi, cattedre e supplenze. */
    public function gestione(): bool
    {
        return $this->dirigenza() || $this->segreteria();
    }

    /** Foglio delle sostituzioni del giorno: la dirigenza sempre, docenti e studenti se è stato deciso nelle impostazioni. */
    public function vedeSostituzioni(): bool
    {
        return modulo('sostituzioni') && ($this->dirigenza()
            || ($this->insegnante() && impostazione('sostituzioni_docenti', '0') === '1')
            || ($this->alunno && impostazione('sostituzioni_studenti', '0') === '1'));
    }

    /** Lavora nelle classi virtuali: i docenti nei loro corsi, dirigente e vicedirigenti in tutti. */
    public function conduceCorsi(): bool
    {
        return $this->insegnante() || $this->dirigenza();
    }

    /** Vero per i docenti e per i vicedirigenti che hanno anche una scheda docente in servizio. */
    public function insegnante(): bool
    {
        return once(fn () => in_array($this->ruolo, [Ruolo::Docente, Ruolo::Vicedirigente], true) && (bool) $this->docente?->inServizio());
    }

    public function personale(): bool
    {
        return $this->gestione() || $this->ruolo === Ruolo::Docente;
    }

    public function famiglia(): bool
    {
        return in_array($this->ruolo, [Ruolo::Studente, Ruolo::Genitore], true);
    }

    /** Cattedre proprie o ereditate per supplenza, valide nella data indicata, più l'educazione civica delle classi in cui si insegna. */
    public function cattedreAttive(mixed $data = null): Collection
    {
        $g = Carbon::parse($data ?? today())->format('Y-m-d');

        return once(function () use ($g) {
            if (! $this->insegnante()) {
                return collect();
            }

            $proprie = Cattedra::with(['classe', 'materia'])
                ->whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', anno_corrente()?->id))
                ->where(fn ($q) => $q
                    ->where(fn ($w) => $w->where('docente_id', $this->docente->id)->valideIl($g))
                    ->orWhereHas('sostituzioni', fn ($s) => $s->where('supplente_id', $this->docente->id)->valideIl($g)))
                ->get();
            $senza = $proprie->pluck('classe_id')->unique()->diff($proprie->filter->civica()->pluck('classe_id'));
            $civiche = $senza->isEmpty() ? collect() : Cattedra::with(['classe', 'materia'])->whereIn('classe_id', $senza)->whereRelation('materia', 'tipo', 'civica')->orderBy('ore_settimanali')->orderBy('id')->get()->unique('classe_id');

            // L'educazione civica sta in fondo alla classe: la materia propria resta la prima scelta.
            return $proprie->concat($civiche)
                ->sortBy(fn ($c) => $c->classe->ordine.$c->classe->anno.$c->classe->sezione.($c->civica() ? '1' : '0').$c->materia->nome)->values();
        });
    }

    public function insegnaIn(Classe $classe, mixed $data = null): bool
    {
        return $this->cattedreAttive($data)->contains('classe_id', $classe->id);
    }

    public function insegnaMateria(Classe $classe, int|string|null $materiaId, mixed $data = null, ?Alunno $alunno = null): bool
    {
        return $materiaId !== null && $this->cattedreAttive($data)
            ->contains(fn ($c) => $c->classe_id === $classe->id && $c->materia_id === (int) $materiaId && (! $alunno || ($c->civica() ? $this->alunniVisibili($classe)->contains('id', $alunno->id) : $c->riguarda($alunno, $classe))));
    }

    /** Vero se il docente propone il voto di scrutinio: per l'educazione civica solo il coordinatore di classe, o chi lo supplisce. */
    public function propone(Cattedra $c): bool
    {
        if (! $c->materia->conVoto() || ! $this->cattedreAttive()->contains('id', $c->id)) {
            return false;
        }

        return ! $c->civica() || (in_array($c->classe->coordinatore_id, [null, $c->docente_id], true)
            && ($c->docente_id === $this->docente->id || $c->sostituzioni()->valideIl()->where('supplente_id', $this->docente->id)->exists()));
    }

    public function proponeMateria(Classe $classe, int $materiaId, ?Alunno $alunno = null): bool
    {
        return $this->insegnaMateria($classe, $materiaId, null, $alunno)
            && $this->cattedreAttive()->contains(fn ($c) => $c->classe_id === $classe->id && $c->materia_id === $materiaId && $this->propone($c));
    }

    /** Gruppo a cui il docente fa educazione civica: il suo, se in quella classe insegna a uno solo; altrimenti tutta la classe. */
    public function gruppoCivica(Classe $classe): ?int
    {
        $gruppi = $this->cattedreAttive()->where('classe_id', $classe->id)->reject->civica()->pluck('gruppo_id')->unique();

        return $gruppi->count() === 1 ? $gruppi->first() : null;
    }

    /** Alunni della classe che servono all'utente: chi insegna solo a un gruppo, o solo religione, vede i suoi. */
    public function alunniVisibili(Classe $classe, mixed $data = null): Collection
    {
        $alunni = $classe->alunniIl($data);
        $coperte = $this->coperte($classe, $data ?? today());
        // Chi copre l'ora di un solo gruppo vede quegli alunni, oltre a quelli a cui insegna.
        $cattedre = $this->cattedreAttive()->where('classe_id', $classe->id)->reject->civica()->concat($coperte->filter());
        if ($this->gestione() || $this->coordina($classe) || $cattedre->isEmpty() || $coperte->contains(null) || $cattedre->contains(fn ($c) => $c->interaClasse())) {
            return $alunni;
        }

        return $alunni->filter(fn ($a) => $cattedre->contains(fn ($c) => $c->riguarda($a, $classe)))->values();
    }

    /** Cattedre dei colleghi coperte nella giornata; null se la copertura riguarda tutta la classe. */
    private function coperte(Classe $classe, mixed $data): Collection
    {
        $dove = ['classe_id' => $classe->id, 'data' => Carbon::parse($data)->format('Y-m-d')];
        $supplenze = SupplenzaOraria::with('cattedra')->where($dove + ['supplente_id' => $this->docente?->id])->get()->toBase()->map(fn ($s) => $s->cattedra);

        return $supplenze->isEmpty() && Lezione::where($dove + ['docente_id' => $this->docente?->id, 'tipo' => 'sostituzione'])->exists() ? collect([null]) : $supplenze;
    }

    /** Cattedre di sostegno attive. */
    public function cattedreSostegno(): Collection
    {
        return $this->cattedreAttive()->filter(fn ($c) => $c->sostegno())->values();
    }

    /** Diario del sostegno: docenti dell'alunno, coordinatore e dirigenza. La segreteria e chi copre un'ora non lo vedono. */
    public function vedeSostegno(Alunno $alunno): bool
    {
        return $this->dirigenza() || ($this->insegnante() && $this->vedeAlunno($alunno));
    }

    public function coordina(Classe $classe): bool
    {
        return $this->insegnante() && $classe->coordinatore_id === $this->docente->id;
    }

    /** Classi coordinate nell'anno corrente. */
    public function classiCoordinate(): Collection
    {
        return $this->insegnante() ? Classe::correnti()->where('coordinatore_id', $this->docente->id)->get() : collect();
    }

    public function supplenteOrario(Classe $classe, mixed $data): bool
    {
        if (! $this->insegnante()) {
            return false;
        }
        $g = Carbon::parse($data)->format('Y-m-d');

        return SupplenzaOraria::where(['supplente_id' => $this->docente->id, 'classe_id' => $classe->id, 'data' => $g])->exists()
            || Lezione::where(['docente_id' => $this->docente->id, 'classe_id' => $classe->id, 'data' => $g])->exists();
    }

    /** Lettura del registro di classe del giorno. */
    public function vedeRegistro(Classe $classe, mixed $data = null): bool
    {
        return $this->gestione() || $this->insegnaIn($classe) || $this->coordina($classe) || $this->supplenteOrario($classe, $data ?? today());
    }

    /** Appello, note e giustificazioni. */
    public function scriveRegistro(Classe $classe, mixed $data): bool
    {
        return $this->dirigenza() || $this->insegnaIn($classe) || $this->coordina($classe) || $this->supplenteOrario($classe, $data);
    }

    /** Presenza nella singola ora: chi ha firmato quell'ora, il coordinatore e la dirigenza. */
    public function cambiaPresenzaOra(Classe $classe, Collection $lezioni): bool
    {
        return $lezioni->isNotEmpty() && ($this->dirigenza() || $this->coordina($classe) || ($this->insegnante() && $lezioni->contains('docente_id', $this->docente->id)));
    }

    /** Firma: nelle proprie classi, per supplenza assegnata o, se la scuola lo consente, in sostituzione libera. */
    public function puoFirmareOre(Classe $classe, mixed $data): bool
    {
        return $this->insegnante() && ($this->insegnaIn($classe) || $this->supplenteOrario($classe, $data) || impostazione('firma_sostituzione_libera', '1') === '1');
    }

    public function vedeVotiClasse(Classe $classe): bool
    {
        return $this->dirigenza() || $this->coordina($classe);
    }

    /** Il docente corregge i voti della sua materia entro il termine; il dirigente sempre. */
    public function modificaVoto(Voto $voto): bool
    {
        return $this->dirigente() || ($this->mioVoto($voto) && $voto->neiTermini());
    }

    /** Voto della propria materia. In educazione civica, dove insegnano tutti, ognuno corregge solo i voti che ha messo. */
    public function mioVoto(Voto $voto): bool
    {
        return $this->insegnaMateria($voto->classe, $voto->materia_id, null, $voto->alunno)
            && (Materia::tipoDi($voto->materia_id) !== 'civica' || $voto->docente_id === $this->docente->id);
    }

    public function vedeAlunno(Alunno $alunno): bool
    {
        if ($this->gestione()) {
            return true;
        }
        if ($this->famiglia()) {
            return $this->alunniSeguiti()->contains('id', $alunno->id);
        }

        $classe = $alunno->classe;

        return $classe !== null && ($this->coordina($classe)
            || $this->cattedreAttive()->contains(fn ($c) => $c->classe_id === $classe->id && ! $c->civica() && $c->riguarda($alunno, $classe)));
    }

    /** Per lo studente sé stesso, per il genitore i figli associati. */
    public function alunniSeguiti(): Collection
    {
        return once(fn () => match ($this->ruolo) {
            Ruolo::Studente => collect([$this->alunno])->filter(),
            Ruolo::Genitore => $this->genitore?->alunni()->orderBy('nome')->get() ?? collect(),
            default => collect(),
        });
    }

    /** Calendario e convocazioni di tutte le riunioni: gestione o docente incaricato. */
    public function gestisceRiunioni(): bool
    {
        return $this->gestione() || once(fn () => $this->insegnante() && Incarico::attivi()->where('tipo', 'responsabile_riunioni')->where('user_id', $this->id)->exists());
    }

    /** Docente incaricato dei PEI, dei PDP e degli altri documenti riservati: vede i fascicoli, non i voti né il resto. */
    public function responsabileBes(): bool
    {
        return once(fn () => $this->insegnante() && Incarico::attivi()->where('tipo', 'responsabile_bes')->where('user_id', $this->id)->exists());
    }

    /** Referente della formazione scuola-lavoro per tutta la scuola. */
    public function referenteFsl(): bool
    {
        return once(fn () => $this->insegnante() && Incarico::attivi()->where('tipo', 'fsl_istituto')->where('user_id', $this->id)->exists());
    }

    /** Formazione scuola-lavoro di tutte le classi: dirigenza e referenti di istituto. */
    public function gestisceFsl(): bool
    {
        return modulo('fsl') && ($this->dirigenza() || $this->referenteFsl());
    }

    /** Classi dell'anno in corso di cui è referente per la formazione scuola-lavoro. */
    private function classiReferenteFsl(): Collection
    {
        return once(fn () => $this->insegnante() ? Incarico::attivi()->where('tipo', 'fsl_classe')->where('user_id', $this->id)->pluck('classe_id') : collect());
    }

    /** Ore di formazione scuola-lavoro di una classe: coordinatore e referenti di quella classe, referenti di istituto e dirigenza. */
    public function gestisceFslClasse(Classe $classe): bool
    {
        return $this->gestisceFsl() || (modulo('fsl') && $classe->anno_scolastico_id === anno_corrente()?->id && ($this->coordina($classe) || $this->classiReferenteFsl()->contains($classe->id)));
    }

    public function gestisceFslAlunno(Alunno $alunno): bool
    {
        return $this->gestisceFsl() || ($this->insegnante() && $alunno->classe !== null && $this->gestisceFslClasse($alunno->classe));
    }

    /** Classi del triennio di cui segue la formazione scuola-lavoro. */
    public function classiFsl(): Collection
    {
        return once(function () {
            if (! modulo('fsl') || (! $this->gestisceFsl() && ! $this->insegnante())) {
                return collect();
            }

            return app(ScuolaLavoro::class)->classi($this->gestisceFsl() ? null : fn ($q) => $q->where(fn ($w) => $w->where('coordinatore_id', $this->docente->id)->orWhereIn('id', $this->classiReferenteFsl())));
        });
    }

    /** Strutture e convenzioni: anche la segreteria, che conserva gli originali. */
    public function gestisceConvenzioni(): bool
    {
        return modulo('fsl') && ($this->gestisceFsl() || $this->segreteria());
    }

    /** Ore di uno studente in sola lettura: segreteria, studente e genitori. */
    public function vedeFsl(Alunno $alunno): bool
    {
        return modulo('fsl') && ($this->gestione() || $this->gestisceFslAlunno($alunno) || ($this->famiglia() && $this->alunniSeguiti()->contains('id', $alunno->id)));
    }

    /** Permesso "Web": cura tutto il sito della scuola. Dirigente e vicedirigenti lo hanno di diritto. */
    public function gestisceSito(): bool
    {
        return modulo('sito') && ($this->dirigenza() || once(fn () => $this->personale() && Incarico::attivi()->where('tipo', 'web')->where('user_id', $this->id)->exists()));
    }

    /** Permesso "Erasmus": uno o più referenti nominati dal dirigente gestiscono tutti i progetti. La dirigenza lo ha di diritto. */
    public function gestisceErasmus(): bool
    {
        return modulo('erasmus') && ($this->dirigenza() || once(fn () => $this->personale() && Incarico::attivi()->where('tipo', 'erasmus')->where('user_id', $this->id)->exists()));
    }

    /** Vede tutti i progetti; la segreteria ne cura conti, scadenze e documenti. */
    public function vedeErasmus(): bool
    {
        return $this->gestisceErasmus() || (modulo('erasmus') && $this->segreteria());
    }

    /** Permesso "Protocollo": registra i documenti e cura l'archivio. Dirigenza e segreteria lo hanno di diritto. */
    public function gestisceProtocollo(): bool
    {
        return modulo('protocollo') && ($this->gestione() || once(fn () => $this->personale() && Incarico::attivi()->where('tipo', 'protocollo')->where('user_id', $this->id)->exists()));
    }

    /** Richieste di accesso ai documenti: dirigenza, DSGA, segreteria e chi ha il permesso Protocollo, anche a modulo spento. Decide la dirigenza. */
    public function gestisceAccessoAtti(): bool
    {
        return $this->gestione() || once(fn () => $this->personale() && Incarico::attivi()->where('tipo', 'protocollo')->where('user_id', $this->id)->exists());
    }

    /** Scioperi: risposte e adesioni le vede solo il dirigente e chi ha ricevuto da lui l'incarico. */
    public function gestisceScioperi(): bool
    {
        return modulo('scioperi') && ($this->dirigente() || once(fn () => $this->personale() && Incarico::attivi()->where('tipo', 'scioperi')->where('user_id', $this->id)->exists()));
    }

    /** Mensa: menu e presenze per chi lavora a scuola, iscrizione e diete dei figli per le famiglie. */
    public function usaMensa(): bool
    {
        return modulo('mensa') && ($this->personale() || $this->ata() || $this->famiglia());
    }

    /** Permesso "Mensa": iscritti, diete, cucina e conteggi. Dirigenza e segreteria lo hanno di diritto. */
    public function gestisceMensa(): bool
    {
        return modulo('mensa') && ($this->gestione() || once(fn () => ($this->personale() || $this->ata()) && Incarico::attivi()->where('tipo', 'mensa')->where('user_id', $this->id)->exists()));
    }

    /** Presenze a pasto di una classe: i suoi docenti e chi gestisce la mensa. */
    public function vedeMensaClasse(Classe $classe, mixed $data = null): bool
    {
        return $this->gestisceMensa() || (modulo('mensa') && $this->insegnante() && ($this->insegnaIn($classe) || $this->coordina($classe) || $this->supplenteOrario($classe, $data ?? today())));
    }

    /** Giorni e pasti di un alunno: chi gestisce, lo studente e i suoi genitori. */
    public function vedeMensa(Alunno $alunno): bool
    {
        return $this->gestisceMensa() || (modulo('mensa') && $this->famiglia() && $this->alunniSeguiti()->contains('id', $alunno->id));
    }

    /**
     * Disdette, richieste di dieta, motivo e certificato: chi gestisce e chi rappresenta l'alunno.
     * I genitori di uno studente maggiorenne continuano a leggere; lo studente minorenne non legge il motivo.
     */
    public function agisceMensa(Alunno $alunno): bool
    {
        return $this->gestisceMensa() || (modulo('mensa') && (bool) $alunno->rappresentatoDa($this));
    }

    public function leggeDieteMensa(Alunno $alunno): bool
    {
        return $this->agisceMensa($alunno) || (modulo('mensa') && $this->ruolo === Ruolo::Genitore && $this->alunniSeguiti()->contains('id', $alunno->id));
    }

    /** Magazzino: chi lavora a scuola chiede materiale e vede i beni affidati a sé. Studenti e famiglie mai. */
    public function usaMagazzino(): bool
    {
        return modulo('magazzino') && ($this->personale() || $this->ata());
    }

    /** Permesso "Magazzino": materiale, richieste, beni e affidamenti. Dirigenza e segreteria lo hanno di diritto. */
    public function gestisceMagazzino(): bool
    {
        return $this->usaMagazzino() && ($this->gestione() || $this->tieneInventario() || once(fn () => Incarico::attivi()->where('tipo', 'magazzino')->where('user_id', $this->id)->exists()));
    }

    /** Scrive negli inventari: il DSGA o il suo sostituto. La norma vieta altre deleghe (art. 30, c. 4, D.I. 129/2018); il dirigente può sempre intervenire. */
    public function tieneInventario(): bool
    {
        return $this->usaMagazzino() && $this->gestisceUfficioDsga();
    }

    /** Plessi di cui è sub-consegnatario. @return list<string> */
    public function plessiConsegnati(): array
    {
        return once(fn () => $this->usaMagazzino() ? Incarico::attivi()->where('tipo', 'sub_consegnatario')->where('user_id', $this->id)->whereNotNull('sede')->pluck('sede')->all() : []);
    }

    /** Legge tutti gli inventari: chi li tiene, dirigenza e segreteria. */
    public function vedeInventario(): bool
    {
        return $this->tieneInventario() || ($this->usaMagazzino() && $this->gestione());
    }

    /** Pagine del sito affidate a chi non ha il permesso "Web". */
    public function pagineAssegnate(): Collection
    {
        return once(fn () => modulo('sito') && $this->personale() ? DB::table('sito_assegnazioni')->where('user_id', $this->id)->pluck('contenuto_id') : collect());
    }

    /**
     * Minisiti affidati: id => ruolo. Vale solo per chi lavora o studia ancora qui: un'utenza disattivata
     * o uno studente ritirato perdono subito l'accesso, anche se l'incarico non è stato tolto.
     */
    public function minisitiAffidati(): Collection
    {
        return once(function () {
            $studente = $this->ruolo === Ruolo::Studente && ($i = $this->alunno?->iscrizioneCorrente) && ($i->al === null || $i->al >= today());

            return modulo('sito') && $this->attivo && ($this->personale() || $studente) ? DB::table('minisito_persone')->join('minisiti', 'minisiti.id', 'minisito_id')->whereNull('deleted_at')->where('user_id', $this->id)->pluck('ruolo', 'minisito_id') : collect();
        });
    }

    public function insegnaAllAlunno(Alunno $alunno): bool
    {
        return $alunno->classe !== null && ($this->insegnaIn($alunno->classe) || $this->coordina($alunno->classe));
    }

    /** Modifica ed elimina i documenti del fascicolo, anche di altri. */
    public function gestisceFascicolo(Alunno $alunno): bool
    {
        return $this->dirigenza() || $this->responsabileBes() || ($alunno->classe !== null && $this->coordina($alunno->classe));
    }

    /** La segreteria può depositare un documento ricevuto, ma non rilegge quelli riservati. */
    public function caricaNelFascicolo(Alunno $alunno): bool
    {
        return $this->gestisceFascicolo($alunno) || $this->segreteria();
    }

    /** Docenti assenti che questa persona sostituisce nello scrutinio. */
    public function rappresentati(Scrutinio $s): Collection
    {
        return ! $this->insegnante() ? collect() : once(fn () => $s->presenze()->with('docente.user')->where(['presente' => false, 'sostituito_da_id' => $this->docente->id])->get()->pluck('docente'));
    }

    /** Propone il voto chi insegna la materia oppure chi sostituisce quel docente nella seduta. */
    public function proponeInScrutinio(Scrutinio $s, int $materiaId, ?Alunno $alunno = null): bool
    {
        return $this->proponeMateria($s->classe, $materiaId, $alunno)
            || $this->rappresentati($s)->contains(fn ($d) => $d->user?->proponeMateria($s->classe, $materiaId, $alunno));
    }

    public function vedeScrutinio(Scrutinio $s): bool
    {
        return $this->gestione() || $this->coordina($s->classe) || $this->insegnaIn($s->classe) || $this->rappresentati($s)->isNotEmpty();
    }

    public function gestisceScrutinio(Scrutinio $s): bool
    {
        return $this->dirigenza() || $this->coordina($s->classe)
            || ($this->insegnante() && $s->classe->segretario_id === $this->docente->id)
            // Chi presiede o verbalizza la riunione convocata per lo scrutinio, per esempio il delegato del dirigente.
            || ($this->insegnante() && Riunione::where(['classe_id' => $s->classe_id, 'periodo_id' => $s->periodo_id])->whereNotIn('stato', ['calendarizzata', 'annullata'])
                ->whereHas('partecipanti', fn ($q) => $q->where('user_id', $this->id)->whereIn('ruolo', ['presidente', 'segretario']))->exists());
    }
}
