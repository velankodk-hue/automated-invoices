<?php

declare(strict_types=1);

/*
 * Danish messages for the rules the app uses. Rules not listed here fall back
 * to lang/en/validation.php.
 */
return [
    'confirmed' => ':Attribute stemmer ikke overens med bekræftelsen.',
    'current_password' => 'Adgangskoden er forkert.',
    'email' => ':Attribute skal være en gyldig e-mailadresse.',
    'enum' => 'Den valgte værdi for :attribute er ugyldig.',
    'in' => 'Den valgte værdi for :attribute er ugyldig.',
    'integer' => ':Attribute skal være et heltal.',
    'max' => [
        'numeric' => ':Attribute må ikke være større end :max.',
        'string' => ':Attribute må højst være :max tegn.',
    ],
    'min' => [
        'numeric' => ':Attribute skal mindst være :min.',
        'string' => ':Attribute skal mindst være :min tegn.',
    ],
    'numeric' => ':Attribute skal være et tal.',
    'password' => [
        'letters' => ':Attribute skal indeholde mindst ét bogstav.',
        'mixed' => ':Attribute skal indeholde både store og små bogstaver.',
        'numbers' => ':Attribute skal indeholde mindst ét tal.',
        'symbols' => ':Attribute skal indeholde mindst ét specialtegn.',
        'uncompromised' => 'Denne :attribute har været med i et datalæk. Vælg en anden.',
    ],
    'required' => ':Attribute skal udfyldes.',
    'string' => ':Attribute skal være tekst.',
    'unique' => ':Attribute er allerede i brug.',

    'attributes' => [
        'code' => 'kode',
        'current_password' => 'nuværende adgangskode',
        'email' => 'e-mail',
        'locale' => 'sprog',
        'name' => 'navn',
        'password' => 'adgangskode',
        'recovery_code' => 'gendannelseskode',
    ],
];
