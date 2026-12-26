<?php

namespace App\Services;

use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Giornaliero;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Variazione;
use App\Models\User;
use App\Support\PdfRegistro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Stampe del registro di protocollo: quello di un giorno, che si conserva, e gli elenchi da consultare. */
class RegistroProtocollo
{
    private const COLONNE = ['Numero' => 19, 'Ora' => 13, 'Tipo' => 15, 'Mittente o destinatari' => 52, 'Oggetto' => 78, 'Classe' => 14, 'Documenti e impronta SHA-256' => 78];

    public function __construct(private ArchivioProtocollo $archivio) {}

    /**
     * Genera i registri giornalieri mancanti fino a ieri, per i giorni in cui è successo qualcosa.
     * Il registro di un giorno si genera una volta sola: annullamenti e variazioni successivi stanno nel registro del loro giorno.
     */
    public function genera(?Carbon $finoA = null): int
    {
        $finoA ??= today()->subDay();

        return Cache::lock('registro-giornaliero', 300)->get(function () use ($finoA) {
            $fatti = Giornaliero::pluck('giorno')->map(fn ($g) => $g->format('Y-m-d'))->flip();
            $giorni = Registrazione::toBase()->selectRaw('date(registrata_il) as g')->where('registrata_il', '<', $finoA->copy()->addDay()->startOfDay())->distinct()->pluck('g')
                ->concat(Variazione::toBase()->selectRaw('date(creata_il) as g')->where('creata_il', '<', $finoA->copy()->addDay()->startOfDay())->distinct()->pluck('g'))
                ->unique()->reject(fn ($g) => isset($fatti[$g]))->sort();
            foreach ($giorni as $g) {
                $this->giorno(Carbon::parse($g));
            }

            return $giorni->count();
        }) ?: 0;
    }

    private function giorno(Carbon $giorno): Giornaliero
    {
        $tra = [$giorno->copy()->startOfDay(), $giorno->copy()->endOfDay()];
        $r = Registrazione::whereBetween('registrata_il', $tra);
        $variazioni = Variazione::whereBetween('creata_il', $tra)->orderBy('id')->get();
        $numeri = Registrazione::whereIn('id', $variazioni->pluck('registrazione_id')->unique())->get(['id', 'anno', 'numero'])->keyBy('id');
        $quante = $r->count();
        [$primo, $ultimo] = [$r->clone()->min('numero'), $r->clone()->max('numero')];
        $chiusura = ["Registrazioni del giorno: $quante".($quante ? ', dalla n. '.str_pad($primo, 7, '0', STR_PAD_LEFT).' alla n. '.str_pad($ultimo, 7, '0', STR_PAD_LEFT) : '').'. Annullamenti e variazioni: '.$variazioni->count().'.'];
        foreach ($variazioni as $v) {
            $chiusura[] = $v->creata_il->format('H:i')." - Prot. {$numeri[$v->registrazione_id]->numero_completo}, {$v->cosa}: ".($v->prima ? "da \"{$v->prima}\" a " : '').'"'.($v->dopo ?? 'nessun valore').'" ('.$v->operatore.')';
        }
        $pdf = PdfRegistro::crea('Registro giornaliero di protocollo del '.$giorno->format('d/m/Y'), 'Generato il '.now()->format('d/m/Y H:i:s'), self::COLONNE, $this->righe($r), $chiusura);

        return Giornaliero::create(['giorno' => $giorno, 'primo' => $primo, 'ultimo' => $ultimo, 'quante' => $quante, 'variazioni' => $variazioni->count(), 'percorso' => $this->archivio->scrivi($pdf), 'sha256' => hash('sha256', $pdf), 'dimensione' => strlen($pdf), 'creato_il' => now()]);
    }

    /** Il registro che si conserva è completo; in quelli da consultare l'oggetto riservato resta coperto. */
    private function righe($query, ?User $per = null): \Generator
    {
        foreach ($query->with(['soggetti', 'documenti', 'voce', 'assegnazioni', 'origine'])->orderBy('anno')->orderBy('numero')->lazy(300) as $r) {
            $vede = ! $per || $r->vede($per);
            yield [
                $r->progressivo, $r->registrata_il->format($per ? 'd/m/Y' : 'H:i:s'), config('protocollo.versi')[$r->verso], $vede ? $r->soggetti->pluck('nome')->join('; ') : 'Riservato',
                ($vede ? $r->oggetto : 'Riservato').($r->mittente_protocollo ? " (prot. mittente {$r->mittente_protocollo}".($r->mittente_data ? ' del '.$r->mittente_data->format('d/m/Y') : '').')' : '').($r->emergenza_numero ? " (emergenza n. {$r->emergenza_numero})" : '').($r->annullata_il ? " - ANNULLATO il {$r->annullata_il->format('d/m/Y')}: {$r->annullamento_motivo}" : ''),
                $r->voce?->codice, $r->documenti->map(fn (Documento $d) => ($vede ? $d->nome : 'File').' '.$d->sha256)->join("\n"),
            ];
        }
    }

    public function elenco($query, User $per, string $sotto): string
    {
        return PdfRegistro::crea('Registro di protocollo', $sotto, ['Numero' => 19, 'Data' => 18] + array_diff_key(self::COLONNE, ['Ora' => 0]), $this->righe($query, $per));
    }

    /** Modulo da compilare a mano quando il protocollo non funziona. */
    public function moduloEmergenza(): string
    {
        return PdfRegistro::crea('Registro di emergenza', 'Da usare quando il protocollo informatico non è disponibile. Numerare da 1 senza saltare numeri e riportare tutto nel registro alla ripresa.',
            ['N.' => 12, 'Data e ora' => 30, 'E/U/I' => 13, 'Mittente o destinatari' => 70, 'Oggetto' => 104, 'Operatore' => 40], array_fill(0, 24, ["\n", '', '', '', '', '']),
            ['Causa dell\'interruzione: ______________________________________   Inizio: ____/____/________ ore ______   Autorizzato da: ______________________   Ripresa: ____/____/________ ore ______']);
    }
}
