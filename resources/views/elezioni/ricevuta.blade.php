<x-layout titolo="Voto registrato">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-6"><x-scheda class="text-center">
        <p class="h4">Grazie, il voto è nell'urna.</p>
        <p><strong>{{ $nome }}</strong><br>{{ $e->titolo }}, {{ $c->in_frase }}{{ $c->classe ? ' '.$c->classe->nome : '' }}</p>
        <p class="small">Questa pagina conferma che hai votato. La tua scelta è segreta e non viene mostrata.</p>
        <a class="btn btn-primary" href="{{ $seggio ? route('elezioni.seggio') : route('elezioni.index') }}">Fine</a>
    </x-scheda></div></div>
</x-layout>
