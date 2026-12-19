<?php

declare(strict_types=1);

arch('no debugging calls are left in')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('env() is read only in config files')
    ->expect('env')
    ->not->toBeUsed()
    ->ignoring('config');

arch('app code is strict about types')
    ->expect('App')
    ->toUseStrictTypes();
