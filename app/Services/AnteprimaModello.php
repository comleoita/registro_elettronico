<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Attestato;
use App\Models\Attivita;
use App\Models\Autorizzazione;
use App\Models\Certificato;
use App\Models\Classe;
use App\Models\Delibera;
use App\Models\Docente;
use App\Models\DocumentoDidattico;
use App\Models\Elezioni\Collegio;
use App\Models\Elezioni\Elezione;
use App\Models\Elezioni\Nomina;
use App\Models\Erasmus\Atto;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partecipante as PartecipanteErasmus;
use App\Models\Erasmus\Partner;
use App\Models\Erasmus\Progetto;
use App\Models\Fsl\Convenzione;
use App\Models\Fsl\Percorso;
use App\Models\Fsl\Struttura;
use App\Models\Incarico;
use App\Models\Modello;
use App\Models\Partecipante;
use App\Models\Riunione;
use App\Models\User;
use App\Support\Segnaposto;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

/** PDF di prova di un modello, con persone e dati inventati. Non salva e non protocolla nulla. */
class AnteprimaModello
{
    public function pdf(string $tipo, string $testo): DocumentoPdf
    {
        $testo = Segnaposto::applica($testo, $this->valori($tipo));
        [$vista, $dati, $foglio] = match (true) {
            $tipo === 'attestato' => ['attestato', ['attestato' => (new Attestato(['testo' => $testo]))->setRelation('attivita', (new Attivita)->setRelation('referente', $this->docente()))], 'landscape'],
            in_array($tipo, ['convocazione', 'verbale', 'delibera'], true) => $this->riunione($tipo, $testo),
            in_array($tipo, ['piano_lavoro', 'programma_svolto', 'relazione_finale', 'documento_maggio'], true) => ['documento', ['d' => $this->documento($tipo, $testo)], null],
            str_ends_with($tipo, '_elezione') || $tipo === 'manifesto_eletti' => $this->elezione($tipo, $testo),
            $tipo === 'decreto_incarico' => ['incarico', ['i' => (new Incarico)->forceFill(['decreto' => $testo])->setRelation('user', $this->persona())], null],
            $tipo === 'convenzione_fsl' => ['fsl.convenzione', ['c' => $this->convenzione()->forceFill(['testo' => $testo])], null],
            $tipo === 'patto_fsl' => ['fsl.patto', ['p' => (new Percorso)->forceFill(['codice' => 'FSL-2026-0001', 'patto' => $testo])->setRelation('alunno', $this->alunno())->setRelation('convenzione', $this->convenzione())], null],
            $tipo === 'avviso_erasmus' => ['erasmus.avviso', ['a' => (new Avviso)->forceFill(['titolo' => 'Mobilità a Lisbona', 'testo' => $testo, 'pubblicato_il' => now()])], null],
            str_ends_with($tipo, '_erasmus') => ['erasmus.atto', ['a' => $this->attoErasmus($tipo, $testo)], null],
            str_starts_with($tipo, 'certificato_') => ['certificato', ['c' => $this->certificato(substr($tipo, 12), $testo)], null],
            $tipo === 'lettera_credenziali' => ['credenziali', ['testi' => collect([$testo])], null],
            $tipo === 'manuale_protocollo' => ['protocollo.manuale', ['testo' => $testo], null],
            // L'autorizzazione compone da sola il suo testo: i segnaposto sono già sostituiti.
            $tipo === 'autorizzazione' => ['autorizzazione', ['a' => (new Autorizzazione)->forceFill(['tipo' => 'uscita', 'titolo' => 'Visita al Museo di Esempio', 'testo' => $testo, 'dal' => today()->addMonth(), 'al' => today()->addMonth(), 'scadenza' => today()->addWeeks(2)])->setRelation('accompagnatori', new Collection), 'alunno' => $this->alunno(), 'classe' => $this->classe(), 'esito' => array_key_first(Autorizzazione::ESITI), 'risposte' => collect()], null],
        };
        $pdf = Pdf::loadView("pdf.$vista", $dati + ['senzaNumero' => true])->setPaper('a4', $foglio ?? 'portrait');
        $pdf->render();
        $tela = $pdf->getDomPDF()->getCanvas();
        $tela->page_text(28, $tela->get_height() - 14, 'Anteprima del modello, con dati inventati', null, 6.5, [.4, .4, .4]);

        return $pdf;
    }

    /** @return array<string, string|HtmlString> un esempio per ogni segnaposto del tipo */
    public function valori(string $tipo): array
    {
        $html = fn (string $h) => new HtmlString($h);
        $oggi = today()->format('d/m/Y');
        $classe = ['classe' => '4ª A'];
        $riunione = $classe + [
            'titolo' => 'Consiglio di classe della 4ª A', 'materia' => 'Matematica', 'data' => $oggi, 'orario' => '15:00 alle ore 16:30', 'luogo' => 'Aula magna', 'collegamento' => $html('<p>Collegamento a distanza: https://esempio.it/riunione</p>'),
            'odg' => $html('<ol><li>Andamento didattico e disciplinare</li><li>Attività e uscite</li><li>Varie ed eventuali</li></ol>'), 'partecipanti' => $html('<ul><li>Bianchi Anna</li><li>Rossi Mario</li><li>Verdi Luca</li></ul>'),
            'presenti' => $html('<p><strong>Presenti (2):</strong> Bianchi Anna (Presidente); Rossi Mario (Segretario)</p>'), 'assenti' => $html('<p><strong>Assenti (1):</strong> Verdi Luca (giustificato)</p>'), 'presidente' => 'Bianchi Anna', 'segretario' => 'Rossi Mario',
            'discussione' => $html('<p><strong>Punto 1: Andamento didattico e disciplinare</strong></p><p>La classe partecipa con interesse e i risultati sono nel complesso positivi.</p><p><strong>Punto 2: Attività e uscite</strong></p><p>Il consiglio approva la visita al museo proposta dai docenti.</p>'),
            'delibere' => $html('<p><strong>Delibera n. 1: Visita al museo</strong></p><p>Si approva la visita al museo.</p><p>Favorevoli 2, contrari 0, astenuti 0. La delibera è approvata.</p>'), 'apertura' => '15:00', 'chiusura' => '16:25',
        ];
        $cattedra = $classe + ['docente' => 'Bianchi Anna', 'materia' => 'Matematica', 'alunni' => '22', 'ore_settimanali' => '4', 'ore_svolte' => '118', 'argomenti' => $html('<ul><li>Funzioni e grafici</li><li>Equazioni e disequazioni</li><li>Calcolo delle probabilità</li></ul>')];
        $elezione = ['titolo' => 'Rappresentanti nei consigli di classe', 'organo' => 'Consigli di classe', 'periodo' => 'dalle 8:00 alle 18:00 del '.$oggi];
        $certificato = $classe + [
            'persona' => 'Rossi Mario, nato a Roma il 01/01/2009, codice fiscale RSSMRA09A01H501X', 'iscrizione' => 'è iscritto', 'iscritto' => 'iscritto', 'frequenza' => 'frequenta', 'anno' => anno_corrente()?->nome ?? '2026/2027', 'corso' => 'scuola secondaria di II grado, Liceo scientifico', 'periodo' => 'dal 14/09/2026',
            'voti' => $html('<table><tbody><tr><th>Materia</th><th>Voto</th></tr><tr><td>Italiano</td><td>otto</td></tr><tr><td>Matematica</td><td>sette</td></tr><tr><td>Storia</td><td>otto</td></tr></tbody></table>'), 'esito' => 'ammesso alla classe successiva', 'credito' => 'Credito scolastico dell\'anno: 11.',
            'esame' => "l'esame di Stato conclusivo del secondo ciclo di istruzione", 'voto' => '85/100', 'diploma' => '000123', 'dettagli' => 'Commissione RMLI00000. Esito del 05/07/2026. Diploma n. 000123.', 'servizi' => $html('<ul><li>dal 01/09/2025 al 30/06/2026, docente di Matematica, 18 ore settimanali</li></ul>'),
        ];

        return match (true) {
            $tipo === 'attestato' => $classe + ['alunno' => 'Rossi Mario', 'nascita' => 'Roma, 01/01/2009', 'attivita' => 'Laboratorio di teatro', 'dal' => '01/10/2026', 'al' => '31/05/2027', 'ore' => '27', 'ore_totali' => '30', 'percentuale' => '90%', 'gruppo' => 'Gruppo A', 'referente' => 'Bianchi Anna'],
            in_array($tipo, ['convocazione', 'verbale'], true) => $riunione,
            $tipo === 'delibera' => ['numero' => '1', 'oggetto' => 'Visita al museo', 'testo' => $html('<p>Si approva la visita al museo, con partenza da scuola alle 8:30.</p>'), 'favorevoli' => '8', 'contrari' => '1', 'astenuti' => '0', 'esito' => 'approvata'] + $riunione,
            $tipo === 'documento_maggio' => $cattedra + ['coordinatore' => 'Bianchi Anna', 'consiglio' => $html('<table><tbody><tr><th>Materia</th><th>Docente</th></tr><tr><td>Italiano</td><td>Rossi Mario</td></tr><tr><td>Matematica</td><td>Bianchi Anna</td></tr></tbody></table>'), 'contributi' => $html('<h3>Matematica</h3><p><em>Bianchi Anna</em></p><p>Il programma è stato svolto come previsto.</p>'), 'formazione_lavoro' => $html('<p>La classe ha svolto 90 ore di formazione scuola-lavoro in biblioteche e aziende del territorio.</p>')],
            in_array($tipo, ['piano_lavoro', 'programma_svolto', 'relazione_finale'], true) => $cattedra,
            $tipo === 'manifesto_eletti' || str_ends_with($tipo, '_elezione') => $elezione + $classe + [
                'chi_vota' => 'Votano entrambi i genitori, in ogni classe frequentata da un figlio.', 'preferenze' => 'Si può esprimere una sola preferenza.', 'come_si_vota' => config('elezioni.modi.entrambi.manifesto'), 'regolamento' => 'Regolamento di istituto, art. 12.', 'ricorsi' => today()->addDays(5)->format('d/m/Y'),
                'data_scrutinio' => $oggi, 'ora_scrutinio' => '18:15', 'modo_voto' => config('elezioni.modi.entrambi.verbale'), 'commissione' => 'Commissione elettorale: Bianchi Anna (presidente), Rossi Mario (segretario).', 'controllo' => 'Iscritti negli elenchi: 44. Hanno votato: 31. Schede trovate: 31. In ogni elenco il numero delle schede coincide con quello dei votanti.',
                'risultati' => $html('<h4>Genitori 4ª A</h4><table><thead><tr><th>Nome</th><th>Voti</th></tr></thead><tbody><tr><td>Verdi Luca</td><td>18</td></tr><tr><td>Neri Paola</td><td>12</td></tr></tbody></table><p><strong>Eletti: Verdi Luca, Neri Paola.</strong></p>'), 'sorteggi' => $html('<p>Nessun posto è stato assegnato per sorteggio.</p>'), 'osservazioni' => 'Nessuna.',
                'nominativo' => 'Verdi Luca', 'carica' => 'Rappresentante dei genitori nel consiglio di classe della 4ª A', 'premessa' => 'considerato che Verdi Luca risulta tra gli eletti della componente genitori;', 'durata' => 'La nomina vale per l\'anno scolastico in corso.', 'decorrenza' => $oggi,
            ],
            $tipo === 'decreto_incarico' => $classe + ['nominativo' => 'Bianchi Anna', 'incarico' => 'Coordinatore di classe 4ª A', 'decorrenza' => $oggi, 'durata' => 'Vale per l\'anno scolastico in corso.', 'note' => 'Esempio di nota.'],
            $tipo === 'convenzione_fsl' => ['codice' => 'CONV-2026-0001', 'struttura' => 'Azienda Esempio srl', 'sede' => 'Via delle Prove 1, Roma', 'codice_fiscale' => '00000000000', 'rappresentante' => 'Neri Paola', 'referente' => 'Verdi Luca', 'posti' => '5', 'dal' => $oggi, 'al' => today()->addYear()->format('d/m/Y')],
            $tipo === 'patto_fsl' => $classe + ['codice' => 'FSL-2026-0001', 'convenzione' => 'CONV-2026-0001', 'alunno' => 'Rossi Mario', 'nascita' => 'nascita: Roma, 01/01/2009', 'attivita' => 'Affiancamento in ufficio e uso dei programmi di lavoro.',
                'dati' => $html('<table><tbody><tr><th>Struttura ospitante</th><td>Azienda Esempio srl, Via delle Prove 1, Roma</td></tr><tr><th>Periodo</th><td>dal 01/02/2027 al 12/02/2027</td></tr><tr><th>Ore previste</th><td>40</td></tr><tr><th>Tutor interno (scuola)</th><td>Bianchi Anna</td></tr><tr><th>Tutor esterno (struttura)</th><td>Verdi Luca</td></tr></tbody></table>')],
            str_ends_with($tipo, '_erasmus') => $classe + ['numero' => 'ERA-2027-0001', 'titolo' => 'Mobilità a Lisbona', 'progetto' => 'Una scuola aperta all\'Europa', 'codice_progetto' => '2026-1-IT02-KA122-SCH-000000000', 'cup' => 'A00B26000000000', 'destinatari' => 'studenti', 'posti' => '15', 'scadenza' => today()->addWeeks(2)->format('d/m/Y'),
                'mobilita' => $tipo === 'avviso_erasmus' ? $html('<p>Lisbona, Portogallo, dal 12/04/2027 al 18/04/2027.</p>') : 'Una settimana a Lisbona', 'criteri' => $html('<table><thead><tr><th>Criterio</th><th>Punti, al massimo</th></tr></thead><tbody><tr><td>Motivazione</td><td>30</td></tr><tr><td>Conoscenza delle lingue</td><td>30</td></tr></tbody></table>'), 'reclami' => '5', 'referente' => 'Bianchi Anna',
                'tipo' => 'Mobilità di gruppo degli studenti', 'dal' => '12/04/2027', 'al' => '18/04/2027', 'luogo' => 'Lisbona, Portogallo', 'ospitante' => 'Escola de Exemplo', 'obiettivi' => $html('<p>Migliorare la lingua inglese e conoscere un altro sistema scolastico.</p>'), 'partecipanti' => $html('<ul><li>Rossi Mario (4ª A)</li><li>Viola Sara (4ª A)</li></ul>'), 'accompagnatori' => $html('<ul><li>Bianchi Anna</li></ul>'),
                'nominativo' => 'Rossi Mario', 'nascita' => 'Roma, 01/01/2009', 'ruolo' => 'studente', 'dati' => $html('<table><tbody><tr><th>Partecipante</th><td>Rossi Mario</td></tr><tr><th>Periodo</th><td>12/04/2027 - 18/04/2027</td></tr><tr><th>Dove</th><td>Lisbona, Portogallo</td></tr><tr><th>Ente ospitante</th><td>Escola de Exemplo</td></tr></tbody></table>'),
                'risultati' => $html('<p>Sa presentare la propria scuola in inglese e lavorare in gruppo con coetanei stranieri.</p>'), 'attivita' => $html('<p>Lezioni con la classe ospitante e laboratorio di scienze.</p>'), 'valutazione' => $html('<p>Diario di bordo e colloquio con i tutor.</p>'), 'riconoscimento' => $html('<p>Il consiglio di classe valuta l\'esperienza al rientro.</p>'), 'tutor' => 'Bianchi Anna', 'tutor_ospitante' => 'Silva Maria'],
            $tipo === 'certificato_sostitutivo' => ['voto' => '8/10'] + $certificato,
            str_starts_with($tipo, 'certificato_') => $certificato,
            $tipo === 'lettera_credenziali' => ['nominativo' => 'Rossi Mario', 'ruolo' => 'studente', 'studenti' => 'Rossi Mario, classe 4ª A', 'indirizzo' => route('login'), 'utente' => 'mario.rossi', 'password' => 'Esempio-1234', 'google' => 'mario.rossi@esempio.edu.it',
                'credenziali' => $html('<table><tbody><tr><th>Indirizzo</th><td>'.e(route('login')).'</td></tr><tr><th>Nome utente</th><td><strong>mario.rossi</strong></td></tr><tr><th>Password provvisoria</th><td><strong>Esempio-1234</strong></td></tr></tbody></table>')],
            $tipo === 'autorizzazione' => $classe + ['alunno' => 'Rossi Mario', 'tipo' => 'Uscita didattica', 'titolo' => 'Visita al Museo di Esempio', 'data' => today()->addMonth()->format('d/m/Y'), 'orario' => 'dalle 8:30 alle 13:00', 'luogo' => 'Museo di Esempio, Roma', 'accompagnatori' => 'Bianchi Anna, Verdi Luca', 'costo' => '12,00 euro', 'scadenza' => today()->addWeeks(2)->format('d/m/Y')],
            default => [],
        };
    }

    private function docente(): Docente
    {
        return (new Docente)->forceFill(['cognome' => 'Bianchi', 'nome' => 'Anna']);
    }

    private function persona(): User
    {
        return (new User)->forceFill(['cognome' => 'Bianchi', 'nome' => 'Anna']);
    }

    private function alunno(): Alunno
    {
        return (new Alunno)->forceFill(['cognome' => 'Rossi', 'nome' => 'Mario', 'data_nascita' => today()->subYears(16)]);
    }

    private function classe(string $sezione = 'A'): Classe
    {
        return (new Classe)->forceFill(['anno' => 4, 'sezione' => $sezione, 'ordine' => 'secondo_grado', 'indirizzo' => 'Liceo scientifico'])->setRelation('coordinatore', $this->docente());
    }

    private function convenzione(): Convenzione
    {
        return (new Convenzione)->forceFill(['codice' => 'CONV-2026-0001', 'preparata_il' => now()])->setRelation('struttura', (new Struttura)->forceFill(['nome' => 'Azienda Esempio srl', 'rappresentante' => 'Neri Paola']));
    }

    private function documento(string $tipo, string $testo): DocumentoDidattico
    {
        return (new DocumentoDidattico)->forceFill(['tipo' => $tipo, 'titolo' => Modello::TIPI[$tipo][0], 'testo' => $testo, 'stato' => 'approvato', 'consegnato_il' => now(), 'esaminato_il' => now()])
            ->setRelation('classe', $this->classe())->setRelation('cattedra', null)->setRelation('autore', $this->persona());
    }

    private function certificato(string $tipo, string $testo): Certificato
    {
        $servizio = $tipo === 'servizio';

        return new Certificato(['tipo' => $tipo, 'titolo' => Certificato::TIPI[$tipo], 'registro' => $servizio ? 'servizio' : 'studio', 'testo' => $testo, 'uso' => $tipo === 'sostitutivo' ? 'sostitutivo' : 'privato', 'bollo' => $servizio ? 'assolto' : 'esente', 'bollo_note' => $servizio ? '00000000000000' : 'uso scolastico (esempio)']);
    }

    private function riunione(string $tipo, string $testo): array
    {
        $r = (new Riunione)->forceFill(['titolo' => 'Consiglio di classe della 4ª A', 'stato' => 'terminata', 'convocata_il' => now(), 'data' => today(), 'inizio' => '15:00', 'fine' => '16:30'])
            ->setRelation('allegati', collect())->setRelation('partecipanti', collect([['presidente', 'Bianchi Anna'], ['segretario', 'Rossi Mario']])->map(fn ($p) => (new Partecipante)->forceFill(['ruolo' => $p[0], 'nome' => $p[1], 'deve_firmare' => false])));

        return match ($tipo) {
            'convocazione' => ['riunione-convocazione', ['r' => $r->forceFill(['convocazione' => $testo])], null],
            'verbale' => ['riunione-verbale', ['r' => $r->forceFill(['verbale' => $testo]), 'intestazione' => true], null],
            'delibera' => ['delibera', ['r' => $r, 'd' => (new Delibera)->forceFill(['numero' => 1]), 'testo' => $testo], null],
        };
    }

    private function attoErasmus(string $tipo, string $testo): Atto
    {
        $m = (new Mobilita)->forceFill(['titolo' => 'Mobilità a Lisbona', 'tipo' => 'affiancamento', 'paese' => 'PT'])->setRelation('partner', (new Partner)->forceFill(['nome' => 'Escola de Exemplo', 'paese' => 'PT']))->setRelation('progetto', (new Progetto)->forceFill(['titolo' => 'Una scuola aperta all\'Europa', 'tipo' => 'ka122']));
        $p = (new PartecipanteErasmus)->forceFill(['ruolo' => 'partecipante'])->setRelation('alunno', $this->alunno())->setRelation('user', null)->setRelation('mobilita', $m);

        return (new Atto)->forceFill(['tipo' => explode('_', $tipo)[0], 'codice' => 'ERA-2027-0001', 'testo' => $testo, 'emesso_il' => now()])->setRelation('soggetto', $tipo === 'programma_erasmus' ? $m : $p);
    }

    private function elezione(string $tipo, string $testo): array
    {
        $anno = anno_corrente() ?? (new AnnoScolastico)->forceFill(['nome' => '2026/2027']);
        $e = (new Elezione)->forceFill(['tipo' => 'classe', 'titolo' => 'Rappresentanti nei consigli di classe', 'stato' => 'proclamata', 'modo_voto' => 'entrambi', 'apre' => today()->setTime(8, 0), 'chiude' => today()->setTime(18, 0), 'manifesto_il' => now(), 'proclamata_il' => now(), 'verbale' => $testo])
            ->setRelation('annoScolastico', $anno)->setRelation('commissione', collect());
        $nomi = ['genitori' => [['Verdi Luca', 'Neri Paola'], ['Gialli Marta', 'Blu Carlo']], 'studenti' => [['Rossi Mario', 'Viola Sara'], ['Grigi Paolo', 'Rosa Elena']]];
        $collegi = collect();
        foreach (['A', 'B'] as $i => $sezione) {
            $classe = $this->classe($sezione)->forceFill(['id' => $i + 1]);
            foreach ($nomi as $componente => $eletti) {
                $collegi->push((new Collegio)->forceFill(['classe_id' => $i + 1, 'componente' => $componente, 'seggi' => 2, 'preferenze' => 1])->setRelation('classe', $classe)->setRelation('elezione', $e)
                    ->setRelation('nomine', collect($eletti[$i])->map(fn ($n) => (new Nomina)->forceFill(['nome' => $n, 'stato' => 'in_carica'])->setRelation('candidato', null))));
            }
        }
        $e->setRelation('collegi', $collegi);
        $dati = ['e' => $e, 'a3' => false, 'testo' => $testo];

        return match ($tipo) {
            'manifesto_elezione' => ['elezioni.manifesto', $dati, null],
            'manifesto_eletti' => ['elezioni.eletti', $dati, null],
            'verbale_elezione' => ['elezioni.verbale', $dati, null],
            'decreto_elezione' => ['elezioni.decreto', ['n' => (new Nomina)->forceFill(['nome' => 'Verdi Luca', 'decreto' => $testo])], null],
        };
    }
}
