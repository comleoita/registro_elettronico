<x-layout titolo="Scarto" :percorso="['Protocollo' => route('protocollo.index'), 'Impostazioni' => route('protocollo.impostazioni.index')]">
    <div class="alert alert-warning">I documenti di una scuola si eliminano solo con l'autorizzazione della Soprintendenza archivistica. Il registro prepara l'elenco, aspetta l'autorizzazione e poi elimina i file: numero, oggetto e impronta restano.</div>
    @unless ($scarti->contains(fn ($s) => in_array($s->stato, ['proposta', 'inviata', 'autorizzata'], true)))
        <x-scheda titolo="Nuova proposta"><form method="post" action="{{ route('protocollo.impostazioni.scarti.crea') }}">@csrf<div class="row"><x-campo nome="fino_a" etichetta="Documenti registrati fino all'anno" tipo="number" :valore="now()->year - 1" min="1950" :max="now()->year - 1" col="col-md-5" required aiuto="Entrano nell'elenco solo quelli con la conservazione scaduta e con il fascicolo chiuso." /></div>
            <button class="btn btn-primary btn-sm">Prepara l'elenco</button></form></x-scheda>
    @endunless
    <x-scheda titolo="Proposte"><ul class="da-fare">@forelse ($scarti as $s)
        <li><a href="{{ route('protocollo.impostazioni.scarti.show', $s) }}">Proposta n. {{ $s->id }} del {{ $s->created_at->format('d/m/Y') }}</a><br><small class="text-secondary">{{ \App\Models\Protocollo\Scarto::STATI[$s->stato] }}{{ $s->eseguito_il ? ' il '.$s->eseguito_il->format('d/m/Y') : '' }}. {{ $s->incluse_count }} da scartare, {{ $s->righe_count - $s->incluse_count }} da conservare.</small></li>
    @empty<li>Nessuna proposta.</li>@endforelse</ul></x-scheda>
</x-layout>
