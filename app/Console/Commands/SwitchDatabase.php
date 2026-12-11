<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('db:switch {target? : prod (database asli) atau dev (database percobaan). Kosongkan untuk melihat yang aktif}')]
#[Description('Pindah database aplikasi antara produksi dan percobaan (demo) tanpa mengubah isinya.')]
class SwitchDatabase extends Command
{
    public function handle(): int
    {
        $databases = (array) config('erp.databases');
        $current = (string) config('database.connections.pgsql.database');
        $target = $this->argument('target');

        if ($target === null) {
            $this->line('Database aktif: <info>'.$current.'</info> ('.(array_search($current, $databases, true) ?: 'tidak dikenal').')');

            return self::SUCCESS;
        }

        if (! array_key_exists($target, $databases)) {
            $this->error('Pilih salah satu: '.implode(' atau ', array_keys($databases)).'.');

            return self::FAILURE;
        }

        $name = $databases[$target];

        if (! DB::selectOne('select 1 as found from pg_database where datname = ?', [$name])) {
            $this->error("Database {$name} belum ada.");

            return self::FAILURE;
        }

        $envPath = base_path('.env');
        $env = (string) file_get_contents($envPath);
        $updated = preg_replace('/^DB_DATABASE=.*$/m', 'DB_DATABASE='.$name, $env, -1, $count);

        if ($count !== 1) {
            $this->error('Baris DB_DATABASE di .env tidak ditemukan atau ganda.');

            return self::FAILURE;
        }

        file_put_contents($envPath, $updated);

        $this->callSilently('config:clear');
        $this->callSilently('queue:restart');

        $this->info("Sekarang memakai database {$name} ({$target}).");

        return self::SUCCESS;
    }
}
