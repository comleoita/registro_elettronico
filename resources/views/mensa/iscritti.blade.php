<x-layout titolo="Iscritti alla mensa" :percorso="['Mensa' => route('mensa.index')]">
    <form class="row align-items-end"><x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->nome.' ('.($conteggi[$c->id] ?? 0).')'])" :valore="$classe?->id" vuoto="Scegli la classe" col="col-md-4" data-invia /><div class="col-md-2 mb-4"><button class="btn btn-outline-primary btn-sm">Apri</button></div></form>
    @if ($classe)
        <form method="post" action="{{ route('mensa.iscrivi') }}" data-mensa-scelta>@csrf <input type="hidden" name="classe_id" value="{{ $classe->id }}">
            <x-scheda :titolo="$classe->nome">
                <p><label class="mensa-tutti"><input type="checkbox" data-mensa-tutti> Tutta la classe</label></p>
                <x-tabella :colonne="['Alunno', 'Iscrizione', 'Scheda mensa']" vuoto="La classe non ha studenti.">
                    @foreach ($alunni as $a)
                        @php($i = $iscrizioni[$a->id] ?? null)
                        <tr><td><label class="mensa-tutti"><input type="checkbox" name="alunni[]" value="{{ $a->id }}" @checked(in_array($a->id, (array) old('alunni', [])))> {{ $a->nominativo }}</label></td>
                            <td>@if ($i){{ $i->giorni_testo }}, dal {{ $i->dal->format('d/m/Y') }}@if ($i->al) al {{ $i->al->format('d/m/Y') }}@endif @if ($i->da_casa)<br><small>pasto da casa</small>@endif @if ($i->fascia)<br><small>{{ $i->fascia->nome }}</small>@endif @else<span class="text-secondary">Non iscritto</span>@endif</td>
                            <td><a href="{{ route('mensa.alunno', $a) }}">Apri<span class="visually-hidden"> la scheda di {{ $a->nominativo }}</span></a></td></tr>
                    @endforeach
                </x-tabella>
            </x-scheda>
            <x-scheda titolo="Iscrivi gli alunni scelti">
                <fieldset class="mb-4"><legend class="h6">Giorni</legend><div class="mensa-giorni">@foreach (\App\Models\Mensa\Iscrizione::GIORNI as $n => $g)<label><input type="checkbox" name="giorni[]" value="{{ $n }}" @checked(in_array($n, (array) old('giorni', [1, 2, 3, 4, 5])))> {{ ucfirst($g) }}</label>@endforeach</div></fieldset>
                <div class="row">
                    <x-campo nome="dal" etichetta="Dal" tipo="date" :valore="today()" col="col-md-3" />
                    <x-campo nome="al" etichetta="Al (facoltativo)" tipo="date" col="col-md-3" />
                    @if ($fasce->isNotEmpty())<x-scelta nome="fascia_id" etichetta="Fascia di prezzo" :opzioni="$fasce" vuoto="Prezzo generale" col="col-md-3" />@endif
                    <x-spunta nome="da_casa" etichetta="Pasto portato da casa" col="col-12" />
                </div>
                <button class="btn btn-primary btn-sm" name="azione" value="iscrivi">Salva l'iscrizione</button>
                <button class="btn btn-outline-primary btn-sm" name="azione" value="togli">Togli dalla mensa</button>
            </x-scheda>
        </form>
    @else
        <p>Scegli una classe per iscrivere tutti o solo alcuni alunni. Fra parentesi quanti sono già iscritti.</p>
    @endif
</x-layout>
