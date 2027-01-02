<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Attivita;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Corsi\Elemento;
use App\Models\Elezioni\Elezione;
use App\Models\Impostazione;
use App\Models\Protocollo\Registrazione;
use App\Models\Sito\Minisito;
use App\Models\User;
use App\Services\CaselleInArrivo;
use App\Services\Protocollo;
use App\Services\Sito;
use App\Support\ModuliRegistro;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Tests\TestCase;

class ModuliRegistroTest extends TestCase
{
    private function spegni(string $m): void
    {
        Impostazione::scrivi("modulo_$m", '0');
    }

    public function test_solo_la_dirigenza_accende_e_spegne(): void
    {
        foreach (['segreteria', 'docente.italiano', 'studente1', 'genitore1'] as $u) {
            $this->come($u);
            $this->get('/impostazioni/moduli')->assertForbidden();
            $this->put('/impostazioni/moduli/libri', ['acceso' => 0])->assertForbidden();
        }
        $this->assertTrue(ModuliRegistro::acceso('libri'));
        foreach (['vicedirigente', 'dirigente'] as $u) {
            $this->come($u);
            $this->get('/impostazioni/moduli')->assertOk()->assertSee('Protocollo e gestione documentale')->assertSee('D.P.R. 445/2000');
            $this->put('/impostazioni/moduli/libri', ['acceso' => 0])->assertSessionHasNoErrors();
            $this->assertFalse(ModuliRegistro::acceso('libri'));
            $this->put('/impostazioni/moduli/libri', ['acceso' => 1]);
            $this->assertTrue(ModuliRegistro::acceso('libri'));
        }
        $this->put('/impostazioni/moduli/voti', ['acceso' => 0])->assertNotFound();
        $this->assertDatabaseHas('log_attivita', ['azione' => 'sicurezza']);
    }

    public function test_ogni_modulo_spento_chiude_le_sue_pagine_e_non_rompe_le_altre(): void
    {
        $pagine = ['registro' => 'registro', 'orario' => 'orari', 'sostituzioni' => 'sostituzioni', 'aule' => 'aule', 'protocollo' => 'protocollo', 'firma' => 'firme', 'corsi' => 'corsi', 'libri' => 'libri', 'fsl' => 'scuola-lavoro', 'sito' => 'gestione-sito', 'elezioni' => 'elezioni', 'erasmus' => 'erasmus', 'magazzino' => 'magazzino', 'sidi' => 'sidi', 'mensa' => 'mensa', 'scioperi' => 'scioperi'];
        $altre = ['', 'impostazioni/moduli', 'studenti/1', 'docenti/1', 'incarichi', 'incarichi/nuovo', 'attivita', 'attivita/nuova', 'circolari', 'circolari/nuova', 'certificati', 'calendario-riunioni', 'profilo', 'impostazioni/posta', 'archivio', 'classi', 'classi/1', 'classi/1/gruppi', 'supplenze', 'orario/aule', 'utenti/lettere', 'riunioni', 'moduli/richieste'];
        Impostazione::scrivi('modulo_firma', '1');
        Impostazione::scrivi('modulo_mensa', '1');
        foreach ($pagine as $m => $url) {
            $this->come('dirigente');
            $this->get("/$url")->assertOk();
            $this->spegni($m);
            $this->get("/$url")->assertNotFound()->assertSee('Moduli del registro');
            $home = $this->get('/')->getContent();
            $this->assertStringNotContainsString('href="'.url($url).'"', $home, $m);
            foreach ($altre as $a) {
                $this->assertSame(200, $this->get("/$a")->status(), "/$a con $m spento");
            }
            foreach (['segreteria', 'docente.italiano', 'studente1', 'genitore1'] as $u) {
                $this->come($u);
                $this->assertSame(200, $this->get('/')->status(), "home di $u con $m spento");
                // Chi non aveva il permesso nemmeno a modulo acceso può ricevere 403.
                $this->assertContains($this->get("/$url")->status(), [403, 404], "$url per $u");
            }
            Impostazione::scrivi("modulo_$m", '1');
        }
        // Tutti spenti insieme.
        array_map($this->spegni(...), array_keys($pagine));
        $this->come('dirigente');
        foreach ($altre as $a) {
            $this->assertSame(200, $this->get("/$a")->status(), "/$a con tutto spento");
        }
        $this->come('genitore1');
        $this->get('/')->assertOk();
        foreach (['elezioni', 'corsi', 'libri', 'fsl', 'protocollo'] as $c) {
            $this->artisan('registro:'.['elezioni' => 'elezioni', 'corsi' => 'corsi', 'libri' => 'libri', 'fsl' => 'scuola-lavoro', 'protocollo' => 'protocollo'][$c])->assertSuccessful();
        }
    }

    public function test_i_moduli_in_sviluppo_partono_spenti_e_avvisano(): void
    {
        $this->come('dirigente');
        $this->assertFalse(ModuliRegistro::acceso('firma'));
        $this->assertNotContains('firma', ModuliRegistro::predefiniti());
        $this->get('/firme')->assertNotFound();
        $this->get('/impostazioni/moduli')->assertOk()->assertSee('Attenzione: il modulo è ancora in sviluppo')->assertSee('id="attiva-firma"', false)->assertDontSee('id="attiva-libri"', false);
        $this->put('/impostazioni/moduli/firma', ['acceso' => 1])->assertSessionHasNoErrors();
        $this->get('/firme')->assertOk();
        $this->get('/impostazioni/moduli')->assertDontSee('id="attiva-firma"', false)->assertSee('id="disattiva-firma"', false);
    }

    public function test_il_protocollo_parte_spento_e_avvisa_che_da_solo_non_e_a_norma(): void
    {
        foreach (config('registro.tipi_scuola') as [, $ordini]) {
            $this->assertNotContains('protocollo', ModuliRegistro::predefiniti($ordini));
        }
        $this->come('dirigente');
        $this->get('/impostazioni/moduli')->assertOk()->assertDontSee('id="attiva-protocollo"', false);
        DB::table('impostazioni')->where('chiave', 'modulo_protocollo')->delete();
        Cache::flush();
        $this->assertFalse(ModuliRegistro::acceso('protocollo'));
        $this->get('/protocollo')->assertNotFound();
        $this->get('/impostazioni/moduli')->assertOk()->assertSee('id="attiva-protocollo"', false)->assertSee('da solo questo modulo non è a norma')->assertSee('struttura esterna con i requisiti AgID');
        // Chi ha già documenti protocollati, senza una scelta scritta, lo ritrova acceso. Chi lo ha spento lo tiene spento.
        $migrazione = require database_path('migrations/2027_03_07_000100_protocollo_spento_di_partenza.php');
        $migrazione->up();
        $this->assertTrue(ModuliRegistro::acceso('protocollo'));
        $this->spegni('protocollo');
        $migrazione->up();
        $this->assertFalse(ModuliRegistro::acceso('protocollo'));
        $this->put('/impostazioni/moduli/protocollo', ['acceso' => 1])->assertSessionHasNoErrors();
        $this->get('/protocollo')->assertOk();
    }

    public function test_l_installazione_avvisa_e_chiede_conferma_per_il_protocollo(): void
    {
        User::query()->where('ruolo', Ruolo::Dirigente)->update(['ruolo' => Ruolo::Vicedirigente]);
        $dati = ['--scuola' => 'Scuola Nuova', '--cognome' => 'Verdi', '--nome' => 'Anna', '--codice-fiscale' => $this->fiscale('Verdi', 'Anna', '1970-05-01', 'F')];
        $this->artisan('registro:installa', $dati + ['--moduli' => 'registro,protocollo'])->expectsOutputToContain('non è a norma')->assertSuccessful();
        $this->assertTrue(ModuliRegistro::acceso('protocollo'));
        User::query()->where('ruolo', Ruolo::Dirigente)->update(['ruolo' => Ruolo::Vicedirigente]);
        $this->artisan('registro:installa', ['--codice-fiscale' => $this->fiscale('Neri', 'Ugo', '1970-05-01')] + $dati)->doesntExpectOutputToContain('non è a norma')->assertSuccessful();
        $this->assertFalse(ModuliRegistro::acceso('protocollo'));
        $this->assertTrue(ModuliRegistro::acceso('registro'));
        // La firma digitale da sola non porta con sé il protocollo.
        User::query()->where('ruolo', Ruolo::Dirigente)->update(['ruolo' => Ruolo::Vicedirigente]);
        $this->artisan('registro:installa', ['--codice-fiscale' => $this->fiscale('Blu', 'Ada', '1970-05-01', 'F')] + $dati + ['--moduli' => 'firma'])->doesntExpectOutputToContain('non è a norma')->assertSuccessful();
        $this->assertSame([true, false], [ModuliRegistro::acceso('firma'), ModuliRegistro::acceso('protocollo')]);
    }

    public function test_senza_superiori_la_scuola_lavoro_non_si_puo_attivare(): void
    {
        Impostazione::scrivi('istituto_tipo', 'omnicomprensivo');
        $this->assertTrue(modulo('fsl'));
        Classe::query()->update(['ordine' => 'primo_grado', 'anno' => 1]);
        $this->come('dirigente');
        $this->put('/impostazioni/plessi/tipo', ['istituto_tipo' => 'comprensivo'])->assertSessionHasNoErrors()->assertSessionHas('ok', fn ($t) => str_contains($t, 'Scuola-lavoro'));
        $this->assertFalse(modulo('fsl'));
        $this->assertNotContains('fsl', ModuliRegistro::accesi());
        $this->get('/impostazioni/moduli')->assertOk()->assertDontSee('id="modulo-fsl"', false)->assertSee('id="modulo-libri"', false)->assertSee('Non compare: Scuola-lavoro');
        $this->put('/impostazioni/moduli/fsl', ['acceso' => 1])->assertSessionHasErrors('acceso');
        $this->get('/scuola-lavoro')->assertNotFound()->assertSee('Riguarda solo la secondaria di II grado')->assertDontSee('attiva il modulo');
        $this->get('/incarichi/nuovo')->assertOk()->assertDontSee('fsl_istituto');
        // Con le superiori torna com'era.
        $this->put('/impostazioni/plessi/tipo', ['istituto_tipo' => 'omnicomprensivo'])->assertSessionHasNoErrors();
        $this->assertTrue(modulo('fsl'));
        $this->get('/impostazioni/moduli')->assertSee('id="modulo-fsl"', false);
    }

    public function test_se_il_tipo_non_e_scelto_decidono_le_classi(): void
    {
        Impostazione::scrivi('istituto_tipo', '');
        Classe::query()->update(['ordine' => 'primaria', 'anno' => 1]);
        Once::flush(); // Come in una nuova pagina.
        $this->assertFalse(ModuliRegistro::adatto('fsl'));
        $this->assertTrue(ModuliRegistro::adatto('erasmus'));
        $this->assertSame(['fsl'], ModuliRegistro::superflui(['primaria', 'primo_grado']));
        $this->assertSame([], ModuliRegistro::superflui(['primaria', 'secondo_grado']));
    }

    public function test_i_moduli_che_dipendono_da_un_altro_si_spengono_con_lui(): void
    {
        $this->come('vicedirigente');
        $this->put('/impostazioni/moduli/orario', ['acceso' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(ModuliRegistro::acceso('sostituzioni'));
        $this->get('/impostazioni/moduli')->assertSee('Richiede Orario');
        $this->put('/impostazioni/moduli/sostituzioni', ['acceso' => 1])->assertSessionHasErrors('acceso');
        $this->get('/orario/generatore')->assertNotFound();
        $this->get('/orario/disposizioni')->assertNotFound();
        $this->put('/impostazioni/moduli/orario', ['acceso' => 1]);
        $this->assertTrue(ModuliRegistro::acceso('sostituzioni'));
        $this->spegni('registro');
        $this->assertFalse(ModuliRegistro::acceso('corsi'));
        $this->assertSame(['orario', 'sostituzioni'], ModuliRegistro::completa(['sostituzioni']));
    }

    /** Nelle pagine comuni non restano collegamenti verso le pagine chiuse. */
    public function test_nessun_collegamento_porta_a_un_modulo_spento(): void
    {
        $chiuse = ['registro' => '(registro|voti|agenda|scrutini|recuperi|sostegno|osservazioni|competenze|documenti|colloqui|materiali|famiglia|corsi)', 'orario' => '(orari|orario/(?!aule)|sostituzioni)', 'sostituzioni' => '(sostituzioni|orario/disposizioni)'];
        foreach ($chiuse as $m => $re) {
            $this->spegni($m);
            foreach (['dirigente', 'segreteria', 'docente.italiano', 'studente1', 'genitore1'] as $u) {
                $gestione = $this->come($u)->gestione();
                foreach (['', 'riunioni', 'circolari', 'moduli/richieste', ...($gestione ? ['classi/1', 'studenti/1', 'docenti/1', 'supplenze', 'cattedre', 'classi/1/gruppi', 'orario/aule'] : [])] as $p) {
                    preg_match_all('#href="'.preg_quote(url('/'), '#').'/'.$re.'(?:[/?\#][^"]*)?"#', $this->get("/$p")->assertOk()->getContent(), $x);
                    $this->assertSame([], array_unique($x[0]), "$u, /$p con $m spento");
                }
            }
            Impostazione::scrivi("modulo_$m", '1');
        }
    }

    public function test_senza_protocollo_i_documenti_non_prendono_il_numero_e_quelli_gia_fatti_restano(): void
    {
        $c = Circolare::whereNotNull('pubblicata_il')->where('tipo', 'circolare')->firstOrFail();
        $prima = app(Protocollo::class)->subito('circolare', $c);
        $this->assertNotNull($prima);
        $n = Registrazione::count();
        $this->spegni('protocollo');
        $altra = Circolare::whereNotNull('pubblicata_il')->whereKeyNot($c->id)->firstOrFail();
        $this->assertNull(app(Protocollo::class)->evento('comunicazione', $altra));
        $this->assertNull(app(Protocollo::class)->subito('comunicazione', $altra));
        $this->assertSame($n, Registrazione::count());
        $this->assertSame(0, app(CaselleInArrivo::class)->leggi());
        // Il PDF della circolare già protocollata si scarica ancora, e la verifica della copia stampata resta aperta.
        $this->come('dirigente');
        $this->get("/circolari/{$c->id}")->assertOk()->assertSee($prima->estremi)->assertDontSee(route('protocollo.show', $prima));
        $this->get("/circolari/{$c->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/verifica')->assertOk();
    }

    public function test_senza_protocollo_il_sito_chiede_gli_indirizzi_e_ci_porta(): void
    {
        app(Sito::class)->attiva(true);
        $this->come('vicedirigente');
        $this->get('/gestione-sito/registro')->assertOk()->assertDontSee('Indirizzi di albo e trasparenza');
        $this->put('/impostazioni/moduli/protocollo', ['acceso' => 0])->assertRedirect(route('gestione-sito.registro'));
        $this->get('/gestione-sito/registro')->assertSee('Indirizzi di albo e trasparenza');
        $this->get('/impostazioni/moduli')->assertSee('Scrivili ora');
        // Finché manca l'indirizzo la pagina del sito resta.
        $this->get(route('sito.albo'))->assertOk();
        $parti = array_fill_keys(array_keys(Sito::DAL_REGISTRO), 1);
        foreach (['javascript:alert(1)', 'albo', route('sito.albo')] as $errato) {
            $this->put('/gestione-sito/registro', ['parti' => $parti, 'esterni' => ['albo' => $errato]])->assertSessionHasErrors('esterni.albo');
        }
        $this->put('/gestione-sito/registro', ['parti' => $parti, 'esterni' => ['albo' => 'https://albo.example.org/scuola', 'trasparenza' => 'https://trasparenza.example.org']])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('sito.albo'))->assertRedirect('https://albo.example.org/scuola');
        $this->get(route('sito.trasparenza'))->assertRedirect('https://trasparenza.example.org');
        $this->assertSame([], app(Sito::class)->indirizziMancanti());
        // Riacceso il protocollo tornano le pagine del registro.
        Impostazione::scrivi('modulo_protocollo', '1');
        $this->get(route('sito.albo'))->assertOk();
    }

    public function test_sito_spento_toglie_pagine_e_minisiti_e_riacceso_torna_in_linea(): void
    {
        app(Sito::class)->attiva(true);
        $m = Minisito::where('stato', 'pubblicato')->first();
        $this->get('/')->assertOk();
        $this->spegni('sito');
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('sito.trasparenza'))->assertNotFound();
        if ($m) {
            $this->get("/minisiti/{$m->slug}")->assertNotFound();
        }
        $this->get('/orari')->assertStatus(200);
        Impostazione::scrivi('modulo_sito', '1');
        $this->get('/')->assertOk();
        $this->come('vicedirigente');
        $this->put('/gestione-sito/attivo', ['attivo' => 0])->assertRedirect();
        $this->assertFalse(app(Sito::class)->attivo());
    }

    public function test_senza_classe_virtuale_restano_i_compiti_in_agenda(): void
    {
        $e = Elemento::whereNotNull('pubblicato_il')->whereHas('eventi')->first() ?? $this->compitoInAgenda();
        $evento = $e->eventi()->firstOrFail();
        $this->come('dirigente');
        $this->get('/impostazioni/moduli')->assertSee('Lezioni, compiti, quiz e commenti non si vedono più');
        $this->put('/impostazioni/moduli/corsi', ['acceso' => 0])->assertSessionHasNoErrors();
        $this->artisan('registro:corsi')->assertSuccessful();
        $this->get('/agenda?mese='.$evento->data->format('Y-m'))->assertOk()->assertSee($evento->titolo)->assertDontSee('Apri nella classe virtuale');
        $this->come('studente1');
        $this->get('/')->assertOk()->assertDontSee(route('corsi.index'));
        $this->get("/corsi/elementi/{$e->id}")->assertNotFound();
        $this->get('/impostazioni/moduli')->assertForbidden();
        Impostazione::scrivi('modulo_corsi', '1');
        $this->get("/corsi/elementi/{$e->id}")->assertOk();
    }

    private function compitoInAgenda(): Elemento
    {
        $this->come('docente.italiano');
        $this->post('/corsi/1/elementi', ['tipo' => 'compito', 'titolo' => 'Tema sul viaggio', 'scadenza' => '2026-12-15T18:00', 'agenda' => 'compito', 'pubblica' => 'ora', 'destinatari' => 'tutti', 'da_consegnare' => 1])->assertSessionHasNoErrors();

        return Elemento::latest('id')->first();
    }

    public function test_un_elezione_in_corso_non_si_spegne(): void
    {
        $e = Elezione::firstOrFail();
        $e->forceFill(['stato' => 'indetta'])->saveQuietly();
        $this->come('dirigente');
        $this->put('/impostazioni/moduli/elezioni', ['acceso' => 0])->assertSessionHasErrors('acceso');
        $this->assertTrue(ModuliRegistro::acceso('elezioni'));
        Elezione::query()->update(['stato' => 'proclamata']);
        $this->put('/impostazioni/moduli/elezioni', ['acceso' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(ModuliRegistro::acceso('elezioni'));
        auth()->logout();
        $this->get('/elezioni/seggio')->assertNotFound();
    }

    public function test_senza_pcto_le_ore_delle_attivita_non_si_perdono_e_gli_incarichi_spariscono(): void
    {
        $a = Attivita::whereNotNull('referente_id')->firstOrFail();
        $a->update(['fsl_modo' => 'presenza']);
        $this->spegni('fsl');
        $this->come('dirigente');
        $this->get("/attivita/{$a->id}/modifica")->assertOk()->assertDontSee('fsl_modo');
        $this->put("/attivita/{$a->id}", ['titolo' => 'Titolo nuovo', 'referente_id' => $a->referente_id, 'dal' => $a->dal->format('Y-m-d'), 'al' => $a->al->format('Y-m-d'), 'soglia' => 75])->assertSessionHasNoErrors();
        $this->assertSame(['Titolo nuovo', 'presenza'], [$a->fresh()->titolo, $a->fresh()->fsl_modo]);
        $this->get('/incarichi/nuovo')->assertDontSee('Referente FSL')->assertSee('Web: cura il sito');
        $this->assertFalse(auth()->user()->vedeFsl(Alunno::first()));
    }
}
