{{-- Messaggio che accompagna la convocazione. Con JavaScript la scelta compila oggetto e testo. --}}
@if ($messaggi->isNotEmpty())<x-scelta nome="modello_messaggio" etichetta="Messaggio pronto" :opzioni="$messaggi->pluck('nome', 'id')" vuoto="Scrivi tu" col="col-12" data-messaggio :data-testi="json_encode($messaggi->mapWithKeys(fn ($m) => [$m->id => [$m->oggetto, $m->testo]]))" />@endif
<x-campo nome="oggetto" etichetta="Oggetto dell'avviso" maxlength="150" col="col-12" aiuto="Vuoto: titolo della riunione." />
<x-area nome="messaggio" etichetta="Testo dell'avviso" righe="3" maxlength="480" aiuto="Puoi usare [titolo], [classe], [materia], [luogo], [aula], [data] e [orario]. Vuoto: data, ora e luogo." />
