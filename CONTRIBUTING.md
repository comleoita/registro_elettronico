# Contribuire

Grazie dell'aiuto. Servono anche contributi senza codice: prove, correzioni ai testi, verifica delle norme e dei quadri orari.

## Segnalare un errore

Apri una [segnalazione](https://github.com/comleoita/registro_elettronico/issues/new/choose) con i passi per ripeterlo e che cosa ti aspettavi. **Non inserire mai dati di studenti, famiglie o personale**, nemmeno nelle schermate: usa la scuola dimostrativa.

Per i problemi di sicurezza segui [SECURITY.md](SECURITY.md).

## Proporre una modifica

1. Per i cambiamenti grandi apri prima una segnalazione, così ne parliamo.
2. Crea un ramo e fai modifiche piccole, un argomento per volta.
3. Aggiungi o aggiorna i test in `tests/Feature`.
4. Prima di inviare:

```bash
vendor/bin/pint
php artisan test
```

## Regole del codice

- Nomi, commenti e testi in italiano; interfaccia con i componenti di `resources/views/components` e lo stile di Bootstrap Italia.
- Ogni pagina controlla i permessi sul server, non solo nel menu.
- Non copiare codice, grafica o testi da registri commerciali o da progetti con licenza incompatibile.
- Per le norme indica la fonte ufficiale.

Inviando un contributo accetti che sia distribuito con la licenza del progetto, [AGPL v3 o successiva](LICENSE).
