<?php

use App\Providers\AppServiceProvider;

test('PostgreSQL connections disable GSS encryption before libpq connects', function () {
    $originalDefaultConnection = config('database.default');
    $originalGssEncryptionMode = getenv('PGGSSENCMODE');

    try {
        config(['database.default' => 'pgsql']);
        putenv('PGGSSENCMODE=prefer');

        (new AppServiceProvider($this->app))->boot();

        expect(getenv('PGGSSENCMODE'))->toBe('disable');
    } finally {
        config(['database.default' => $originalDefaultConnection]);

        if ($originalGssEncryptionMode === false) {
            putenv('PGGSSENCMODE');
        } else {
            putenv("PGGSSENCMODE={$originalGssEncryptionMode}");
        }
    }
});
