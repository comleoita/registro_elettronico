<x-layout titolo="Nuovo corso" :percorso="['Classe virtuale' => route('corsi.index')]">
    <p>I corsi delle tue classi ci sono già. Qui ne crei uno diverso: per più classi, un'attività extrascolastica o un dipartimento.</p>
    <x-scheda><form method="post" action="{{ route('corsi.salva') }}">@csrf<div class="row">
        <x-campo nome="titolo" etichetta="Nome del corso" maxlength="120" required /><x-campo nome="descrizione" etichetta="Descrizione breve" maxlength="255" />
        @if ($attivita->isNotEmpty())<x-scelta nome="attivita_id" etichetta="Iscritti di un'attività extrascolastica" :opzioni="$attivita->pluck('titolo', 'id')" vuoto="Nessuna" aiuto="Chi è iscritto all'attività entra nel corso da solo." />@endif
        @if ($classi->isNotEmpty())<fieldset class="col-12 mb-4"><legend class="h6">Classi intere</legend><div class="corso-scelta-alunni">@foreach ($classi as $c)<label><input type="checkbox" name="classi[]" value="{{ $c->id }}" @checked(in_array((string) $c->id, (array) old('classi'), true))> {{ $c->nome }}</label>@endforeach</div></fieldset>@endif
    </div><button class="btn btn-primary btn-sm">Crea il corso</button></form></x-scheda>
</x-layout>
