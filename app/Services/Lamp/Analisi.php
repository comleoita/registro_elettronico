<?php

namespace App\Services\Lamp;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Docente;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Support\CodiceFiscale;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Capisce che cosa contiene l'archivio e prepara le domande sulle corrispondenze non sicure. */
class Analisi
{
    public static function chiave(?string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $s))));
    }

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
        $nostre = Materia::get();
        $perNome = $nostre->keyBy(fn ($m) => self::chiave($m->nome));
        $fuori = [];
        foreach ($a->righe('materie') as $m) {
            if ((int) $m['idmateria'] <= 0 || ! $m['denominazione']) {
                continue;
            }
            $k = self::chiave($m['denominazione']);
            $uguale = $perNome[$k] ?? match (true) {
                str_contains($k, 'religione') || $k === 'irc' => $nostre->firstWhere('tipo', 'irc'),
                str_contains($k, 'educazione civica') => $nostre->firstWhere('tipo', 'civica'),
                $k === 'sostegno' => $nostre->firstWhere('tipo', 'sostegno'),
                default => null,
            };
            $fuori[$m['idmateria']] = ['nome' => $m['denominazione'], 'uguale' => $uguale?->id, 'proposta' => $uguale?->id ?? $this->simile($k, $perNome->map->id->all(), 78)];
        }

        return $fuori;
    }

    /** Il nome più vicino, se la somiglianza supera la soglia. */
    private function simile(string $k, array $nomi, int $soglia): ?int
    {
        $migliore = null;
        foreach ($nomi as $nome => $id) {
            similar_text($k, (string) $nome, $punti);
            if ($punti >= $soglia) {
                [$soglia, $migliore] = [$punti, $id];
            }
        }

        return $migliore;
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
        $nostri = Docente::get()->groupBy(fn ($d) => self::chiave("{$d->cognome} {$d->nome}"));
        $fuori = [];
        foreach ($a->righe('docenti') as $d) {
            $k = self::chiave("{$d['cognome']} {$d['nome']}");
            if ($k === '' || ! isset($nostri[$k])) {
                continue;
            }
            $certi = $nostri[$k]->filter(fn ($x) => $d['datanascita'] && $x->data_nascita?->format('Y-m-d') === $d['datanascita']);
            $fuori[$d['iddocente']] = $this->persona($d, $certi->count() === 1 ? $certi->first() : null, $nostri[$k]);
        }

        return $fuori;
    }

    /** Studenti: il codice fiscale basta; senza, servono nome e data di nascita. Il resto si chiede. */
    private function alunni(Archivio $a): array
    {
        $nostri = Alunno::get(['id', 'cognome', 'nome', 'codice_fiscale', 'data_nascita']);
        $perCf = $nostri->whereNotNull('codice_fiscale')->keyBy(fn ($x) => strtoupper($x->codice_fiscale));
        $perNome = $nostri->groupBy(fn ($x) => self::chiave("{$x->cognome} {$x->nome}"));
        $fuori = [];
        foreach ($a->righe('alunni') as $r) {
            $cf = strtoupper((string) $r['codfiscale']);
            $cf = CodiceFiscale::valido($cf) ? $cf : '';
            $k = self::chiave("{$r['cognome']} {$r['nome']}");
            if ($cf !== '' && isset($perCf[$cf])) {
                $fuori[$r['idalunno']] = $this->persona($r, $perCf[$cf], collect());

                continue;
            }
            // Un codice fiscale diverso indica un'altra persona, anche se il nome è lo stesso.
            $omonimi = collect($perNome[$k] ?? [])->filter(fn ($x) => $cf === '' || ! $x->codice_fiscale);
            if ($k !== '' && $omonimi->isNotEmpty()) {
                $certi = $omonimi->filter(fn ($x) => $r['datanascita'] && $x->data_nascita?->format('Y-m-d') === $r['datanascita']);
                $fuori[$r['idalunno']] = $this->persona($r, $certi->count() === 1 ? $certi->first() : null, $omonimi);
            }
        }

        return $fuori;
    }

    private function persona(array $r, $uguale, $possibili): array
    {
        return ['nome' => "{$r['cognome']} {$r['nome']}", 'nascita' => $r['datanascita'], 'uguale' => $uguale?->id, 'possibili' => $uguale ? [] : $possibili->mapWithKeys(fn ($x) => [$x->id => $x->nominativo.($x->data_nascita ? ', '.$x->data_nascita->format('d/m/Y') : '')])->all()];
    }
}
