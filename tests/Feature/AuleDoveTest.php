<?php

namespace Tests\Feature;

use App\Models\Attivita;
use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Aule\Piano;
use App\Models\Classe;
use App\Models\Incontro;
use App\Models\Sito\Contenuto;
use App\Services\Sito;
use Tests\SenzaDisegno;
use Tests\TestCase;

class AuleDoveTest extends TestCase
{
    use SenzaDisegno;

    private Piano $piano;

    private Aula $magna;

    private Aula $chiusa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->togliDisegno();
        $this->piano = Edificio::create(['nome' => 'Edificio Prova'])->piani()->create(['nome' => 'Piano Prova', 'livello' => 1]);
        $q = fn ($x) => [[$x, 0], [$x + 8, 0], [$x + 8, 6], [$x, 6]];
        $this->magna = Aula::create(['nome' => 'Aula Mimosa', 'tipo' => 'altro', 'posti' => 90, 'pubblica' => true]);
        $this->chiusa = Aula::create(['nome' => 'Aula Segreta', 'tipo' => 'aula']);
        Classe::correnti()->first()->update(['aula_id' => $this->magna->id]);
        foreach ([['altro', null, $this->magna->id], ['aula', 'Nome riservato', $this->chiusa->id], ['tecnico', 'Centrale allarme', null], ['ufficio', 'Ufficio paghe', null], ['scala', 'Scala verso archivio', null], ['perimetro', null, null]] as $i => [$tipo, $nome, $aula]) {
            $this->piano->spazi()->create(['tipo' => $tipo, 'nome' => $nome, 'aula_id' => $aula, 'punti' => $q($i * 8)]);
        }
        app(Sito::class)->attiva(true);
    }

    public function test_agli_esterni_arriva_solo_cio_che_e_pubblico(): void
    {
        $classe = Classe::correnti()->first()->nome;
        foreach ([[], ['q' => 'mimosa'], ['aula' => $this->magna->id], ['piano' => $this->piano->id], ['q' => 'segreta'], ['q' => 'allarme']] as $dati) {
            $r = $this->get(route('sito.dove', $dati))->assertOk();
            foreach (['Aula Segreta', 'Nome riservato', 'allarme', 'Centrale', 'paghe', 'archivio', $classe] as $no) {
                if (mb_strtolower($no) !== ($dati['q'] ?? '')) {
                    $r->assertDontSee($no);
                }
            }
        }
        $this->get(route('sito.dove', ['aula' => $this->magna->id]))->assertSee('Aula Mimosa')->assertSee('Piano Prova')->assertSee('90')->assertSee('La scala più vicina');
        $this->get(route('sito.dove', ['aula' => $this->chiusa->id]))->assertNotFound();
        $this->get(route('sito.home'))->assertSee('la-scuola/dove-si-trova');
        $this->get(route('sito.mappa'))->assertSee('dove-si-trova');
        // Chi ha fatto l'accesso, sul sito vede comunque la pagina degli esterni.
        $this->come('segreteria');
        $this->get(route('sito.dove'))->assertOk()->assertDontSee('Aula Segreta');
    }

    public function test_senza_aule_pubbliche_o_con_la_parte_spenta_la_pagina_non_esiste(): void
    {
        $this->magna->update(['pubblica' => false]);
        $this->get(route('sito.dove'))->assertNotFound();
        $this->get(route('aule.dove'))->assertRedirect(route('login'));
        $this->get(route('sito.home'))->assertDontSee('dove-si-trova');
        $this->magna->update(['pubblica' => true]);
        app(Sito::class)->imposta('aule', false);
        $this->get(route('sito.dove'))->assertNotFound();
    }

    public function test_senza_sito_la_ricerca_resta_raggiungibile(): void
    {
        app(Sito::class)->attiva(false);
        $this->get(route('aule.dove'))->assertOk()->assertSee('Aula Mimosa')->assertDontSee('Aula Segreta');
        $this->get(route('login'))->assertSee('dove-si-trova');
        app(Sito::class)->attiva(true);
        $this->get(route('aule.dove', ['q' => 'mimosa']))->assertRedirect(route('sito.dove', ['q' => 'mimosa']));
    }

    public function test_nel_registro_ognuno_vede_secondo_il_suo_ruolo(): void
    {
        $classe = Classe::correnti()->first()->nome;
        $this->come('studente1');
        $this->get(route('aule.dove', ['aula' => $this->magna->id]))->assertOk()->assertDontSee('allarme')->assertDontSee('<dt>Classe</dt>', false);
        $this->get(route('aule.dove', ['q' => 'segreta']))->assertOk()->assertSee('paghe');
        $this->get(route('home'))->assertSee('Dove si trova');
        $this->come('docente.italiano');
        $this->get(route('aule.dove', ['aula' => $this->magna->id]))->assertOk()->assertSee('allarme')->assertSee($classe);
    }

    public function test_si_vedono_solo_gli_eventi_gia_pubblici(): void
    {
        $luogo = Contenuto::create(['tipo' => 'luogo', 'titolo' => 'Aula Mimosa', 'stato' => 'pubblicato']);
        $evento = fn (string $t, array $x = []) => Contenuto::create($x + ['tipo' => 'evento', 'titolo' => $t, 'stato' => 'pubblicato', 'inizio' => now()->addDays(3), 'dati' => ['luogo' => $luogo->id]]);
        $evento('Concerto aperto');
        $evento('Evento in bozza', ['stato' => 'bozza']);
        $evento('Evento per il personale', ['visibilita' => 'personale']);
        $evento('Evento passato', ['inizio' => now()->subDays(3)]);
        $attivita = Attivita::first();
        $attivita->update(['sul_sito' => false, 'titolo' => 'Corso di ceramica']);
        Incontro::create(['attivita_id' => $attivita->id, 'data' => today()->addDays(2), 'inizio' => '15:00', 'fine' => '17:00', 'aula_id' => $this->magna->id]);
        $url = route('sito.dove', ['aula' => $this->magna->id]);
        $this->get($url)->assertSee('Concerto aperto')->assertDontSee('in bozza')->assertDontSee('per il personale')->assertDontSee('Evento passato')->assertDontSee('Corso di ceramica');
        $attivita->update(['sul_sito' => true]);
        $this->get($url)->assertSee('Corso di ceramica')->assertSee('dalle 15:00');
        $this->come('segreteria');
        $this->get(route('aule.dove', ['aula' => $this->magna->id]))->assertSee('Concerto aperto')->assertDontSee('per il personale');
    }

    public function test_solo_la_dirigenza_rende_pubblica_un_aula(): void
    {
        $dati = ['mostra' => 1, 'pubblica' => [$this->chiusa->id => 1]];
        $this->come('segreteria');
        $this->get(route('aule.esterni'))->assertOk()->assertSee('Aula Segreta');
        $this->put(route('aule.esterni.salva'), $dati)->assertForbidden();
        $this->come('dirigente');
        $this->put(route('aule.esterni.salva'), $dati)->assertSessionHasNoErrors();
        $this->assertTrue($this->chiusa->fresh()->pubblica);
        $this->assertFalse($this->magna->fresh()->pubblica);
    }
}
