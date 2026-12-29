<x-layout titolo="Mensa">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('mensa.menu') }}">Menu della mensa</a> </x-slot:azioni>
    @if ($piatto)<x-scheda titolo="Oggi a mensa"><p class="mb-1">{!! nl2br(e($piatto->piatti)) !!}</p>@if ($piatto->allergeni)<p class="small text-secondary mb-0">Allergeni: {{ $piatto->nomi_allergeni }}</p>@endif</x-scheda>@endif
    <div class="row">
        @forelse ($figli as $f)
            @php($i = $iscrizioni[$f->id] ?? null)
            <div class="col-md-6"><x-scheda :titolo="$f->nome">
                @if ($i)
                    <p>Iscritto alla mensa: {{ $i->giorni_testo }}@if ($i->da_casa), con pasto da casa @endif.</p>
                    @if (in_array($f->id, $disdetti))<p><span class="stato mensa-attesa">Oggi il pasto è disdetto</span></p>@endif
                @else
                    <p>Non risulta iscritto alla mensa. Per iscriverlo rivolgiti alla segreteria.</p>
                @endif
                <a class="btn btn-primary btn-sm" href="{{ route('mensa.alunno', $f) }}">Pasti, disdette e diete</a>
            </x-scheda></div>
        @empty
            <p>Nessun alunno collegato a questa utenza.</p>
        @endforelse
    </div>
</x-layout>
