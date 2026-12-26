<?php

namespace App\Support;

use App\Models\Protocollo\Voce;

/**
 * Titolario unico di classificazione per le istituzioni scolastiche, titolo e classe
 * (linee guida allegate alla nota del Ministero dell'istruzione e del Ministero della cultura del 24/01/2022).
 * Le scuole non possono cambiarlo: possono solo aggiungere un livello proprio sotto le classi.
 */
class TitolarioScuole
{
    public const VOCI = [
        'I' => ['Amministrazione', ['Normativa e disposizioni attuative', 'Organigramma e funzionigramma', 'Statistica e sicurezza di dati e informazioni', 'Archivio, accesso, privacy, trasparenza e relazioni con il pubblico', 'Registri e repertori di carattere generale', 'Audit, qualità, carta dei servizi, valutazione e autovalutazione', 'Elezioni e nomine', 'Eventi, cerimoniale, patrocini, concorsi, editoria e stampa']],
        'II' => ['Organi e organismi', ['Consiglio di istituto, Consiglio di circolo e Consiglio di Amministrazione', 'Consiglio di classe e di interclasse', 'Collegio dei docenti', 'Giunta esecutiva', 'Dirigente scolastico DS', 'Direttore dei servizi generali e amministrativi DSGA', 'Comitato di valutazione del servizio dei docenti', 'Comitato dei genitori, Comitato studentesco e rapporti scuola-famiglia', 'Reti scolastiche', 'Rapporti sindacali, contrattazione e Rappresentanza sindacale unitaria (RSU)', 'Commissioni e gruppi di lavoro']],
        'III' => ['Attività giuridico-legale', ['Contenzioso', 'Violazioni amministrative e reati', 'Responsabilità civile, penale e amm.va', 'Pareri e consulenze']],
        'IV' => ['Didattica', ['Piano triennale dell\'offerta formativa PTOF', 'Attività extracurricolari', 'Registro di classe, dei docenti e dei profili', 'Libri di testo', 'Progetti e materiali didattici', 'Viaggi di istruzione, scambi, stage e tirocini', 'Biblioteca, emeroteca, videoteca e sussidi', 'Salute e prevenzione', 'Attività sportivo-ricreative e rapporti con il Centro Scolastico Sportivo', 'Elaborati e prospetti scrutini']],
        'V' => ['Studenti e diplomati', ['Orientamento e placement', 'Ammissioni e iscrizioni', 'Anagrafe studenti e formazione delle classi', 'Cursus studiorum', 'Procedimenti disciplinari', 'Diritto allo studio e servizi agli studenti (trasporti, mensa, buoni libro, etc.)', 'Tutela della salute e farmaci', 'Esoneri', 'Prescuola e attività parascolastiche', 'Disagio e diverse abilità - DSA']],
        'VI' => ['Finanza e patrimonio', ['Entrate e finanziamenti del progetto', 'Uscite e piani di spesa', 'Bilancio, tesoreria, cassa, istituti di credito e verifiche contabili', 'Imposte, tasse, ritenute previdenziali e assistenziali, denunce', 'Assicurazioni', 'Utilizzo beni terzi, comodato', 'Inventario e rendiconto patrimoniale', 'Infrastrutture e logistica (plessi, succursali)', 'DVR e sicurezza', 'Beni mobili e servizi', 'Sistemi informatici, telematici e fonia']],
        'VII' => ['Personale', ['Organici, lavoratori socialmente utili, graduatorie', 'Carriera', 'Trattamento giuridico-economico', 'Assenze', 'Formazione, aggiornamento e sviluppo professionale', 'Obiettivi, incarichi, valutazione e disciplina', 'Sorveglianza sanitaria', 'Collaboratori esterni']],
    ];

    /** Classi che nel massimario hanno solo tipologie da conservare senza limite di tempo. */
    private const ILLIMITATE = ['I.2', 'I.3', 'IV.4', 'IV.8', 'V.1', 'V.4', 'V.5', 'VII.5', 'VII.6', 'VII.7'];

    /** Carica le voci mancanti, senza toccare quelle già presenti. */
    public static function installa(): void
    {
        Voce::withoutEvents(fn () => self::carica());
    }

    private static function carica(): void
    {
        $n = 0;
        foreach (self::VOCI as $codice => [$nome, $classi]) {
            $titolo = Voce::firstOrCreate(['codice' => $codice], ['nome' => $nome, 'livello' => 1, 'ordine' => ++$n * 1000, 'ufficiale' => true]);
            foreach ($classi as $i => $classe) {
                $c = $codice.'.'.($i + 1);
                Voce::firstOrCreate(['codice' => $c], ['nome' => $classe, 'genitore_id' => $titolo->id, 'livello' => 2, 'ordine' => $n * 1000 + ($i + 1) * 10, 'ufficiale' => true, 'conservazione' => in_array($c, self::ILLIMITATE, true) ? 9999 : null]);
            }
        }
    }
}
