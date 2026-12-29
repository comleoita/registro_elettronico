<?php

namespace App\Services\Lamp;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Docente;
use App\Models\Indirizzo;
use App\Services\Importazione\Analisi as Base;
use Illuminate\Validation\ValidationException;

/** Capisce che cosa contiene l'archivio e prepara le domande sulle corrispondenze non sicure. */
class Analisi extends Base
{
    /** Ordine e anno di corso: nei comprensivi di LAMPSchool le medie vanno dalla 6 alla 8. @return array{0: string, 1: int} */
    public static function ordine(int $livello, int $anno): array
    {
        return match (true) {
            $livello === 1 => ['primaria', $anno],
            $livello === 2 => ['primo_grado', $anno > 5 ? $anno - 5 : $anno],
            $livello === 3 => $anno > 5 ? ['primo_grado', $anno - 5] : ['primaria', $anno],
            default => ['secondo_grado', $anno],
        };
    }

    public function esegui(Archivio $a): array
    {
        $p = $a->parametri();
        $anno = (int) ($p['annoscol'] ?? 0);
        if ($anno < 2000 || $anno > 2100) {
            throw ValidationException::withMessages(['prefisso' => 'Nei parametri di LAMPSchool manca l\'anno scolastico.']);
        }
        $data = fn (string $k, string $altrimenti) => preg_match('/^20\d\d-\d\d-\d\d$/', $p[$k] ?? '') ? $p[$k] : $altrimenti;
        $livello = (int) ($p['livello_scuola'] ?? 4);
        $plesso = strtolower($p['plesso_specializzazione'] ?? '') === 'plesso';
        $n = (int) ($p['numeroperiodi'] ?? 2) === 3 ? 3 : 2;
        $nome = $anno.'/'.($anno + 1);
        $esiste = AnnoScolastico::with('periodi')->firstWhere('nome', $nome);
        $ultima = max(array_filter([$a->estremo('lezioni', 'datalezione'), $a->estremo('valutazioniintermedie', 'data'), $a->estremo('assenze', 'data'), $a->estremo('scrutini', 'datascrutinio')]) ?: [$data('datafinelezioni', ($anno + 1).'-06-10')]);
        $dati = [
            'anno' => $anno, 'livello' => $livello, 'plesso' => $plesso, 'periodi' => $n, 'inizio' => $data('datainiziolezioni', "$anno-09-10"), 'fine' => $data('datafinelezioni', ($anno + 1).'-06-10'),
            'fine_primo' => $data('fineprimo', ($anno + 1).'-01-31'), 'fine_secondo' => $data('finesecondo', ($anno + 1).'-03-31'), 'ultima' => min($ultima, today()->format('Y-m-d')),
            'scuola' => $p['nome_scuola'] ?? null, 'giudizi' => array_filter($p, fn ($k) => str_starts_with($k, 'giudcomp'), ARRAY_FILTER_USE_KEY),
            'conteggi' => array_map(fn ($t) => $a->conta($t), ['Classi' => 'classi', 'Studenti' => 'alunni', 'Docenti' => 'docenti', 'Ore di lezione' => 'lezioni', 'Voti' => 'valutazioniintermedie', 'Assenze' => 'assenze', 'Ritardi' => 'ritardi', 'Uscite anticipate' => 'usciteanticipate', 'Note' => 'notealunno', 'Scrutini' => 'scrutini']),
            // Con periodi diversi non si sa a quale assegnare gli scrutini.
            'scrutini' => ! $esiste || $esiste->periodi->count() === $n,
        ];

        return $dati + ['materie' => $this->materie($a), 'indirizzi' => $this->indirizzi($a, $livello, $plesso), 'esiti' => $this->esiti($a), 'docenti' => $this->docenti($a), 'alunni' => $this->alunni($a)];
    }

    /** @return array<string, array{nome: string, uguale: ?int, proposta: ?int}> */
    private function materie(Archivio $a): array
    {
        $nomi = [];
        foreach ($a->righe('materie') as $m) {
            if ((int) $m['idmateria'] > 0 && $m['denominazione']) {
                $nomi[$m['idmateria']] = $m['denominazione'];
            }
        }

        return $this->abbinaMaterie($nomi);
    }

    /** @return array<string, array{nome: string, ordine: string, classi: int, proposta: ?int}> */
    private function indirizzi(Archivio $a, int $livello, bool $plesso): array
    {
        $fuori = [];
        foreach ($a->righe('classi') as $c) {
            [$ordine] = self::ordine($livello, (int) $c['anno']);
            if ($ordine === 'primaria') {
                continue;
            }
            $nome = $plesso ? '' : (string) $c['specializzazione'];
            $k = $ordine.'|'.$nome;
            $fuori[$k] ??= ['nome' => $nome, 'ordine' => $ordine, 'classi' => 0, 'proposta' => $ordine === 'primo_grado'
                ? Indirizzo::where('codice', 'SM-30')->value('id')
                : ($nome === '' ? null : $this->simile(self::chiave($nome), Indirizzo::where('ordine', $ordine)->pluck('id', 'nome')->mapWithKeys(fn ($id, $n) => [self::chiave($n) => $id])->all(), 60))];
            $fuori[$k]['classi']++;
        }

        return $fuori;
    }

    /** @return array<string, array{nome: string, proposta: ?string}> */
    private function esiti(Archivio $a): array
    {
        $fuori = [];
        foreach ($a->righe('tipiesiti') as $e) {
            $nome = str_replace('|', ' ', (string) $e['descrizione']);
            $k = self::chiave($nome);
            $no = str_contains($k, 'non ');
            $fuori[$e['idtipoesito']] = ['nome' => $nome, 'proposta' => match (true) {
                (int) $e['passaggio'] === 2 || str_contains($k, 'sospes') => 'sospeso',
                str_contains($k, 'frequenza') || str_contains($k, 'assenze') => 'non_validato',
                str_contains($k, 'esame') || str_contains($k, 'licenziat') => $no ? 'non_ammesso_esame' : 'ammesso_esame',
                str_contains($k, 'ammess') || str_contains($k, 'promoss') => $no ? 'non_ammesso' : 'ammesso',
                default => null,
            }];
        }

        return $fuori;
    }

    /** Docenti con lo stesso nome di uno già presente: LAMPSchool non ha il loro codice fiscale. */
    private function docenti(Archivio $a): array
    {
        return $this->abbina((function () use ($a) {
            foreach ($a->righe('docenti') as $d) {
                yield $d['iddocente'] => $d;
            }
        })(), Docente::class);
    }

    private function alunni(Archivio $a): array
    {
        return $this->abbina((function () use ($a) {
            foreach ($a->righe('alunni') as $r) {
                yield $r['idalunno'] => $r;
            }
        })(), Alunno::class);
    }
}
