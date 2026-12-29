<?php

namespace App\Http\Controllers;

use App\Models\Impostazione;
use App\Models\Materia;
use App\Models\ObiettivoApprendimento;
use App\Services\Obiettivi;
use Illuminate\Http\Request;

/** Obiettivi di apprendimento della primaria, divisi per anno di corso e disciplina. */
class ObiettiviController extends Controller
{
    public function __construct(private Obiettivi $obiettivi) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $this->consenti($this->obiettivi->vede($u));
        $anno = min(5, max(1, $request->integer('anno') ?: ($this->obiettivi->anni($u)->first() ?? 1)));

        return view('scrutini.obiettivi', [
            'anno' => $anno, 'materie' => $this->obiettivi->materie($anno), 'attivi' => Obiettivi::inPagella(), 'servizio' => $this->obiettivi,
            'scritti' => ObiettivoApprendimento::where('anno', $anno)->get()->keyBy('materia_id'),
        ]);
    }

    public function update(Request $request, int $anno, Materia $materia)
    {
        $this->consenti($this->obiettivi->vede($request->user()) && $this->obiettivi->scrive($request->user(), $materia, $anno));
        abort_unless(Obiettivi::ammessa($materia), 422, 'Per questa materia gli obiettivi non si riportano.');
        $regola = ['nullable', 'string', 'max:3000', function ($campo, $testo, $no) {
            $righe = ObiettivoApprendimento::righe($testo);
            if (count($righe) > Obiettivi::MASSIMO) {
                $no('Scrivi al massimo '.Obiettivi::MASSIMO.' obiettivi, uno per riga.');
            } elseif (array_filter($righe, fn ($r) => mb_strlen($r) > Obiettivi::LUNGHEZZA)) {
                $no('Ogni obiettivo può avere al massimo '.Obiettivi::LUNGHEZZA.' caratteri.');
            }
        }];
        $dati = array_map(fn ($t) => implode("\n", ObiettivoApprendimento::righe($t)) ?: null, $request->validate(['intermedi' => $regola, 'finali' => $regola]) + ['intermedi' => null, 'finali' => null]);
        $chiave = ['materia_id' => $materia->id, 'anno' => $anno];
        array_filter($dati) ? ObiettivoApprendimento::updateOrCreate($chiave, $dati) : ObiettivoApprendimento::where($chiave)->get()->each->delete();

        return $this->fatto("Obiettivi di {$materia->nome} salvati.", 'scrutini.obiettivi', ['anno' => $anno]);
    }

    /** Riportarli è una scelta della scuola: decide la dirigenza. */
    public function attiva(Request $request)
    {
        $this->consenti($request->user()->dirigenza());
        $si = $request->boolean('attivi');
        Impostazione::scrivi('obiettivi_pagella', $si ? '1' : '0');

        return $this->fatto($si ? 'Gli obiettivi compaiono nelle pagelle della primaria.' : 'Gli obiettivi non compaiono più nelle nuove pagelle.');
    }
}
