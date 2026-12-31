@php($u = auth()->user())
<x-corso :corso="$corso" scheda="persone" :gestisce="$gestisce">
    @if ($gestisce && $corso->libero())<p class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-collega">Aggiungi un collega</button>
        <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-classi">Aggiungi classi</button>
        <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-studente">Aggiungi uno studente</button></p>@endif
    <section class="corso-gruppo"><h2 class="h5">Docenti</h2>
        <ul class="corso-persone">
            @foreach ($docenti as $d)<li><span>{{ $d->user->nominativo }}@if ($d->sostegno) <small>sostegno</small>@elseif ($d->supplente) <small>supplente</small>@endif</span>
                @if ($gestisce && $corso->libero())<x-azione :url="route('corsi.persone.togli', $corso)" metodo="delete" :dati="['persona' => $corso->persone->firstWhere('user_id', $d->user->id)->id]" :conferma="'Togliere '.$d->user->nominativo.' dal corso?'" classe="btn btn-link btn-xs">Togli</x-azione>@endif</li>@endforeach
            @foreach ($corso->persone->where('ruolo', 'partecipante')->load('user') as $p)<li><span>{{ $p->user?->nominativo }} <small>partecipante</small></span>
                @if ($gestisce)<x-azione :url="route('corsi.persone.togli', $corso)" metodo="delete" :dati="['persona' => $p->id]" conferma="Togliere la persona dal corso?" classe="btn btn-link btn-xs">Togli</x-azione>@endif</li>@endforeach
        </ul></section>
    @if ($dirigenti->isNotEmpty())<section class="corso-gruppo"><h2 class="h5">Dirigenza</h2><ul class="corso-persone">
        @foreach ($dirigenti as $d)<li><span>{{ $d->nominativo }} <small>{{ $d->dirigente() ? 'dirigente scolastico' : 'vicedirigente' }}</small></span></li>@endforeach</ul></section>@endif
    @if ($corso->libero() && ($corso->classi->isNotEmpty() || $corso->attivita))
        <section class="corso-gruppo"><h2 class="h5">Classi e attività</h2><ul class="corso-persone">
            @foreach ($corso->classi as $c)<li><span>{{ $c->nome_completo }}</span>@if ($gestisce)<x-azione :url="route('corsi.persone.togli', $corso)" metodo="delete" :dati="['classe' => $c->id]" conferma="Togliere la classe dal corso?" classe="btn btn-link btn-xs">Togli</x-azione>@endif</li>@endforeach
            @if ($corso->attivita)<li><span>{{ $corso->attivita->titolo }} <small>iscritti all'attività</small></span></li>@endif
        </ul></section>
    @endif
    @if ($alunni->isNotEmpty())
        <section class="corso-gruppo"><h2 class="h5">Studenti <span class="corso-conta">{{ $alunni->count() }}</span></h2>
            @php($singoli = $corso->persone->whereNotNull('alunno_id')->keyBy('alunno_id'))
            <ul class="corso-persone a-colonne">@foreach ($alunni as $a)<li><span>{{ $a->nominativo }}</span>@if ($gestisce && $singoli->has($a->id))<x-azione :url="route('corsi.persone.togli', $corso)" metodo="delete" :dati="['persona' => $singoli[$a->id]->id]" :conferma="'Togliere '.$a->nominativo.' dal corso?'" classe="btn btn-link btn-xs">Togli</x-azione>@endif</li>@endforeach</ul></section>
    @endif
    @if ($gestisce && $alunni->isNotEmpty())
        <section class="corso-gruppo"><header><h2 class="h5">Gruppi di lavoro</h2><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-gruppo" data-dati="{{ json_encode(['campi' => ['nome' => '', 'alunni[]' => []]]) }}">Nuovo gruppo</button></header>
            <p class="text-secondary">Servono per assegnare materiali e compiti diversi. Gli studenti non vedono né i gruppi né i loro nomi.</p>
            <ul class="corso-persone">@foreach ($gruppi as $g)<li><span><strong>{{ $g->nome }}</strong><br><small>{{ $g->alunni->map->nominativo->join(', ') }}</small></span><span>
                <button type="button" class="btn btn-link btn-xs" data-modale="#modale-gruppo-modifica" data-dati="{{ json_encode(['azione' => route('corsi.gruppi.aggiorna', $g), 'campi' => ['nome' => $g->nome, 'alunni[]' => $g->alunni->pluck('id')->map(strval(...))->all()]]) }}">Modifica</button>
                <x-azione :url="route('corsi.gruppi.elimina', $g)" metodo="delete" conferma="Eliminare il gruppo?" classe="btn btn-link btn-xs">Elimina</x-azione></span></li>@endforeach</ul></section>
        @foreach (['modale-gruppo' => ['Nuovo gruppo', route('corsi.gruppi.crea', $corso), 'post'], 'modale-gruppo-modifica' => ['Modifica gruppo', route('corsi.gruppi.crea', $corso), 'put']] as $id => [$titolo, $url, $metodo])
            <x-modale :id="$id" :titolo="$titolo" :azione="$url" :metodo="$metodo"><x-campo nome="nome" etichetta="Nome" col="col-12" maxlength="60" required />
                <div class="col-12 corso-scelta-alunni">@foreach ($alunni as $a)<label><input type="checkbox" name="alunni[]" value="{{ $a->id }}"> {{ $a->nominativo }}</label>@endforeach</div></x-modale>
        @endforeach
    @endif
    @if ($gestisce && $corso->libero())
        <x-modale id="modale-collega" titolo="Aggiungi un collega" :azione="route('corsi.persone.aggiungi', $corso)" salva="Aggiungi"><x-scelta nome="user_id" etichetta="Docente" :opzioni="$docentiScuola" vuoto="Scegli" col="col-12" required /><x-scelta nome="ruolo" etichetta="Ruolo" :opzioni="\App\Models\Corsi\Persona::RUOLI" col="col-12" aiuto="Un partecipante legge e commenta, per esempio in un corso di dipartimento." /></x-modale>
        <x-modale id="modale-classi" titolo="Aggiungi classi" :azione="route('corsi.persone.aggiungi', $corso)" salva="Aggiungi"><div class="col-12 corso-scelta-alunni">@foreach ($classi as $c)<label><input type="checkbox" name="classi[]" value="{{ $c->id }}"> {{ $c->nome }}</label>@endforeach</div></x-modale>
        <x-modale id="modale-studente" titolo="Aggiungi uno studente" :azione="route('corsi.persone.aggiungi', $corso)" salva="Aggiungi"><x-campo nome="studente" etichetta="Cognome e nome" col="col-12" required /></x-modale>
    @endif
    @if ($corso->libero() && $corso->insegna($u) && $corso->anno_scolastico_id === anno_corrente()?->id)
        <p class="mt-4"><x-azione :url="route('corsi.archivia', $corso)" classe="btn btn-outline-primary btn-xs">{{ $corso->archiviato_il ? 'Riapri il corso' : 'Archivia il corso' }}</x-azione>
            @if ($gestisce)<x-azione :url="route('corsi.elimina', $corso)" metodo="delete" conferma="Eliminare il corso con tutti i suoi contenuti?" classe="btn btn-outline-danger btn-xs">Elimina il corso</x-azione>@endif</p>
    @endif
</x-corso>
