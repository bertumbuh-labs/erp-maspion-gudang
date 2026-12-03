<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Menjalankan satu SELECT bebas dari Claude (tool query_sql, docs 06).
 *
 * Pengaman utama adalah hak role `erp_readonly` di database (hanya SELECT pada view vw_*).
 * Lapisan di sini hanya menambah: satu perintah SELECT/WITH, tanpa fungsi sistem, mode
 * hanya-baca, batas waktu, dan batas baris. Pemeriksaan teks tidak boleh dianggap cukup sendirian.
 */
final class ReadonlyQuery
{
    public const MAX_LENGTH = 2000;

    public const MAX_ROWS = 200;

    public const TIMEOUT = '5s';

    /** Kata yang tidak boleh muncul di luar string dan komentar. */
    private const FORBIDDEN = '/\b(insert|update|delete|truncate|drop|alter|create|grant|revoke|copy|call|merge|vacuum|lock|into|set_config|current_setting|dblink\w*|lo_\w+|pg_\w+|txid_\w+|information_schema)\b/i';

    /**
     * Memeriksa dan merapikan SQL (tanpa titik koma penutup).
     *
     * @throws ValidationException
     */
    public static function validate(string $sql): string
    {
        $sql = trim($sql);

        if ($sql === '' || mb_strlen($sql) > self::MAX_LENGTH) {
            self::reject('SQL wajib diisi dan maksimal '.self::MAX_LENGTH.' karakter.');
        }

        if (str_contains($sql, '$') || str_contains($sql, '\\') || str_contains($sql, '?')) {
            self::reject('SQL tidak boleh memuat tanda $, \\, atau ?.');
        }

        $bare = self::withoutLiteralsAndComments($sql);
        $bare = rtrim($bare, " \t\r\n;");

        if (str_contains($bare, "'") || str_contains($bare, '/*') || str_contains($bare, '*/')) {
            self::reject('Tanda kutip atau komentar pada SQL tidak lengkap.');
        }

        if (str_contains($bare, ';')) {
            self::reject('Hanya boleh satu perintah SELECT.');
        }

        $words = str_replace('"', '', $bare);

        if (! preg_match('/^\s*(select|with)\b/i', $words)) {
            self::reject('Hanya perintah SELECT (atau WITH ... SELECT) yang diizinkan.');
        }

        if (preg_match(self::FORBIDDEN, $words, $found)) {
            self::reject("Kata \"{$found[0]}\" tidak diizinkan. Hanya membaca view vw_*; panggil describe_views untuk daftarnya.");
        }

        return rtrim(self::withoutComments($sql), " \t\r\n;");
    }

    /**
     * Menjalankan SQL yang sudah divalidasi. Mengembalikan paling banyak MAX_ROWS baris.
     *
     * @return array{rows: list<array<string, mixed>>, truncated: bool}
     *
     * @throws ValidationException
     */
    public static function run(ConnectionInterface $connection, string $sql): array
    {
        $sql = self::validate($sql);

        try {
            $connection->statement("SET statement_timeout = '".self::TIMEOUT."'");
            $connection->statement('SET default_transaction_read_only = on');

            $rows = $connection->select('SELECT * FROM ('.$sql.') AS hasil LIMIT '.(self::MAX_ROWS + 1));
        } catch (QueryException $exception) {
            self::reject(self::friendlyMessage($exception));
        } finally {
            self::resetSession($connection);
        }

        return [
            'rows' => array_map(fn (object $row): array => (array) $row, array_slice($rows, 0, self::MAX_ROWS)),
            'truncated' => count($rows) > self::MAX_ROWS,
        ];
    }

    private static function withoutLiteralsAndComments(string $sql): string
    {
        return preg_replace_callback(
            '/\'(?:[^\']|\'\')*\'|--[^\n]*|\/\*.*?\*\//s',
            fn (array $match): string => str_starts_with($match[0], "'") ? '0' : ' ',
            $sql,
        );
    }

    private static function withoutComments(string $sql): string
    {
        return preg_replace_callback(
            '/\'(?:[^\']|\'\')*\'|--[^\n]*|\/\*.*?\*\//s',
            fn (array $match): string => str_starts_with($match[0], "'") ? $match[0] : ' ',
            $sql,
        );
    }

    private static function friendlyMessage(QueryException $exception): string
    {
        $info = $exception->errorInfo;
        $state = $info[0] ?? '';

        return match ($state) {
            '42501' => 'Tabel atau fungsi itu tidak boleh dibaca. Hanya view vw_* yang tersedia; panggil describe_views untuk daftarnya.',
            '57014' => 'Query terlalu lama (batas '.self::TIMEOUT.'). Persempit dengan filter atau ringkas dengan GROUP BY.',
            '25006' => 'Hanya membaca yang diizinkan.',
            default => 'Query gagal: '.trim(explode("\n", (string) ($info[2] ?? 'galat tidak dikenal'))[0]),
        };
    }

    private static function resetSession(ConnectionInterface $connection): void
    {
        try {
            $connection->statement('RESET statement_timeout');
            $connection->statement('RESET default_transaction_read_only');
        } catch (Throwable) {
            // Sesi yang sudah gagal akan dibuang bersama koneksinya.
        }
    }

    /**
     * @throws ValidationException
     */
    private static function reject(string $message): never
    {
        throw ValidationException::withMessages(['sql' => $message]);
    }
}
