<?php

declare(strict_types=1);

arch('php preset')->preset()->php();
arch('security preset')->preset()->security();
arch('laravel preset')->preset()->laravel();

arch('strict types everywhere')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debugging calls')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('actions are final and expose handle()')
    ->expect('App\Actions')
    ->toBeFinal()
    ->toHaveMethod('handle');

arch('enums are backed enums')
    ->expect('App\Enums')
    ->toBeEnums();

arch('e-conomic is only called through its service layer')
    ->expect('Illuminate\Support\Facades\Http')
    ->toOnlyBeUsedIn(['App\Services']);
