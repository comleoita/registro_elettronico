<?php

namespace App\Services;

use App\Http\Controllers\ScrutinioController;
use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\AttivitaSostegno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\EventoPresenza;
use App\Models\FormazioneLavoro;
use App\Models\Lezione;
use App\Models\Materia;
use App\Models\Nota;
use App\Models\PresenzaOra;
use App\Models\RegistroArchiviato;
use App\Models\Scrutinio;
use App\Models\Voto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Copia in PDF di registri, scrutini e pagelle di un anno scolastico, conservata cifrata. */
class ArchivioRegistri
{
    /**
     * Documenti previsti per l'anno: un registro per classe, uno per docente e materia, uno per alunno seguito,
     * tabellone e verbale di ogni scrutinio chiuso e una pagella per studente.
     *
     * @return Collection<string, array{chiave: string, tipo: string, titolo: string, classe_id: int, docente_id: ?int, alunno_id: ?int, dati: array<string, int|null>}>
     */
    public function previsti(AnnoScolastico $anno, ?Classe $classe = null): Collection
    {
        $classi = $classe ? collect([$classe])->keyBy('id') : $anno->classi()->with(['gruppi', 'indirizzoStudio'])->orderBy('ordine')->orderBy('anno')->orderBy('sezione')->get()->keyBy('id');
        $ids = $classi->keys();
        $perClasse = [];
        foreach ($classi as $c) {
            $perClasse[$c->id] = [$this->voce('classe', "classe:{$c->id}", "Registro della classe {$c->nome}", $c->id)];
        }
        // Chi ha firmato o messo voti ha un registro anche se non ha una cattedra, come i supplenti.
        $coppie = collect([Cattedra::whereIn('classe_id', $ids)->where('tipo', '!=', 'sostegno'), Lezione::whereIn('classe_id', $ids)->whereNotNull('materia_id')->where('tipo', '!=', 'sostegno'), Voto::whereIn('classe_id', $ids)])
            ->flatMap(fn ($q) => $q->toBase()->select('classe_id', 'docente_id', 'materia_id')->distinct()->get())->unique(fn ($x) => "$x->classe_id:$x->docente_id:$x->materia_id");
        $docenti = Docente::whereIn('id', $coppie->pluck('docente_id')->unique())->get()->keyBy('id');
        $materie = Materia::whereIn('id', $coppie->pluck('materia_id')->unique())->get()->keyBy('id');
        foreach ($coppie->sortBy(fn ($x) => $docenti[$x->docente_id]->nominativo) as $x) {
            if ($materie[$x->materia_id]->tipo !== 'sostegno') {
                $perClasse[$x->classe_id][] = $this->voce('docente', "docente:{$x->classe_id}:{$x->docente_id}:{$x->materia_id}", "Registro di {$docenti[$x->docente_id]->nominativo}, {$materie[$x->materia_id]->nome}, {$classi[$x->classe_id]->nome}", $x->classe_id, $x->docente_id, null, ['materia' => $x->materia_id]);
            }
        }
        // Solo le classi con ore di formazione scuola-lavoro registrate in quell'anno o prima.
        $conOre = FormazioneLavoro::where('nel_triennio', true)->join('iscrizioni', 'iscrizioni.alunno_id', '=', 'formazione_lavoro.alunno_id')->whereIn('iscrizioni.classe_id', $ids)->where('formazione_lavoro.dal', '<=', $anno->fine->format('Y-m-d'))->distinct()->pluck('iscrizioni.classe_id');
        foreach ($conOre as $id) {
            if (app(ScuolaLavoro::class)->nelTriennio($classi[$id])) {
                $perClasse[$id][] = $this->voce('fsl', "fsl:$id", "Formazione scuola-lavoro {$classi[$id]->nome}", $id);
            }
        }
        $scrutini = Scrutinio::with('periodo')->whereIn('classe_id', $ids)->where('stato', 'chiuso')->get();
        $chiuso = fn ($s) => collect([$s->chiuso_il, $s->integrativo_chiuso_il])->filter()->max();
        foreach ($scrutini as $s) {
            foreach (['tabellone' => 'Tabellone', 'verbale' => 'Verbale di scrutinio'] as $tipo => $nome) {
                $perClasse[$s->classe_id][] = $this->voce($tipo, "$tipo:{$s->id}", "$nome {$classi[$s->classe_id]->nome}, {$s->periodo->nome}", $s->classe_id, null, null, ['scrutinio' => $s->id]) + ['dal' => $chiuso($s)];
            }
        }
        // La pagella finale riporta anche i periodi precedenti; se lo scrutinio finale manca vale l'ultimo chiuso.
        $ultimi = $scrutini->sortBy(fn ($s) => $s->periodo->inizio)->keyBy('classe_id');
        $valutati = DB::table('scrutinio_esiti')->join('alunni', 'alunni.id', '=', 'alunno_id')->whereIn('scrutinio_id', $ultimi->pluck('id'))->orderBy('cognome')->orderBy('nome')->get(['scrutinio_id', 'alunno_id', 'cognome', 'nome'])->groupBy('scrutinio_id');
        foreach ($ultimi as $s) {
            foreach ($valutati[$s->id] ?? [] as $a) {
                $perClasse[$s->classe_id][] = $this->voce('pagella', "pagella:{$s->classe_id}:{$a->alunno_id}", "Pagella di {$a->cognome} {$a->nome}, {$classi[$s->classe_id]->nome}", $s->classe_id, null, $a->alunno_id, ['scrutinio' => $s->id]) + ['dal' => $chiuso($s)];
            }
        }
        foreach (AttivitaSostegno::with('alunno')->whereIn('classe_id', $ids)->select('classe_id', 'alunno_id')->distinct()->get() as $x) {
            $perClasse[$x->classe_id][] = $this->voce('sostegno', "sostegno:{$x->classe_id}:{$x->alunno_id}", "Registro di sostegno di {$x->alunno->nominativo}", $x->classe_id, null, $x->alunno_id);
        }

        return collect($perClasse)->flatten(1)->keyBy('chiave');
    }

    private function voce(string $tipo, string $chiave, string $titolo, int $classe, ?int $docente = null, ?int $alunno = null, array $dati = []): array
    {
        return ['chiave' => $chiave, 'tipo' => $tipo, 'titolo' => mb_strimwidth($titolo, 0, 200, '…'), 'classe_id' => $classe, 'docente_id' => $docente, 'alunno_id' => $alunno, 'dati' => $dati];
    }

    /** Documenti mai creati o superati, cioè precedenti alla fine dell'anno o all'ultima chiusura dello scrutinio. */
    public function mancanti(AnnoScolastico $anno, ?Classe $classe = null): Collection
    {
        $fatti = RegistroArchiviato::where('anno_scolastico_id', $anno->id)->when($classe, fn ($q) => $q->where('classe_id', $classe->id))->pluck('updated_at', 'chiave');
        // Un registro creato durante l'anno è solo una copia provvisoria: a lezioni finite va rifatto.
        $finito = today() > $anno->fine ? $anno->fine->copy()->endOfDay() : null;

        return $this->previsti($anno, $classe)->reject(fn ($v, $k) => isset($fatti[$k]) && ! ($v['dal'] ?? $finito)?->isAfter($fatti[$k]));
    }

    /** Crea il PDF e lo conserva; se c'era già, lo sostituisce solo quando quello nuovo è al sicuro. */
    public function crea(AnnoScolastico $anno, array $voce, ?int $autore = null): RegistroArchiviato
    {
        $pdf = $this->pdf($voce);
        $percorso = 'archivio/'.str_replace('/', '-', $anno->nome).'/'.Str::random(40);
        if (! Storage::put($percorso, Crypt::encryptString($pdf))) {
            throw new RuntimeException('Il documento non è stato salvato nell\'archivio.');
        }
        $vecchio = RegistroArchiviato::firstWhere('chiave', $voce['chiave']);
        try {
            $r = RegistroArchiviato::updateOrCreate(['chiave' => $voce['chiave']], ['anno_scolastico_id' => $anno->id, 'percorso' => $percorso, 'impronta' => hash('sha256', $pdf), 'dimensione' => strlen($pdf), 'autore_id' => $autore]
                + array_intersect_key($voce, array_flip(['tipo', 'titolo', 'classe_id', 'docente_id', 'alunno_id'])));
        } catch (\Throwable $e) {
            Storage::delete($percorso);
            throw $e;
        }
        if ($vecchio) {
            Storage::delete($vecchio->percorso);
        }

        return $r;
    }

    /** Crea i documenti mancanti per il tempo indicato: così la pagina avanza da sola senza bloccarsi. */
    public function avanza(AnnoScolastico $anno, int $secondi, ?int $autore = null, ?Classe $classe = null): int
    {
        $inizio = microtime(true);
        $mancanti = $this->mancanti($anno, $classe);
        $restano = $mancanti->count();
        foreach ($mancanti as $voce) {
            $this->crea($anno, $voce, $autore);
            $restano--;
            if (microtime(true) - $inizio >= $secondi) {
                break;
            }
        }

        return $restano;
    }

    /** Contenuto in chiaro, solo se è ancora quello archiviato. */
    public function leggi(RegistroArchiviato $r): string
    {
        $cifrato = Storage::get($r->percorso) ?? throw new RuntimeException("Il file dell'archivio n. {$r->id} non si trova.");
        $pdf = Crypt::decryptString($cifrato);
        if (! hash_equals($r->impronta, hash('sha256', $pdf))) {
            throw new RuntimeException("Il file dell'archivio n. {$r->id} non corrisponde alla sua impronta.");
        }

        return $pdf;
    }

    public static function nomeFile(RegistroArchiviato $r): string
    {
        return Str::slug($r->titolo).'.pdf';
    }

    /** @param  Collection<int, RegistroArchiviato>  $registri */
    public function zip(Collection $registri, string $destinazione): void
    {
        $zip = new ZipArchive;
        if ($zip->open($destinazione, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Non riesco a creare il file ZIP.');
        }
        $impronte = '';
        foreach ($registri as $r) {
            $nome = Str::slug(RegistroArchiviato::TIPI[$r->tipo])."/{$r->id}-".self::nomeFile($r);
            $zip->addFromString($nome, $this->leggi($r));
            $zip->setCompressionName($nome, ZipArchive::CM_STORE);
            $impronte .= "{$r->impronta}  $nome\n";
        }
        // Formato di sha256sum: chi riceve l'archivio può controllare i file senza il registro.
        $zip->addFromString('impronte-sha256.txt', $impronte);
        $zip->close();
    }

    private function pdf(array $voce): string
    {
        $classe = Classe::with(['annoScolastico', 'coordinatore', 'gruppi'])->findOrFail($voce['classe_id']);
        $scrutinio = isset($voce['dati']['scrutinio']) ? Scrutinio::with(['classe', 'periodo'])->findOrFail($voce['dati']['scrutinio']) : null;

        // Un atto già protocollato si archivia uguale: stesso file, stessa impronta e nessun secondo numero.
        if ($scrutinio && ($p = app(Protocollo::class)->trova($voce['tipo'] === 'verbale' ? 'verbale_scrutinio' : $voce['tipo'], $scrutinio, $voce['tipo'] === 'pagella' ? "alunno:{$voce['alunno_id']}" : '')) && ($d = $p->documenti->first())) {
            return $d->contenuto();
        }

        return match ($voce['tipo']) {
            'classe' => Pdf::loadView('pdf.registro-classe', $this->registroClasse($classe))->output(),
            'fsl' => app(ScuolaLavoro::class)->pdfClasse($classe)->output(),
            'docente' => Pdf::loadView('pdf.registro-docente', $this->registroDocente($classe, $voce['docente_id'], $voce['dati']['materia']))->output(),
            'tabellone' => app(ScrutinioController::class)->tabellone($scrutinio),
            'verbale' => app(ScrutinioController::class)->verbale($scrutinio),
            'pagella' => Pdf::loadView('pdf.pagella', app(Pagella::class)->dati($scrutinio, Alunno::whereKey($voce['alunno_id'])->get()))->output(),
            'sostegno' => Pdf::loadView('pdf.sostegno', ['alunno' => Alunno::findOrFail($voce['alunno_id']), 'classe' => $classe,
                'attivita' => AttivitaSostegno::with('docente')->where(['classe_id' => $classe->id, 'alunno_id' => $voce['alunno_id']])->orderBy('data')->orderBy('ora')->get()])->output(),
        };
    }

    private static function perGiorno(Collection $righe): Collection
    {
        return $righe->groupBy(fn ($x) => $x->data->format('Y-m-d'));
    }

    /** Registro di classe di un periodo, senza passare dall'archivio: solo gli studenti che chi stampa può vedere. */
    public function stampaClasse(Classe $classe, Carbon $dal, Carbon $al, Collection $visibili): string
    {
        return Pdf::loadView('pdf.registro-classe', $this->registroClasse($classe, $dal, $al, $visibili) + ['dal' => $dal, 'al' => $al])->output();
    }

    private function registroClasse(Classe $classe, ?Carbon $dal = null, ?Carbon $al = null, ?Collection $visibili = null): array
    {
        $fra = fn ($q) => $q->when($dal, fn ($x) => $x->whereBetween('data', [$dal->format('Y-m-d'), $al->format('Y-m-d')]));
        $suoi = fn ($q) => $fra($q)->when($visibili, fn ($x) => $x->whereIn('alunno_id', $visibili->pluck('id')));
        // Le firme di sostegno non compaiono: rivelerebbero che nella classe c'è chi è seguito.
        $lezioni = self::perGiorno($fra(Lezione::with(['materia', 'docente'])->where('classe_id', $classe->id)->where('tipo', '!=', 'sostegno'))->orderBy('data')->orderBy('ora')->get());
        $eventi = self::perGiorno($suoi(EventoPresenza::with('alunno')->where('classe_id', $classe->id))->get()->sortBy('alunno.nominativo'));
        $ore = self::perGiorno($suoi(PresenzaOra::with('alunno')->where('classe_id', $classe->id))->orderBy('ora')->get());
        $note = self::perGiorno($fra(Nota::with(['alunno', 'autore'])->where('classe_id', $classe->id)->whereNull('annullata_il'))->when($visibili, fn ($q) => $q->where(fn ($w) => $w->whereNull('alunno_id')->orWhereIn('alunno_id', $visibili->pluck('id'))))->get());
        $alunni = $visibili ?? $classe->alunni()->orderBy('cognome')->orderBy('nome')->get()->unique('id')->values();

        return ['classe' => $classe, 'giorni' => $lezioni->keys()->merge($eventi->keys())->merge($ore->keys())->merge($note->keys())->unique()->sort()->values(),
            'lezioni' => $lezioni, 'eventi' => $eventi, 'ore' => $ore, 'note' => $note, 'alunni' => $alunni, 'frequenza' => app(Frequenza::class)->riepilogo($classe, $alunni)];
    }

    private function registroDocente(Classe $classe, int $docente, int $materia): array
    {
        $dove = ['classe_id' => $classe->id, 'docente_id' => $docente, 'materia_id' => $materia];
        $voti = Voto::where($dove)->orderBy('data')->orderBy('id')->get()->each->setRelation('classe', $classe);
        $m = Materia::findOrFail($materia);
        $cattedre = Cattedra::with('materia')->where($dove)->get();
        $tutti = $classe->alunni()->orderBy('cognome')->orderBy('nome')->get()->unique('id')->values();
        // Chi insegna a un solo gruppo ha nel registro i propri alunni e chi ha comunque un voto suo.
        $alunni = $tutti->filter(fn ($a) => $voti->contains('alunno_id', $a->id) || $cattedre->isEmpty() || $cattedre->contains(fn ($c) => $c->riguarda($a, $classe)))->values();

        return ['classe' => $classe, 'docente' => Docente::findOrFail($docente), 'materia' => $m, 'alunni' => $alunni, 'voti' => $voti->groupBy('alunno_id'),
            'lezioni' => Lezione::where($dove)->orderBy('data')->orderBy('ora')->get(),
            'assenze' => app(Frequenza::class)->orePerMateria($classe, $materia, $classe->annoScolastico->inizio, $classe->annoScolastico->fine)];
    }
}
