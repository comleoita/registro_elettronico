<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Contratto;
use App\Models\Protocollo\Attesa;
use App\Models\ScadenzaDsga;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Compiti e scadenze del direttore dei servizi generali e amministrativi, con i collegamenti alle parti del registro che servono a svolgerli. */
class UfficioDsga
{
    /** chiave => [giorno, che cosa, norma]. Valgono per ogni anno; il Ministero può spostarle, quindi la data si può cambiare. */
    public const DI_LEGGE = [
        'consuntivo' => ['03-15', 'Conto consuntivo: predisporlo e passarlo ai revisori dei conti', 'art. 23, D.I. 129/2018'],
        'consuntivo_revisori' => ['04-15', 'Conto consuntivo: parere dei revisori dei conti', 'art. 23, D.I. 129/2018'],
        'consuntivo_consiglio' => ['04-30', 'Conto consuntivo: approvazione del Consiglio di istituto', 'art. 23, D.I. 129/2018'],
        'assestamento' => ['06-30', 'Verifica e assestamento del programma annuale, con la relazione insieme al dirigente', 'art. 10, D.I. 129/2018'],
        'programma' => ['11-30', 'Programma annuale: parte economica e schede finanziarie, da proporre al Consiglio di istituto', 'art. 5, D.I. 129/2018'],
        'programma_consiglio' => ['12-31', 'Programma annuale: approvazione del Consiglio di istituto', 'art. 5, D.I. 129/2018'],
        'fondo' => ['12-31', 'Fondo economale: chiuderlo e restituire quello che resta', 'art. 21, D.I. 129/2018'],
    ];

    /** Da fare: quelle di legge non fatte da due mesi fa a un anno avanti, più quelle aggiunte a mano. */
    public function scadenze(): Collection
    {
        $salvate = ScadenzaDsga::all();
        $dal = today()->subMonths(2);
        $al = today()->addYear();
        $voci = $salvate->whereNull('chiave');
        foreach (range($dal->year, $al->year) as $anno) {
            foreach (self::DI_LEGGE as $chiave => [$giorno, $titolo]) {
                $voce = $salvate->first(fn ($s) => $s->chiave === $chiave && $s->anno === $anno) ?? new ScadenzaDsga(['chiave' => $chiave, 'anno' => $anno, 'titolo' => $titolo, 'scadenza' => "$anno-$giorno"]);
                // Una scadenza spostata e non ancora fatta resta visibile anche fuori dal periodo.
                if ($voce->exists || Carbon::parse("$anno-$giorno")->between($dal, $al)) {
                    $voci->push($voce);
                }
            }
        }

        return $voci->sortBy(fn ($s) => $s->scadenza->format('Y-m-d').$s->titolo)->values();
    }

    /** Scadute o entro 30 giorni e non ancora fatte. */
    public function urgenti(): Collection
    {
        return $this->scadenze()->filter(fn ($s) => ! $s->fatto_il && $s->scadenza->lte(today()->addDays(30)))->values();
    }

    /**
     * Compiti del DSGA. Le voci portano solo a pagine che la persona può aprire.
     *
     * @return list<array{titolo: string, icona: string, testo: string, norma: string, voci: array<string, string>, avvisi: list<string>}>
     */
    public function compiti(User $u): array
    {
        $g = $u->gestione();
        $se = fn (bool $puo, array $voci) => $puo ? $voci : [];
        $conta = fn (int $n, string $uno, string $molti) => $n ? [$n === 1 ? $uno : "$n $molti"] : [];
        $inventario = $u->vedeInventario();
        $daIscrivere = $inventario ? app(Inventario::class)->scadenze() : [];
        $protocollo = $u->gestisceProtocollo();

        return [
            [
                'titolo' => 'Personale ATA', 'icona' => 'utenze', 'norma' => 'art. 55 e 63, CCNL 2019-2021',
                'testo' => 'Organizza i servizi generali e amministrativi, coordina il personale ATA e verifica i risultati. Attua il piano delle attività adottato dal dirigente.',
                'voci' => $se($g, ['Collaboratori e tecnici' => route('utenti.index', ['ruolo' => 'ata']), 'Personale amministrativo' => route('utenti.index', ['ruolo' => 'segreteria']), 'Circolari' => route('circolari.index'), 'Riunioni' => route('riunioni.index')]),
                'avvisi' => [User::where('attivo', true)->whereIn('ruolo', Ruolo::ATA)->count().' persone in servizio con un\'utenza'],
            ],
            [
                'titolo' => 'Inventario e beni', 'icona' => 'laboratori', 'norma' => 'art. 29-35, D.I. 129/2018',
                'testo' => 'È consegnatario dei beni: tiene gli inventari, li affida ai responsabili dei laboratori, cura ricognizione, rinnovo e passaggio di consegne.',
                'voci' => $se($inventario, ['Inventario' => route('magazzino.inventario.index'), 'Ricognizioni' => route('magazzino.inventario.ricognizioni.index'), 'Discarichi' => route('magazzino.inventario.discarichi.index')]) + $se($u->gestisceMagazzino(), ['Affidamenti' => route('magazzino.affidamenti.index'), 'Materiale di consumo' => route('magazzino.articoli.index')]),
                'avvisi' => array_values(array_filter([
                    ($d = $daIscrivere['ricognizione'] ?? null) ? 'Prossima ricognizione: '.$d->format('d/m/Y') : null, ($d = $daIscrivere['rinnovo'] ?? null) ? 'Prossimo rinnovo: '.$d->format('d/m/Y') : null,
                ])),
            ],
            [
                'titolo' => 'Bilancio e contabilità', 'icona' => 'quadro', 'norma' => 'art. 5, 10, 14-17, 23 e 40, D.I. 129/2018',
                'testo' => 'Collabora al programma annuale, registra gli impegni, liquida le spese, firma con il dirigente mandati e reversali, prepara il conto consuntivo e tiene le scritture contabili. Queste operazioni si fanno sul SIDI: qui trovi le scadenze.',
                'voci' => ['Scadenze' => route('dsga.index').'#scadenze'] + $se($inventario, ['Situazione patrimoniale' => route('magazzino.inventario.situazione')]),
                'avvisi' => [],
            ],
            [
                'titolo' => 'Fondo economale', 'icona' => 'archivio-registri', 'norma' => 'art. 21 e 44, D.I. 129/2018',
                'testo' => 'Gestisce il fondo per le minute spese nei limiti decisi dal Consiglio di istituto e ne tiene il registro. Il registro delle spese non è ancora in questo programma.',
                'voci' => [], 'avvisi' => [],
            ],
            [
                'titolo' => 'Acquisti e contratti', 'icona' => 'delibere', 'norma' => 'art. 44 e 48, D.I. 129/2018; art. 55, CCNL 2019-2021',
                'testo' => 'Svolge l\'istruttoria degli acquisti e le attività delegate dal dirigente, conserva la documentazione dei contratti ed è ufficiale rogante.',
                'voci' => $se($u->gestisceConvenzioni(), ['Convenzioni con le aziende' => route('scuola-lavoro.strutture.index')]) + $se($protocollo, ['Documenti protocollati' => route('protocollo.index')]),
                'avvisi' => [],
            ],
            [
                'titolo' => 'Protocollo e archivio', 'icona' => 'protocollo', 'norma' => 'art. 42 e 53, D.I. 129/2018',
                'testo' => 'Con il dirigente cura l\'archiviazione digitale dei documenti amministrativi e contabili e custodisce il registro dei verbali dei revisori dei conti.',
                'voci' => $se($protocollo, ['Protocollo' => route('protocollo.index'), 'Registro di protocollo' => route('protocollo.registro')]) + $se($g, ['Archivio dei registri' => route('archivio.index')]),
                'avvisi' => $protocollo ? $conta(Attesa::aperte()->count(), 'Un documento da protocollare', 'documenti da protocollare') : [],
            ],
            [
                'titolo' => 'Certificati e contratti del personale', 'icona' => 'determinato', 'norma' => 'art. 55, CCNL 2019-2021',
                'testo' => 'Istruisce, predispone e formalizza gli atti amministrativi dell\'ufficio.',
                'voci' => $se($g, ['Certificati' => route('certificati.index'), 'Contratti a tempo determinato' => route('docenti.determinato'), 'Lettere con le credenziali' => route('utenti.lettere')]),
                'avvisi' => $g ? $conta(Contratto::whereBetween('al', [today()->format('Y-m-d'), today()->addDays(30)->format('Y-m-d')])->count(), 'Un contratto scade entro 30 giorni', 'contratti scadono entro 30 giorni') : [],
            ],
            [
                'titolo' => 'Giunta esecutiva', 'icona' => 'riunioni', 'norma' => 'art. 8, D.Lgs. 297/1994',
                'testo' => 'Ne fa parte di diritto e svolge le funzioni di segretario.',
                'voci' => ['Le tue riunioni' => route('riunioni.index')] + $se($g, ['Delibere' => route('riunioni.delibere')]),
                'avvisi' => [],
            ],
        ];
    }
}
