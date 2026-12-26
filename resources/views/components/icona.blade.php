@props(['nome', 'classe' => 'icon'])
<svg class="icon {{ $classe }}" aria-hidden="true"><use href="{{ \App\Support\Icone::indirizzo($nome) }}"></use></svg>
