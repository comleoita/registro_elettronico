@php($fare = collect($record)->whereIn('stato', ['crea', 'cambia'])->isNotEmpty())
<x-layout titolo="Modifiche su Cloudflare" :percorso="['Dominio della scuola' => route('impostazioni.dominio')]">
    <x-scheda :titolo="$zona"><form method="post" action="{{ route('impostazioni.dominio.applica') }}">@csrf
        <div class="table-responsive"><table class="table"><caption class="visually-hidden">Record da creare o cambiare</caption><thead><tr><th scope="col">Nome</th><th scope="col">Adesso</th><th scope="col">Dopo</th><th scope="col">Che cosa succede</th></tr></thead><tbody>
            @foreach ($record as $r)<tr><td><code>{{ $r['nome'] }}</code><br><small>{{ $r['perche'] }}</small></td><td>@forelse ($r['ora'] as $o)<code>{{ $o }}</code><br>@empty Non c'è @endforelse</td><td><code>A {{ $r['valore'] }}</code></td><td>
                @switch($r['stato'])
                    @case('crea')Si crea<input type="hidden" name="crea[]" value="{{ $r['nome'] }}">@break
                    @case('presente')Già a posto @break
                    @case('cambia')<x-spunta nome="sostituisci[]" :etichetta="'Sostituisci '.$r['nome']" :val="$r['chiave']" aiuto="Quello che oggi si apre da questo nome smetterà di funzionare." col="" />@break
                    @default Da sistemare a mano su Cloudflare: ci sono più record o un indirizzo IPv6. Il registro non li tocca.
                @endswitch
            </td></tr>@endforeach
        </tbody></table></div>
        <p>Gli altri record del dominio, posta compresa, non cambiano. I nuovi hanno la nuvola grigia (solo DNS), necessaria per la CNS.</p>
        @if ($caa)<div class="alert alert-warning">Il dominio ha record CAA che non comprendono Let's Encrypt. Se userai i suoi certificati gratuiti, aggiungi <code>letsencrypt.org</code> ai CAA.</div>@endif
        <div class="d-flex flex-wrap gap-2">@if ($fare)<button class="btn btn-primary btn-sm">Applica su Cloudflare</button>@else<button class="btn btn-primary btn-sm">Fine</button>@endif<a class="btn btn-outline-primary btn-sm" href="{{ route('impostazioni.dominio') }}">Annulla</a></div>
    </form></x-scheda>
</x-layout>
