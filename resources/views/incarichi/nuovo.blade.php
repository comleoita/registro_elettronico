<x-layout titolo="Nuovo incarico" :percorso="['Incarichi e rappresentanti' => route('incarichi.index')]">
    <form class="row align-items-end"><x-scelta nome="tipo" etichetta="Incarico" :opzioni="$tipi" :valore="$tipo" vuoto="Scegli" col="col-md-4" data-invia />
        @if ($diClasse)<x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->nome_completo])" :valore="$classe?->id" vuoto="Scegli" col="col-md-4" data-invia />@endif
        @if ($tipo)<x-campo nome="q" etichetta="Cerca per nome" :valore="$q" col="col-md-2" />@endif<div class="col-md-2 mb-4"><button class="btn btn-outline-primary btn-sm">{{ $tipo ? 'Cerca' : 'Avanti' }}</button></div></form>
    @if ($persone !== null)
        <form method="post" action="{{ route('incarichi.store') }}">@csrf<input type="hidden" name="tipo" value="{{ $tipo }}">@if ($classe)<input type="hidden" name="classe_id" value="{{ $classe->id }}">@endif
            <x-scheda titolo="Persone">
                @if ($tipo === 'responsabile_bes')<p>Potrà vedere e gestire PEI, PDP e gli altri documenti nel fascicolo di tutti gli studenti. Non riceve altri permessi.</p>@endif
                @if ($tipo === 'fsl_istituto')<p>Gestirà le ore di formazione scuola-lavoro (ex PCTO) di tutte le classi, i percorsi, le strutture e le convenzioni.</p>@endif
                @if ($tipo === 'fsl_classe')<p>Gestirà le ore e i percorsi di formazione scuola-lavoro (ex PCTO) di questa classe, come il coordinatore.</p>@endif
                @if ($tipo === 'erasmus')<p>Gestirà progetti Erasmus+ ed eTwinning, selezioni, mobilità, documenti e conti. Se ne possono nominare più di uno.</p>@endif
                @if ($tipo === 'mensa')<p>Gestirà iscritti, diete con i certificati, menu, foglio per la cucina e conteggi dei pasti. Se ne possono nominare più di uno.</p>@endif
                @if ($tipo === 'scioperi')<p>Vedrà le risposte del personale e chi ha scioperato, e preparerà la giornata al posto del dirigente. Sono dati riservati: dallo a poche persone.</p>@endif
                @if ($tipo === 'sub_consegnatario')<p>Vedrà solo i beni inventariati delle aule del suo plesso e potrà inviare segnalazioni al DSGA.</p><div class="row"><x-scelta nome="sede" etichetta="Plesso" :opzioni="\App\Models\Plesso::scelte()" vuoto="Scegli" required /></div>@endif
                @if ($persone->isEmpty())<p class="mb-0">Nessuna persona trovata. Servono un'utenza attiva e il ruolo adatto{{ $classe ? ', con iscrizione in questa classe' : '' }}.</p>@else
                <fieldset class="scelta-alunni mb-4"><legend class="visually-hidden">Persone</legend>@foreach ($persone->take(60) as $p)<label><input type="checkbox" name="persone[]" value="{{ $p->id }}" @checked(in_array($p->id, (array) old('persone', [])))> {{ $p->nominativo }}@if ($p->alunno?->classe && ! $classe) <small class="text-secondary">{{ $p->alunno->classe->nome }}</small>@endif @if (count(\App\Models\Incarico::TIPI[$tipo][1]) > 1) <small class="text-secondary">{{ $p->ruolo->etichetta() }}</small>@endif</label>@endforeach</fieldset>
                @if ($persone->count() > 60)<p class="small text-secondary">Sono mostrate le prime 60 persone: cerca per nome per trovare le altre.</p>@endif
                @if ($tipo === 'altro')<div class="row"><x-campo nome="titolo" etichetta="Nome dell'incarico" maxlength="150" list="titoli-incarico" aiuto="Per esempio: Referente per il teatro. Non dà permessi in più nel registro." col="col-12" required /><datalist id="titoli-incarico">@foreach ($titoli as $t)<option value="{{ $t }}">@endforeach</datalist></div>@endif
                <div class="row"><x-campo nome="dal" etichetta="Dal" tipo="date" :valore="today()" col="col-md-3" required /><x-campo nome="al" etichetta="Al" tipo="date" col="col-md-3" :aiuto="\App\Models\Incarico::TIPI[$tipo][3] ? 'Vuoto: finché non lo chiudi.' : 'Vuoto: per tutto l\'anno scolastico.'" /><x-campo nome="note" etichetta="Note" maxlength="200" /></div>
                <fieldset class="mb-4"><legend class="h6">Decreto di nomina</legend><div class="row"><x-modello tipo="decreto_incarico" /><x-spunta nome="invia" etichetta="Invia il decreto alla persona nominata" :valore="old('_token') ? old('invia') : true" col="col-12" />@if (modulo('protocollo'))<x-spunta nome="protocolla" etichetta="Protocolla il decreto" :valore="old('_token') ? old('protocolla') : $protocolla" col="col-12" />@endif</div></fieldset>
                <button class="btn btn-primary btn-sm">Assegna l'incarico</button>@endif
            </x-scheda></form>
    @endif
</x-layout>
