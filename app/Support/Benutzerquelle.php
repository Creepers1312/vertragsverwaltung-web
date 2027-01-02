<?php

namespace App\Support;

use Illuminate\Auth\EloquentUserProvider;

/** Wie üblich bei Laravel, nur hat „Angemeldet bleiben“ einen eigenen Schlüssel je Gerät */
class Benutzerquelle extends EloquentUserProvider
{
    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        return ctype_digit((string) $identifier) && strlen((string) $identifier) <= 18 && Geraete::wiedererkennen((int) $identifier, (string) $token)
            ? $this->retrieveById($identifier)
            : null;
    }
}
