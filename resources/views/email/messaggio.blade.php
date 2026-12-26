<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $titolo }}</title></head>
<body style="margin:0;padding:24px 12px;background:#f3f4f5;font-family:Arial,Helvetica,sans-serif;color:#17324d;">
<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #d9dadb;border-radius:6px;padding:28px;">
    <p style="margin:0 0 20px;font-size:14px;color:#455b71;">{{ impostazione('istituto_nome', 'Registro elettronico') }}</p>
    <h1 style="margin:0 0 16px;font-size:21px;line-height:1.3;">{{ $titolo }}</h1>
    @foreach ($righe as $r)<p style="margin:0 0 12px;font-size:16px;line-height:1.5;">{{ $r }}</p>@endforeach
    @if ($collegamento)
        <p style="margin:24px 0;"><a href="{{ $collegamento }}" style="display:inline-block;background:#0066cc;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:4px;">{{ $pulsante }}</a></p>
        <p style="margin:0 0 12px;font-size:13px;line-height:1.5;color:#455b71;">Se il pulsante non funziona copia questo indirizzo nel browser:<br><span style="word-break:break-all;">{{ $collegamento }}</span></p>
    @endif
    <p style="margin:24px 0 0;padding-top:16px;border-top:1px solid #d9dadb;font-size:13px;line-height:1.5;color:#455b71;">{{ $motivo }}</p>
</div>
</body>
</html>
