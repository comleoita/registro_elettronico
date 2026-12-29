<x-layout titolo="Magazzino">
    <x-slot:azioni>@can('dirigenza')<a class="btn btn-outline-primary btn-sm" href="{{ route('incarichi.index', ['tipo' => 'magazzino']) }}">Addetti</a>@endcan <a class="btn btn-primary btn-sm" href="{{ route('magazzino.richieste.nuova') }}">Chiedi materiale</a></x-slot:azioni>
    @include('magazzino.cercatore', ['fuoco' => true])
    <div class="numeri">@foreach ($numeri as $n => [$v, $url])<div><strong>{{ $v }}</strong><a href="{{ $url }}">{{ $n }}</a></div>@endforeach</div>
    @if ($cessati->isNotEmpty())<x-scheda titolo="Beni da farsi restituire"><p>Queste persone non risultano più in servizio.</p><ul class="da-fare">@foreach ($cessati as $a)<li><a href="{{ route('magazzino.affidamenti.show', $a) }}">{{ $a->persona }}</a>: {{ $a->fuori === 1 ? 'un bene' : $a->fuori.' beni' }}, dal {{ $a->dal->format('d/m/Y') }}</li>@endforeach</ul></x-scheda>@endif
    <div class="row">
        <div class="col-lg-6">
            @foreach (['Richieste da decidere' => $attesa, 'Da consegnare' => $consegnare] as $titolo => $elenco)
                <x-scheda :titolo="$titolo"><ul class="da-fare">@forelse ($elenco as $r)<li><a href="{{ route('magazzino.richieste.show', $r) }}">{{ $r->richiedente }}</a>: {{ $r->righe_count === 1 ? 'un articolo' : $r->righe_count.' articoli' }}{{ $r->destinazione ? ', per '.$r->destinazione : '' }} <small class="text-secondary">{{ $r->created_at->format('d/m/Y') }}</small></li>@empty<li>Niente da fare.</li>@endforelse</ul></x-scheda>
            @endforeach
        </div>
        <div class="col-lg-6"><x-scheda titolo="Sotto scorta"><ul class="da-fare">@forelse ($scorte as $a)<li><a href="{{ route('magazzino.articoli.show', $a) }}">{{ $a->nome }}</a>: {{ $a->giacenza }} su {{ $a->scorta_minima }} {{ $a->unita }}</li>@empty<li>Le scorte bastano.</li>@endforelse</ul></x-scheda></div>
    </div>
</x-layout>
