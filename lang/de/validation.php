<?php

return [
    'required' => 'Bitte :attribute angeben.',
    'required_with' => 'Bitte :attribute angeben.',
    'string' => 'Die Angabe ist ungültig.',
    'email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
    'confirmed' => 'Die Wiederholung stimmt nicht überein.',
    'current_password' => 'Das bisherige Passwort stimmt nicht.',
    'enum' => 'Diese Auswahl gibt es nicht.',
    'in' => 'Diese Auswahl gibt es nicht.',
    'integer' => 'Bitte eine ganze Zahl angeben.',
    'between' => ['numeric' => 'Möglich sind :min bis :max.'],
    'boolean' => 'Diese Auswahl gibt es nicht.',
    'date_format' => 'Bitte ein gültiges Datum angeben.',
    'after' => 'Das Datum liegt zu weit zurück.',
    'before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.',
    'before' => 'Das Datum liegt zu weit in der Zukunft.',
    'array' => 'Die Angabe ist ungültig.',
    'present' => 'Die Angabe fehlt.',
    'max' => ['string' => 'Höchstens :max Zeichen sind möglich.'],
    'min' => ['string' => 'Mindestens :min Zeichen sind nötig.'],

    'custom' => ['betrag' => ['regex' => 'Bitte einen Betrag wie 12,99 angeben.']],

    'attributes' => [
        'name' => 'einen Namen',
        'email' => 'eine E-Mail-Adresse',
        'password' => 'ein Passwort',
        'aktuell' => 'das bisherige Passwort',
        'verschickt_am' => 'das Datum',
        'endet_am' => 'das Ende des Vertrags',
        'schluessel' => 'deinen Schlüssel',
        'art' => 'eine Vertragsart',
        'rolle' => 'eine Rolle',
    ],
];
