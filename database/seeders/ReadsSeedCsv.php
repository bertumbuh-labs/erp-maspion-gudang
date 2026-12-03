<?php

namespace Database\Seeders;

/**
 * Membaca file CSV seed di database/seeders/data.
 */
trait ReadsSeedCsv
{
    /**
     * @return \Generator<int, array<string, string>>
     */
    private function readCsv(string $file): \Generator
    {
        $handle = fopen(database_path('seeders/data/'.$file), 'r');
        $header = fgetcsv($handle, escape: '');

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            if ($line === [null]) {
                continue;
            }

            yield array_combine($header, $line);
        }

        fclose($handle);
    }

    private function nullable(string $value): string|float|null
    {
        return $value === '' ? null : $value;
    }
}
