<?php

namespace App\Services\Erasmus;

use App\Models\AssenzaDocente;
use App\Models\Autorizzazione;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partecipante;
use App\Models\Erasmus\Progetto;
use App\Models\PeriodoEstero;
use App\Models\ScrutinioEsito;

/** Controlli sulle mobilità e adempimenti di ogni tipo di progetto. */
class Regole
{
    /** Criteri del Certificato di qualità eTwinning. */
    public const CRITERI_ETWINNING = [
        'innovazione' => ['Innovazione pedagogica', 'Metodi attivi: gli studenti cercano, scelgono e creano insieme ai partner.'],
        'curricolo' => ['Integrazione nel curricolo', 'Il progetto fa parte del lavoro delle materie e delle competenze da raggiungere.'],
        'comunicazione' => ['Comunicazione e scambio', 'Gli studenti dialogano davvero con i coetanei delle altre scuole.'],
        'collaborazione' => ['Collaborazione', 'I prodotti nascono dal lavoro comune, non da parti separate messe insieme.'],
        'tecnologia' => ['Uso della tecnologia', 'Strumenti scelti con uno scopo, attenzione a sicurezza, privacy e diritto d\'autore.'],
        'risultati' => ['Risultati, impatto e documentazione', 'Obiettivi valutati, prodotti condivisi e TwinSpace ordinato.'],
    ];

    /** Condizioni per il titolo di Scuola eTwinning che la scuola dichiara: le altre si ricavano dai dati. */
    public const SCUOLA_ETWINNING = [
        'esafety' => 'La scuola ha regole per l\'uso sicuro di internet (politica di eSafety)',
        'visibile' => 'La partecipazione a eTwinning è resa pubblica, per esempio sul sito',
        'promossa' => 'Negli ultimi due anni la scuola ha organizzato almeno un\'attività per far conoscere eTwinning',
    ];

    /** @return array{errori: list<string>, avvisi: list<string>} gli errori impediscono la conferma */
    public function mobilita(Mobilita $m): array
    {
        $m->loadMissing(['progetto', 'partner', 'partecipanti.alunno.iscrizioneCorrente.classe', 'partecipanti.user.docente', 'partecipanti.documenti']);
        [, $destinatari, $minimo, $massimo] = Mobilita::TIPI[$m->tipo];
        $chi = $m->partecipanti->where('ruolo', 'partecipante');
        $accompagnatori = $m->partecipanti->where('ruolo', 'accompagnatore');
        $minorenni = $chi->filter(fn ($p) => $p->alunno && ! $p->alunno->maggiorenne());
        $errori = $avvisi = [];
        if ($chi->isEmpty()) {
            $errori[] = 'Non c\'è ancora nessun partecipante.';
        }
        if ($minimo && $m->giorni < $minimo) {
            $avvisi[] = "Dura {$m->giorni} giorni: la guida al programma ne prevede almeno $minimo".($m->tipo === 'breve' ? ' (2 per chi ha minori opportunità, con una motivazione).' : '.');
        }
        if ($massimo && $m->giorni > $massimo) {
            $avvisi[] = "Dura {$m->giorni} giorni: la guida al programma ne prevede al massimo $massimo.";
        }
        if ($m->giorni_viaggio > ($m->verde ? 6 : 2)) {
            $avvisi[] = 'I giorni di viaggio pagati sono al massimo '.($m->verde ? 'sei' : 'due').'.';
        }
        if (($m->progetto->inizio && $m->partenza < $m->progetto->inizio) || ($m->progetto->fine && $m->rientro > $m->progetto->fine)) {
            $avvisi[] = 'Le date escono dal periodo del progetto: le spese potrebbero non essere riconosciute.';
        }
        if (in_array($m->distanza, ['a', 'b'], true) && ! $m->verde) {
            $avvisi[] = 'Sotto i 500 km si viaggia di norma con mezzi a basse emissioni: se non è possibile, conserva la motivazione.';
        }
        if (! $m->partner && ! in_array($m->tipo, ['esperto', 'incontro'], true)) {
            $avvisi[] = 'Manca la scuola o l\'ente partner.';
        }
        if ($m->tipo === 'gruppo') {
            if ($chi->count() < 2) {
                $avvisi[] = 'Una mobilità di gruppo ha almeno due studenti.';
            }
            if ($accompagnatori->isEmpty()) {
                $errori[] = 'Manca l\'accompagnatore: un docente o altro personale autorizzato segue il gruppo per tutta la durata.';
            }
        }
        if (in_array($m->tipo, ['visita', 'corso'], true) && $chi->count() > 3) {
            $avvisi[] = $m->tipo === 'visita' ? 'A una visita preparatoria partecipano al massimo tre persone.' : 'Allo stesso corso partecipano al massimo tre persone della stessa scuola.';
        }
        if ($m->tipo === 'corso') {
            $altri = Partecipante::whereIn('user_id', $chi->pluck('user_id')->filter())->where('mobilita_id', '!=', $m->id)->whereHas('mobilita', fn ($q) => $q->where(['progetto_id' => $m->progetto_id, 'tipo' => 'corso'])->where('stato', '!=', 'annullata'))->with('user')->get();
            foreach ($altri as $p) {
                $avvisi[] = "{$p->nominativo} segue già un altro corso con questo progetto: ne è finanziato uno a persona.";
            }
        }
        if ($m->tipo === 'lunga') {
            $avvisi = [...$avvisi, ...$this->annoAllEstero($m, $chi)];
        }
        if ($m->paese !== 'IT' && ! $m->inArrivo()) {
            $errori = [...$errori, ...$this->impegni($m)];
        }
        foreach ($minorenni as $p) {
            if ($p->autorizzato !== true) {
                $errori[] = "{$p->nominativo}: ".($p->autorizzato === false ? 'la famiglia non autorizza la partenza.' : 'manca l\'autorizzazione della famiglia.');
            }
        }
        if (! $m->polizza && ! $m->inArrivo() && ! $m->documenti()->where('tipo', 'polizza')->exists()) {
            $avvisi[] = 'Manca la polizza: viaggio, responsabilità civile, malattia e infortuni.';
        }

        return ['errori' => array_values(array_unique($errori)), 'avvisi' => array_values(array_unique($avvisi))];
    }

    /** Raccomandazioni della nota 843/2013 per i soggiorni lunghi. */
    private function annoAllEstero(Mobilita $m, $chi): array
    {
        $avvisi = [];
        $anno = anno_corrente();
        if ($anno && $m->rientro->gt($anno->fine->copy()->addMonths(3)) && $m->partenza->lt($anno->fine)) {
            $avvisi[] = 'Il rientro va previsto prima dell\'inizio del nuovo anno scolastico (nota MIUR 843/2013).';
        }
        $sospesi = ScrutinioEsito::whereIn('alunno_id', $chi->pluck('alunno_id')->filter())->where('esito', 'sospeso')->whereHas('scrutinio.periodo', fn ($q) => $q->where('anno_scolastico_id', $anno?->id))->pluck('alunno_id');
        foreach ($chi->filter(fn ($p) => $p->alunno) as $p) {
            $c = $p->alunno->classe;
            if ($c && $c->ordine === 'secondo_grado' && $c->anno >= 5) {
                $avvisi[] = "{$p->nominativo} frequenta l'ultimo anno: il Ministero sconsiglia il soggiorno nell'anno dell'esame.";
            }
            if ($sospesi->contains($p->alunno_id)) {
                $avvisi[] = "{$p->nominativo} ha il giudizio sospeso: conviene concludere lo scrutinio prima della partenza.";
            }
            if (! $p->tutor_id) {
                $avvisi[] = "{$p->nominativo}: il consiglio di classe deve indicare il docente tutor.";
            }
        }

        return $avvisi;
    }

    /** Nessuno può essere in due posti. @return list<string> */
    private function impegni(Mobilita $m): array
    {
        $errori = [];
        [$dal, $al] = [$m->partenza->format('Y-m-d'), $m->rientro->format('Y-m-d')];
        $alunni = $m->partecipanti->pluck('alunno_id')->filter();
        $nomi = $m->partecipanti->pluck('nominativo', 'alunno_id');
        foreach (PeriodoEstero::whereIn('alunno_id', $alunni)->where('dal', '<=', $al)->where('al', '>=', $dal)->where(fn ($q) => $q->whereNull('mobilita_id')->orWhere('mobilita_id', '!=', $m->id))->get() as $x) {
            $errori[] = "{$nomi[$x->alunno_id]} è già all'estero dal {$x->dal->format('d/m/Y')} al {$x->al->format('d/m/Y')}.";
        }
        $uscite = Autorizzazione::with(['alunni:id', 'accompagnatori:id'])->whereNotNull('approvata_il')->whereNull('annullata_il')->where('dal', '<=', $al)->where('al', '>=', $dal)->get();
        foreach ($uscite as $u) {
            foreach ($u->alunni->whereIn('id', $alunni) as $a) {
                $errori[] = "{$nomi[$a->id]} partecipa già a \"{$u->titolo}\" ({$u->periodo}).";
            }
        }
        foreach ($m->partecipanti->filter(fn ($p) => $p->user?->docente) as $p) {
            $d = $p->user->docente;
            foreach ($uscite->filter(fn ($u) => $u->accompagnatori->contains('id', $d->id)) as $u) {
                $errori[] = "{$p->nominativo} accompagna già \"{$u->titolo}\" ({$u->periodo}).";
            }
            $assenza = AssenzaDocente::where('docente_id', $d->id)->whereNull('autorizzazione_id')->where('dal', '<=', $al)->where('al', '>=', $dal)->where(fn ($q) => $q->whereNull('mobilita_id')->orWhere('mobilita_id', '!=', $m->id))->first();
            if ($assenza) {
                $errori[] = "{$p->nominativo} risulta già assente {$assenza->descrizione}.";
            }
        }

        return $errori;
    }

    /** Che cosa manca a un partecipante prima della partenza e dopo il rientro. @return list<array{0: string, 1: bool}> */
    public function passi(Partecipante $p): array
    {
        $m = $p->mobilita;
        $file = $p->documenti->pluck('tipo');
        $lungo = in_array($m->tipo, ['breve', 'lunga'], true);
        $passi = [];
        if ($p->alunno_id) {
            $passi[] = [$p->alunno->maggiorenne() ? 'Adesione dello studente' : 'Autorizzazione della famiglia', $p->autorizzato === true];
        }
        if (! $p->esterno()) {
            $passi[] = ['Contatto per le emergenze', filled($p->viaggio['emergenza_telefono'] ?? null)];
            $passi[] = ['Documento valido fino al rientro', $p->documento_scade && $p->documento_scade >= $m->rientro];
            $passi[] = ['Tessera sanitaria europea', $p->tessera];
        }
        if ($p->ruolo === 'accompagnatore') {
            return $passi;
        }
        if (! in_array($m->tipo, ['gruppo', 'visita', 'incontro', 'esperto', 'accoglienza'], true)) {
            $passi[] = ['Accordo di apprendimento firmato', $file->contains('accordo')];
        }
        if ($lungo) {
            $passi[] = ['Contratto formativo firmato', $file->contains('contratto')];
        }
        if ($m->rientro < today()) {
            $passi[] = ['Attestato di presenza dell\'ente ospitante', $m->tipo === 'gruppo' || $file->contains('presenza') || $m->inArrivo()];
            if (in_array($m->progetto->tipo, Contributo::A_COSTI_UNITARI, true) && ! $p->esterno() && $m->tipo !== 'visita') {
                $passi[] = ['Rapporto del partecipante inviato', $p->rapporto_il !== null];
            }
        }

        return $passi;
    }

    /** Adempimenti proposti alla creazione: titolo, nota, data. @return list<array{0: string, 1: string, 2?: ?string}> */
    public function scadenze(Progetto $p): array
    {
        if ($p->etwinning()) {
            return [
                ['Docenti registrati a eTwinning', 'Ogni docente si registra da solo sulla piattaforma europea ESEP.'],
                ['Consenso delle famiglie', 'Si chiede dalla scheda Studenti, prima di creare gli account del TwinSpace.'],
                ['Regole di sicurezza in rete spiegate alle classi', 'Netiquette, privacy, diritto d\'autore.'],
                ['Risultati pubblicati nel TwinSpace', 'Rendi pubbliche solo le pagine senza dati degli studenti.'],
                ['Domanda per il Certificato di qualità', 'Ogni docente la presenta da solo. Nel 2026 il termine era il 30 giugno: controlla quello dell\'anno.', $p->fine ? $p->fine->copy()->month(6)->day(30)->format('Y-m-d') : null],
            ];
        }
        $approvazione = [
            ['Delibera del Collegio dei docenti', 'Adesione al progetto e criteri per scegliere i partecipanti.'],
            ['Delibera del Consiglio di istituto', 'Adesione al progetto e criteri per la parte che gli compete.'],
        ];
        if ($p->tipo === 'ospite') {
            return [...$approvazione, ['Accordo con la scuola che invia', 'Periodo, attività, tutor, assicurazione e famiglie ospitanti.'], ['Accoglienza preparata', 'Orario, aule, tutor e referente per le emergenze.']];
        }
        $avvio = [
            ['Candidatura inviata', 'Nel 2026 la scadenza per i progetti di mobilità era il 18 febbraio alle 12: controlla l\'invito dell\'anno.'],
            ['Convenzione di sovvenzione firmata', 'La firma il dirigente con firma digitale. Prima di questa data non si possono sostenere spese.'],
            ['CUP richiesto', 'Va riportato su tutti gli atti di spesa.'],
            ['Contributo iscritto nel Programma annuale', 'Variazione secondo il D.I. 129/2018.'],
        ];
        $chiusura = [
            ['Risultati pubblicati', 'Con l\'emblema europeo e la frase sul cofinanziamento, e caricati sulla piattaforma dei risultati Erasmus+.'],
            ['Rapporto finale inviato', 'La data è scritta nella convenzione di sovvenzione. Lo scrive la scuola: non si può affidare ad altri.'],
        ];
        if (in_array($p->tipo, Contributo::A_COSTI_UNITARI, true)) {
            return [...$approvazione, ...$avvio,
                ['Commissione e avviso di selezione', 'Criteri e punteggi vanno resi noti prima delle candidature.'],
                ['Informativa consegnata ai partecipanti', 'Prima di inserire i loro dati nei sistemi europei.'],
                ['Mobilità inserite nel Beneficiary Module', 'Prima che inizino, e ricontrollate alla fine.'],
                ['Rapporti dei partecipanti completati', 'Ognuno riceve un\'email dal sistema europeo dopo il rientro.'],
                ...$chiusura];
        }

        return [...$approvazione, ...$avvio, ['Accordo con i partner firmato', 'Compiti, tempi e quote del contributo.'], ...$chiusura];
    }
}
