<?php

declare(strict_types=1);

arch()->preset()->php();
arch()->preset()->security();

arch('controllers stay thin and never query the database directly')
    ->expect('App\Http\Controllers')
    ->not->toUse(['Illuminate\Support\Facades\DB', 'Illuminate\Support\Facades\Http']);

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('HTTP calls are made only by the gateway')
    ->expect(['Illuminate\Support\Facades\Http', 'Illuminate\Http\Client'])
    ->toOnlyBeUsedIn([
        'App\Infrastructure\Sau',
        // The provider only hands the HTTP client to the gateway; it makes no calls.
        'App\Providers\SauServiceProvider',
    ]);

arch('contracts are interfaces')
    ->expect('App\Contracts')
    ->toBeInterfaces();

arch('the domain does not depend on the framework or on infrastructure')
    ->expect('App\Domain')
    ->not->toUse(['Illuminate', 'App\Infrastructure', 'App\Models']);

arch('data objects are readonly')
    ->expect('App\Domain\Data')
    ->toBeReadonly()
    ->toBeFinal();

arch('platform exceptions share one base')
    ->expect('App\Exceptions\Sau')
    ->toExtend('App\Exceptions\Sau\SauException')
    ->ignoring('App\Exceptions\Sau\SauException');

arch('application code declares strict types')
    ->expect(['App\Contracts', 'App\Domain', 'App\Exceptions', 'App\Infrastructure', 'App\Console'])
    ->toUseStrictTypes();

arch('services know only contracts and the domain')
    ->expect('App\Services')
    ->not->toUse(['App\Infrastructure', 'App\Models', 'Illuminate\Database', 'Illuminate\Http', 'Illuminate\Support\Facades'])
    ->toUseStrictTypes()
    ->toBeFinal();

// The starter kit's own account code uses the User model directly and is left as it came.
arch('inbox models are queried only by their repositories')
    ->expect(['App\Models\ReplyDraftRecord', 'App\Models\AuditRecord'])
    ->toOnlyBeUsedIn('App\Infrastructure\Persistence');
