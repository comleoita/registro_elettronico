<?php

namespace App\Console\Commands;

use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Emergenza;
use App\Models\Protocollo\Giornaliero;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\CaselleInArrivo;
use App\Services\Conservatore;
use App\Services\FirmeRicevute;
use App\Services\MarcaTemporale;
use App\Services\Notifiche;
use App\Services\Protocollo as Servizio;
use App\Services\RegistroProtocollo;
use App\Support\GiorniLavorativi;
use Illuminate\Console\Command;

class Protocollo extends Command
{
    protected $signature = 'registro:protocollo {--posta : Legge solo le caselle dei documenti da protocollare}';

    protected $description = 'Genera i registri giornalieri di protocollo, avvisa delle scadenze e legge le caselle collegate';

    public function handle(RegistroProtocollo $registro, CaselleInArrivo $caselle, Notifiche $notifiche): int
    {
        if ($this->option('posta')) {
            $this->line('Messaggi da protocollare: '.$caselle->leggi().'.');
            if (modulo('protocollo')) {
                rescue(fn () => app(FirmeRicevute::class)->recenti());
            }

            return self::SUCCESS;
        }
        $n = rescue(fn () => $registro->genera(), 0);
        if (MarcaTemporale::attiva() && impostazione('marca_automatica') === '1') {
            // Se il servizio non risponde si riprova la notte dopo, per una settimana.
            foreach (Giornaliero::where('creato_il', '>=', now()->subWeek())->doesntHave('marche')->orderBy('giorno')->get() as $g) {
                if (! rescue(fn () => app(MarcaTemporale::class)->marca($g))) {
                    break;
                }
            }
        }
        if (modulo('protocollo') && ($v = rescue(fn () => app(Conservatore::class)->giornaliero())) && $v->errore) {
            $notifiche->invia(User::where('attivo', true)->whereIn('ruolo', ['dirigente', 'segreteria'])->get(), 'protocollo', 'Invio al conservatore non riuscito', 'Il pacchetto non è partito: si riprova la notte prossima.', route('protocollo.impostazioni.conservazione'));
        }
        // Un lavoro perso dalla coda torna visibile tra i documenti da protocollare.
        Attesa::where('stato', 'in_coda')->where('updated_at', '<', now()->subHour())->update(['stato' => 'attesa', 'errore' => 'Il protocollo automatico non è partito.']);
        foreach (Registrazione::valide()->whereNull('risposta_il')->where('rispondere_entro', today()->addDay()->format('Y-m-d'))->with('assegnazioni')->get() as $r) {
            $notifiche->invia($r->assegnazioni->whereNull('tolta_il')->whereNull('conclusa_il')->pluck('user_id')->filter(), 'protocollo', 'Risposta in scadenza domani', "Protocollo {$r->numero_completo}", route('protocollo.show', $r));
        }
        $servizio = app(Servizio::class);
        $ritardi = GiorniLavorativi::lavora(today()) ? Attesa::aperte()->whereNull('origine_type')->where('verso', 'entrata')->get()->where('ritardo', '>', 0)->count() : 0;
        if ($ritardi) {
            $notifiche->invia($servizio->operatori(), 'protocollo', 'Documenti da protocollare in ritardo', $ritardi === 1 ? 'Un documento aspetta da troppi giorni.' : "$ritardi documenti aspettano da troppi giorni.", route('protocollo.index'));
        }
        if (Emergenza::whereNull('al')->get()->contains->oltre()) {
            $notifiche->invia($servizio->operatori()->concat(User::where('attivo', true)->where('ruolo', 'dirigente')->get()), 'protocollo', 'Registro di emergenza aperto da più di 24 ore', 'Per proseguire serve un\'autorizzazione.', route('protocollo.impostazioni.conservazione'));
        }
        $this->line("Registri giornalieri generati: $n.");

        return self::SUCCESS;
    }
}
