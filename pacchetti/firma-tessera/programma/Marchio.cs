// Nome e schema del programma: compila.ps1 li sostituisce se si passano -Nome e -Schema.
namespace FirmaTessera
{
    static class Marchio
    {
        /// <summary>Nome mostrato nelle finestre.</summary>
        public const string Nome = "Firma con tessera";

        /// <summary>Schema dell'indirizzo che apre il programma; dà il nome anche alla cartella di installazione.</summary>
        public const string Schema = "firma-tessera";

        /// <summary>Versione del dialogo con il server, descritta in docs/protocollo.md.</summary>
        public const int Protocollo = 1;
    }
}
