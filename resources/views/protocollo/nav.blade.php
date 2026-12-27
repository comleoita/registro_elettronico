@can('protocollo')
<nav class="schede-sito" aria-label="Protocollo"><ul>
    @foreach (['index' => ['Da fare', 'index'], 'posta' => ['Posta', 'posta*'], 'registro' => ['Registro', 'registro'], 'pubblicazioni' => ['Albo e trasparenza', 'pubblicazioni*'], 'fascicoli.index' => ['Fascicoli', 'fascicoli.*'], 'impostazioni.index' => ['Impostazioni', 'impostazioni.*']] as $r => [$n, $attiva])<li><a href="{{ route('protocollo.'.$r) }}" @if (request()->routeIs("protocollo.$attiva")) aria-current="page" @endif>{{ $n }}</a></li>@endforeach
</ul></nav>
@endcan
