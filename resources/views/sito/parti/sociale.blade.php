@php($k = array_search($n, config('sito.sociali'), true))
@if ($k === 'twitter')<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h4.6l4 5.6L17.6 4H20l-6.3 7.2L20.6 20H16l-4.4-6L6.300 20H4l6.600-7.500zm3 1.500 9.700 13h1.200L8 5.500z"/></svg>@else<x-sito.icona :nome="$k" />@endif<span class="visually-hidden">{{ $n }}</span>
