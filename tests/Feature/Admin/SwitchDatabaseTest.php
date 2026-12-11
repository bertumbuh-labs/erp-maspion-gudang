<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->originalBasePath = base_path();
    $this->sandbox = sys_get_temp_dir().'/switch-db-'.uniqid();
    File::ensureDirectoryExists($this->sandbox);
    File::put($this->sandbox.'/.env', "APP_NAME=Uji\nDB_DATABASE=awal\nDB_USERNAME=erp\n");

    $testDatabase = config('database.connections.pgsql.database');
    config(['erp.databases' => ['prod' => $testDatabase, 'dev' => 'postgres']]);
    $this->app->setBasePath($this->sandbox);
});

afterEach(function () {
    $this->app->setBasePath($this->originalBasePath);
    File::deleteDirectory($this->sandbox);
});

it('mengganti DB_DATABASE di .env tanpa menyentuh baris lain', function () {
    $this->artisan('db:switch', ['target' => 'dev'])->expectsOutputToContain('database postgres')->assertSuccessful();

    expect(File::get($this->sandbox.'/.env'))->toBe("APP_NAME=Uji\nDB_DATABASE=postgres\nDB_USERNAME=erp\n");

    $this->artisan('db:switch', ['target' => 'prod'])->assertSuccessful();

    expect(File::get($this->sandbox.'/.env'))->toContain('DB_DATABASE='.config('erp.databases.prod'));
});

it('menolak target yang tidak dikenal dan database yang belum dibuat', function () {
    $this->artisan('db:switch', ['target' => 'staging'])->assertFailed();

    config(['erp.databases.dev' => 'database_tidak_ada']);
    $this->artisan('db:switch', ['target' => 'dev'])->expectsOutputToContain('belum ada')->assertFailed();

    expect(File::get($this->sandbox.'/.env'))->toContain('DB_DATABASE=awal');
});

it('menampilkan database aktif bila tanpa target', function () {
    $this->artisan('db:switch')->expectsOutputToContain('Database aktif')->assertSuccessful();
});
