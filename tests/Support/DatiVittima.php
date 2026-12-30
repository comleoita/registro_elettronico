<?php

namespace Tests\Support;

use App\Enums\Ruolo;
use App\Models as M;
use App\Services\ArchivioRiservato;
use App\Services\Competenze;
use App\Support\CodiceFiscale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Prepara la vittima delle prove di sicurezza: l'alunno 2, compagno di classe dell'alunno 1.
 * Ogni archivio riceve una sua riga con la parola SEGRETO: se arriva a chi attacca, un controllo manca.
 */
class DatiVittima
{
    public const SEGRETO = 'Zzsegreto';

    public M\Alunno $alunno;

    public M\User $studente;

    public M\User $genitore;

    /** Docente che insegna solo nella classe 3: non deve arrivare ai dati della classe 1. */
    public M\User $estraneo;

    /** @var array<string, Model> righe della vittima, per nome */
    public array $righe = [];

    public static function crea(): self
    {
        return Model::withoutEvents(fn () => (new self)->prepara());
    }

    private function prepara(): self
    {
        $this->alunno = M\Alunno::findOrFail(2);
        $this->studente = $this->alunno->user;
        $this->genitore = $this->alunno->genitori()->first()->user;
        $a = $this->alunno;
        $s = self::SEGRETO;
        $classe = $a->classe;
        $anno = anno_corrente();
        $preside = M\User::where('ruolo', 'dirigente')->first();
        $docente = $classe->cattedre()->with('docente')->first()->docente;
        $oggi = today()->format('Y-m-d');
        $this->docenteEstraneo($preside->password);
        M\Impostazione::scrivi('modulo_mensa', '1');
        M\Impostazione::scrivi('api_attive', '1');

        $r = &$this->righe;
        $r['nota'] = M\Nota::forceCreate(['classe_id' => $classe->id, 'alunno_id' => $a->id, 'autore_id' => $docente->user_id, 'data' => $oggi, 'tipo' => 'disciplinare', 'testo' => "$s nota"]);
        $r['osservazione'] = M\Osservazione::forceCreate(['classe_id' => $classe->id, 'alunno_id' => $a->id, 'autore_id' => $docente->user_id, 'data' => $oggi, 'testo' => "$s osservazione", 'visibile_famiglia' => true]);
        $r['sostegno'] = M\AttivitaSostegno::forceCreate(['alunno_id' => $a->id, 'classe_id' => $classe->id, 'docente_id' => $docente->id, 'data' => $oggi, 'testo' => "$s sostegno", 'visibile_famiglia' => true]);
        $r['appunto'] = M\AppuntoPersonale::forceCreate(['user_id' => $docente->user_id, 'classe_id' => $classe->id, 'alunno_id' => $a->id, 'data' => $oggi, 'testo' => "$s appunto"]);
        $r['assenza'] = M\EventoPresenza::forceCreate(['alunno_id' => $a->id, 'classe_id' => $classe->id, 'data' => $oggi, 'tipo' => 'assenza']);
        $r['voto'] = M\Voto::where('alunno_id', $a->id)->firstOrFail();

        $r['documento'] = $d = M\DocumentoAlunno::forceCreate(['alunno_id' => $a->id, 'tipo' => 'PDP', 'titolo' => "$s documento", 'visibile_famiglia' => true, 'riservato' => true, 'autore_id' => $preside->id]);
        $d->allegati()->forceCreate(['nome' => "$s.txt", 'percorso' => app(ArchivioRiservato::class)->salva(UploadedFile::fake()->createWithContent('a.txt', "$s contenuto")), 'mime' => 'text/plain', 'dimensione' => 9, 'cifrato' => true]);
        $r['certificato'] = M\Certificato::forceCreate(['registro' => 'studio', 'anno' => 2026, 'numero' => 900, 'tipo' => 'frequenza', 'titolo' => "$s certificato", 'intestatario' => $a->nominativo, 'alunno_id' => $a->id, 'testo' => "<p>$s</p>", 'uso' => 'privato', 'bollo' => 'esente', 'visibile' => true, 'emesso_il' => now(), 'emesso_da' => $preside->id]);
        $r['attestato'] = M\Attestato::forceCreate(['anno_scolastico_id' => $anno->id, 'numero' => 900, 'attivita_id' => M\Attivita::value('id'), 'alunno_id' => $a->id, 'testo' => "<p>$s</p>", 'ore' => 5, 'emesso_da' => $preside->id, 'emesso_il' => now()]);

        // Scrutinio pubblicato della classe: ogni famiglia apre solo la pagella del proprio figlio.
        $r['scrutinio'] = $x = M\Scrutinio::forceCreate(['classe_id' => $classe->id, 'periodo_id' => $anno->periodi[0]->id, 'stato' => 'chiuso', 'chiuso_il' => now(), 'pubblicato_il' => now()]);
        foreach ([1, $a->id] as $id) {
            M\ScrutinioEsito::forceCreate(['scrutinio_id' => $x->id, 'alunno_id' => $id, 'comportamento' => 9, 'giudizio' => $id === $a->id ? "$s giudizio" : 'Buono']);
            M\ScrutinioVoto::forceCreate(['scrutinio_id' => $x->id, 'alunno_id' => $id, 'materia_id' => $r['voto']->materia_id, 'proposto' => 5, 'definitivo' => 5, 'recupero' => 'autonomo', 'carenze' => $id === $a->id ? "$s carenze" : 'Lessico']);
        }
        $livelli = collect(Competenze::righe('obbligo'));
        $r['competenze'] = M\CertificazioneCompetenze::forceCreate(['scrutinio_id' => $x->id, 'alunno_id' => $a->id, 'modello' => 'obbligo', 'livelli' => $livelli->map(fn () => 'A')->all(), 'lingue' => $livelli->filter(fn ($x) => isset($x['lingua']))->map(fn () => 'Inglese')->all(), 'nota' => $s, 'da_rilasciare' => true]);
        $r['pagellina'] = M\Pagellina::forceCreate(['classe_id' => $classe->id, 'periodo_id' => $anno->periodi[0]->id, 'titolo' => 'Pagellina', 'al' => $oggi, 'pubblicata_il' => now(), 'autore_id' => $preside->id]);
        foreach ([1, $a->id] as $id) {
            M\PagellinaStudente::forceCreate(['pagellina_id' => $r['pagellina']->id, 'alunno_id' => $id, 'nota' => $id === $a->id ? "$s pagellina" : null, 'dati' => ['materie' => [], 'presenze' => []]]);
        }
        // La pagella archiviata si apre alle famiglie solo dopo lo scrutinio finale.
        M\Scrutinio::forceCreate(['classe_id' => $classe->id, 'periodo_id' => $anno->periodi[1]->id, 'stato' => 'chiuso', 'chiuso_il' => now(), 'pubblicato_il' => now()]);
        $pdf = "%PDF-1.4\n% $s\n%%EOF";
        Storage::put('registri/prova', Crypt::encryptString($pdf));
        $r['archivio'] = M\RegistroArchiviato::forceCreate(['chiave' => 'prova-vittima', 'anno_scolastico_id' => $anno->id, 'classe_id' => $classe->id, 'alunno_id' => $a->id, 'tipo' => 'pagella', 'titolo' => "$s archivio", 'percorso' => 'registri/prova', 'impronta' => hash('sha256', $pdf), 'dimensione' => strlen($pdf)]);

        $colloquio = M\DisponibilitaColloquio::where('data', '>', $oggi)->first() ?? M\DisponibilitaColloquio::first();
        $r['prenotazione'] = M\PrenotazioneColloquio::forceCreate(['disponibilita_id' => $colloquio->id, 'genitore_id' => $this->genitore->genitore->id, 'alunno_id' => $a->id, 'messaggio' => "$s colloquio"]);
        $r['richiesta'] = $q = M\Richiesta::forceCreate(['anno_scolastico_id' => $anno->id, 'modulo_id' => ($tipo = M\Modulo::firstWhere('codice', 'uscita') ?? M\Modulo::firstOrFail())->id, 'autore_id' => $this->genitore->id, 'alunno_id' => $a->id, 'classe_id' => $classe->id, 'titolo' => "$s richiesta", 'campi' => $tipo->campi, 'risposte' => ['motivo' => "$s risposta"], 'stato' => 'inviata']);
        $r['delega'] = M\DelegaRitiro::forceCreate(['alunno_id' => $a->id, 'nominativo' => "$s delegato", 'legame' => 'nonno', 'documento' => 'AA000', 'dal' => $oggi, 'al' => $anno->fine, 'stato' => 'attiva', 'chiesta_da' => $this->genitore->id]);
        $r['dieta'] = M\Mensa\Dieta::forceCreate(['alunno_id' => $a->id, 'tipo' => 'sanitaria', 'indicazione' => "$s dieta", 'stato' => 'approvata', 'nome_file' => 'c.pdf', 'percorso' => 'mensa/prova', 'mime' => 'application/pdf', 'dimensione' => strlen($pdf), 'sha256' => hash('sha256', $pdf), 'richiesta_da' => $this->genitore->id]);
        Storage::put('mensa/prova', Crypt::encryptString($pdf));
        $r['avviso'] = M\Avviso::forceCreate(['user_id' => $this->genitore->id, 'evento' => 'nota', 'titolo' => "$s avviso", 'url' => '/avvisi', 'lotto' => 'prova', 'created_at' => now()]);

        // Classe virtuale: compito con la consegna della vittima.
        $corso = M\Corsi\Corso::firstOrFail();
        $compito = M\Corsi\Elemento::where('corso_id', $corso->id)->where('tipo', 'compito')->firstOrFail();
        $r['consegna'] = $c = M\Corsi\Consegna::where(['elemento_id' => $compito->id, 'alunno_id' => $a->id])->first() ?? new M\Corsi\Consegna;
        $c->forceFill(['elemento_id' => $compito->id, 'alunno_id' => $a->id, 'stato' => 'consegnata', 'testo' => "<p>$s consegna</p>", 'consegnata_il' => now(), 'giudizio' => "$s giudizio"])->save();
        $quiz = M\Corsi\Elemento::where('corso_id', $corso->id)->where('tipo', 'quiz')->firstOrFail();
        $r['tentativo'] = M\Corsi\Tentativo::forceCreate(['elemento_id' => $quiz->id, 'alunno_id' => $a->id, 'numero' => 9, 'seme' => 1, 'iniziato_il' => now(), 'risposte' => ['x' => $s]]);

        // Scuola-lavoro ed Erasmus.
        $r['percorso'] = $p = M\Fsl\Percorso::forceCreate(['alunno_id' => $a->id, 'convenzione_id' => M\Fsl\Convenzione::value('id'), 'codice' => 'FSL-900', 'titolo' => "$s percorso", 'tutor_esterno' => 'Rossi', 'dal' => $oggi, 'al' => $anno->fine, 'ore_previste' => 30, 'patto' => "<p>$s patto</p>"]);
        $r['fsl_documento'] = M\Fsl\Documento::forceCreate(['soggetto_type' => $p->getMorphClass(), 'soggetto_id' => $p->id, 'tipo' => 'altro', 'nome' => "$s.pdf", 'mime' => 'application/pdf', 'dimensione' => strlen($pdf), 'percorso' => 'mensa/prova', 'sha256' => hash('sha256', $pdf)]);
        $bando = M\Erasmus\Avviso::forceCreate(['progetto_id' => M\Erasmus\Progetto::value('id'), 'destinatari' => 'alunni', 'classi' => [$classe->id], 'titolo' => 'Bando', 'testo' => '<p>Bando</p>', 'posti' => 2, 'criteri' => [], 'scade_il' => $anno->fine, 'pubblicato_il' => now()]);
        $r['candidatura'] = $k = M\Erasmus\Candidatura::forceCreate(['avviso_id' => $bando->id, 'alunno_id' => $a->id, 'codice' => 'K900', 'motivazione' => "$s motivazione", 'esigenze' => "$s esigenze", 'inviata_da' => $this->studente->id]);
        $r['erasmus_documento'] = M\Erasmus\Documento::forceCreate(['soggetto_type' => $k->getMorphClass(), 'soggetto_id' => $k->id, 'tipo' => 'altro', 'nome' => "$s.pdf", 'mime' => 'application/pdf', 'dimensione' => strlen($pdf), 'percorso' => 'mensa/prova', 'sha256' => hash('sha256', $pdf)]);

        // Un allegato per ogni oggetto che può averne.
        foreach (['richiesta' => $q, 'consegna' => $c, 'bozza_circolare' => $this->bozza($preside)] as $nome => $o) {
            Storage::put("allegati/prova-$nome", "$s allegato");
            $r["allegato_$nome"] = $o->allegati()->forceCreate(['nome' => "$s-$nome.txt", 'percorso' => "allegati/prova-$nome", 'mime' => 'text/plain', 'dimensione' => 18]);
        }

        return $this;
    }

    private function bozza(M\User $autore): M\Circolare
    {
        return $this->righe['circolare'] = M\Circolare::forceCreate(['anno_scolastico_id' => anno_corrente()->id, 'autore_id' => $autore->id, 'tipo' => 'circolare', 'titolo' => self::SEGRETO.' bozza', 'testo' => '<p>'.self::SEGRETO.'</p>']);
    }

    private function docenteEstraneo(string $hash): void
    {
        $cf = CodiceFiscale::calcola('Estraneo', 'Elio', 'M', '1980-01-01', 'Z700');
        $this->estraneo = M\User::forceCreate(['username' => 'elio.estraneo', 'cognome' => 'Estraneo', 'nome' => 'Elio', 'codice_fiscale' => $cf, 'ruolo' => Ruolo::Docente, 'password' => $hash, 'cambio_password' => false, 'attivo' => true]);
        $d = M\Docente::forceCreate(['cognome' => 'Estraneo', 'nome' => 'Elio', 'user_id' => $this->estraneo->id]);
        $modello = M\Cattedra::where('classe_id', 3)->first();
        $modello->replicate()->forceFill(['docente_id' => $d->id])->save();
    }
}
