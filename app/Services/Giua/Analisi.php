<?php

namespace App\Services\Giua;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Docente;
use App\Models\Indirizzo;
use App\Services\Importazione\Analisi as Base;
use Illuminate\Validation\ValidationException;

/** Capisce che cosa contiene l'archivio di giua@school e prepara le domande sulle corrispondenze non sicure. */
class Analisi extends Base
{
    public function esegui(Archivio $a): array
    {
        $c = $a->configurazione();
        if (! preg_match('/^(20\d\d)\s*\/\s*20\d\d$/', $c['anno_scolastico'] ?? '', $m)) {
            throw ValidationException::withMessages(['prefisso' => 'Nella configurazione di giua@school manca l\'anno scolastico.']);
        }
        $anno = (int) $m[1];
        $data = fn (string $k, string $altrimenti) => preg_match('/^20\d\d-\d\d-\d\d$/', $c[$k] ?? '') ? $c[$k] : $altrimenti;
        $n = trim((string) ($c['periodo3_nome'] ?? '')) !== '' ? 3 : 2;
        $esiste = AnnoScolastico::with('periodi')->firstWhere('nome', $anno.'/'.($anno + 1));
        $ultima = max(array_filter([$a->estremo('lezione', 'data'), $a->estremo('assenza', 'data'), $a->estremo('scrutinio', 'data')]) ?: [$data('anno_fine', ($anno + 1).'-06-10')]);
        $nomi = [];
        foreach (range(1, $n) as $k) {
            $nomi[] = mb_substr(trim((string) ($c["periodo{$k}_nome"] ?? '')), 0, 60) ?: null;
        }
        $materie = [];
        foreach ($a->righe('materia', 'cast(ordinamento as integer), nome', "tipo = 'N'") as $r) {
            if ($r['nome']) {
                $materie[$r['id']] = $r['nome'];
            }
        }
        $scuola = iterator_to_array($a->righe('istituto'), false)[0]['nome'] ?? null;

        return [
            'anno' => $anno, 'periodi' => $n, 'inizio' => $data('anno_inizio', "$anno-09-10"), 'fine' => $data('anno_fine', ($anno + 1).'-06-10'),
            'fine_primo' => $data('periodo1_fine', ($anno + 1).'-01-31'), 'fine_secondo' => $data('periodo2_fine', ($anno + 1).'-03-31'), 'ultima' => min($ultima, today()->format('Y-m-d')),
            'nomi_periodi' => in_array(null, $nomi, true) ? null : $nomi, 'scuola' => $scuola,
            'conteggi' => [
                'Sedi' => $a->conta('sede'), 'Classi e gruppi' => $a->conta('classe'), 'Studenti' => $a->conta('utente', "ruolo = 'ALU'"), 'Docenti' => $a->conta('utente', "ruolo in ('DOC', 'STA')"), 'Genitori' => $a->conta('utente', "ruolo = 'GEN'"),
                'Ore di lezione' => $a->conta('lezione'), 'Voti' => $a->conta('valutazione'), 'Assenze' => $a->conta('assenza'), 'Ritardi' => $a->conta('entrata'), 'Uscite anticipate' => $a->conta('uscita'), 'Note' => $a->conta('nota'), 'Scrutini' => $a->conta('scrutinio', "stato <> 'N'"),
            ],
            // Con periodi diversi non si sa a quale assegnare gli scrutini.
            'scrutini' => ! $esiste || $esiste->periodi->count() === $n,
            'materie' => $this->abbinaMaterie($materie),
            'indirizzi' => $this->indirizzi($a),
            'esiti' => $this->esiti($a),
            'docenti' => $this->abbina($this->persone($a, "ruolo in ('DOC', 'STA', 'PRE')"), Docente::class),
            'alunni' => $this->abbina($this->persone($a, "ruolo = 'ALU'"), Alunno::class),
        ];
    }

    private function persone(Archivio $a, string $dove): iterable
    {
        foreach ($a->righe('utente', 'cast(id as integer)', $dove) as $r) {
            yield $r['id'] => ['cognome' => $r['cognome'], 'nome' => $r['nome'], 'datanascita' => $r['data_nascita'], 'codfiscale' => $r['codice_fiscale']];
        }
    }

    /** I corsi delle classi diventano indirizzi di studio: giua@school è pensato per le superiori. */
    private function indirizzi(Archivio $a): array
    {
        $corsi = $a->perNumero('corso');
        $nostri = Indirizzo::where('ordine', 'secondo_grado')->pluck('id', 'nome')->mapWithKeys(fn ($id, $n) => [self::chiave($n) => $id])->all();
        $fuori = [];
        foreach ($a->righe('classe') as $c) {
            $nome = (string) ($corsi[(int) $c['corso_id']]['nome'] ?? '');
            if ($nome === '') {
                continue;
            }
            $k = 'secondo_grado|'.$nome;
            $fuori[$k] ??= ['nome' => $nome, 'ordine' => 'secondo_grado', 'classi' => 0, 'proposta' => $this->simile(self::chiave($nome), $nostri, 60)];
            $fuori[$k]['classi']++;
        }

        return $fuori;
    }

    /** Solo gli esiti presenti; il rinvio a un'altra data si risolve con lo scrutinio successivo e non si chiede. */
    private function esiti(Archivio $a): array
    {
        $nomi = ['A' => ['Ammesso', 'ammesso'], 'N' => ['Non ammesso', 'non_ammesso'], 'S' => ['Giudizio sospeso', 'sospeso'],
            'L' => ['Superato il limite delle assenze', 'non_validato'], 'E' => ['Anno all\'estero', 'estero'], 'R' => ['Non scrutinato, ritirato d\'ufficio', null]];
        $fuori = [];
        foreach ($a->righe('esito', 'esito') as $e) {
            if (($codice = (string) $e['esito']) !== '' && $codice !== 'X') {
                [$nome, $proposta] = $nomi[$codice] ?? ["Esito con il codice $codice", null];
                $fuori[$codice] = ['nome' => $nome, 'proposta' => $proposta];
            }
        }

        return $fuori;
    }
}
