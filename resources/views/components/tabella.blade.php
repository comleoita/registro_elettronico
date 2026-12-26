@props(['colonne' => [], 'vuoto' => null])
<div class="table-responsive">
    <table {{ $attributes->class(['table table-hover align-middle']) }}>
        <thead><tr>@foreach ($colonne as $c)<th scope="col">{{ $c }}</th>@endforeach</tr></thead>
        <tbody>
        @if ($vuoto && trim($slot) === '')
            <tr><td colspan="{{ count($colonne) }}" class="text-secondary">{{ $vuoto }}</td></tr>
        @endif
        {{ $slot }}
        </tbody>
    </table>
</div>
