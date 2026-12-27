{{-- Finestra per caricare un documento. $azione, $tipi, $digitale: solo file firmati digitalmente --}}
<x-modale id="carica" titolo="Carica un documento" :azione="$azione" salva="Carica" file>
    <x-scelta nome="tipo" etichetta="Che cosa carichi" :opzioni="$tipi" col="col-12" required />
    <x-scelta nome="firma" etichetta="Come è firmato" :opzioni="$digitale ? array_slice(\App\Models\Fsl\Documento::FIRME, 1) : \App\Models\Fsl\Documento::FIRME" col="col-12" :aiuto="$digitale ? 'Con una pubblica amministrazione serve la firma digitale di entrambe le parti.' : 'Serve solo per la copia firmata.'" />
    <x-campo nome="file" etichetta="File" tipo="file" accept=".pdf,.jpg,.jpeg,.png,.p7m" col="col-12" aiuto="PDF, JPG, PNG o .p7m, al massimo 10 MB." required />
    @unless ($digitale)<x-campo nome="originale" etichetta="Dove si trova l'originale su carta" maxlength="200" col="col-12" />@endunless
</x-modale>
