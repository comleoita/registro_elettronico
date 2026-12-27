<?php

namespace App\Services;

/** Modi di entrare accesi dalla scuola, nell'ordine in cui si mostrano. */
class MetodiAccesso
{
    public function __construct(private OpenId $openId, private IdentitaPropria $propria, private Cns $cns) {}

    public function attivo(string $chi): bool
    {
        return match ($chi) {
            'google' => $this->openId->attivo('google'),
            'spid', 'cie' => impostazione('spid_modo') === 'propria' ? $this->propria->attiva() : $this->openId->attivo('spid'),
            'cns' => $this->cns->attiva(),
            default => false,
        };
    }

    /** @return array<string, string> */
    public function attivi(): array
    {
        return array_filter(['spid' => 'SPID', 'cie' => 'CIE', 'cns' => 'CNS', 'google' => 'Google'], $this->attivo(...), ARRAY_FILTER_USE_KEY);
    }
}
