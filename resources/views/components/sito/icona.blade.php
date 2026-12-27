@props(['nome', 'classe' => ''])
{{-- Il sito usa sempre il set di Bootstrap Italia, qualunque sia il tema scelto per il registro; con "reg-" quello del registro. --}}
<svg {{ $attributes->class(['icon', $classe]) }} aria-hidden="true"><use href="{{ str_starts_with($nome, 'reg-') ? risorsa('svg/registro.svg').'#'.$nome : asset('themes/bootstrap-italia/svg/sprites.svg').'#it-'.$nome }}"></use></svg>
