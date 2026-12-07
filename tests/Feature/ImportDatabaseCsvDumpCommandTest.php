<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * The CSV dump is git-ignored (database/data/*.csv), so these tests only run where a local dump exists.
 * database/data itself is committed for pool templates and Showdown data, so the directory alone is not enough.
 */
function csvDumpDirectory(): string
{
    $path = database_path('data');

    if (! is_readable($path.DIRECTORY_SEPARATOR.'users.csv')) {
        test()->markTestSkipped('No local CSV dump in database/data');
    }

    return $path;
}

it('refuses import without --fresh or --truncate', function () {
    $path = csvDumpDirectory();

    $this->artisan('migrate:fresh', ['--force' => true]);
    $this->artisan('db:import-csv', ['--path' => $path])->assertFailed();
});

it('dry run reports row counts without writing', function () {
    $path = csvDumpDirectory();

    $this->artisan('migrate:fresh', ['--force' => true]);
    $beforeUsers = DB::table('users')->count();

    $this->artisan('db:import-csv', ['--path' => $path, '--dry-run' => true])->assertSuccessful();

    expect(DB::table('users')->count())->toBe($beforeUsers);
});

it('imports csv dump when tables are truncated after migrate fresh', function () {
    $path = csvDumpDirectory();

    $this->artisan('migrate:fresh', ['--force' => true]);
    $this->artisan('db:import-csv', ['--path' => $path, '--truncate' => true])->assertSuccessful();

    expect(DB::table('users')->count())->toBeGreaterThan(0);
    expect(DB::table('pokedex')->count())->toBeGreaterThan(50);
});

it('fails a dry run when the directory has no csv dump', function () {
    $path = storage_path('framework/testing/empty-csv-dump');
    File::ensureDirectoryExists($path);

    try {
        $this->artisan('db:import-csv', ['--path' => $path, '--dry-run' => true])
            ->expectsOutputToContain('Missing or unreadable CSV')
            ->assertFailed();
    } finally {
        File::deleteDirectory($path);
    }
});
