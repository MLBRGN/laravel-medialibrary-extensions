<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Mlbrgn\MediaLibraryExtensions\Providers\MediaLibraryExtensionsServiceProvider;

it('boots without querying the database and registers component views', function () {
    $queries = [];

    DB::listen(function (QueryExecuted $query) use (&$queries) {
        $queries[] = $query->sql;
    });

    (new MediaLibraryExtensionsServiceProvider($this->app))->boot();

    expect($queries)->toBeEmpty()
        ->and(View::exists('medialibrary-extensions::components.audio'))->toBeTrue();
});
