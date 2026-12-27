<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $r->oggetto }}</title></head>
<body style="margin:0;padding:16px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.5;color:#17324d;">
<div style="max-width:680px;">
    {!! $testo !!}
    <p style="margin:28px 0 0;padding-top:12px;border-top:1px solid #d9dadb;font-size:13px;color:#455b71;">{{ impostazione('istituto_nome', config('app.name')) }}<br>{{ $r->estremi }}. Indica questo numero se rispondi.</p>
</div>
</body>
</html>
