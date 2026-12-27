<x-layout :titolo="$a->nominativo" :percorso="['Registro' => route('registro.show', [$classe, 'data' => $g])]"><x-scheda>@include('registro.parti.studente')</x-scheda></x-layout>
