<?php

namespace App\Mcp\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Bantuan bersama tool tulis draft (create_* dan update_*): penolakan per baris dan catatan penanda Claude.
 */
trait ResolvesDraftInput
{
    private const NOTES_MARKER = 'Draft dibuat lewat Claude dari dokumen sumber. Periksa semua isian sebelum difinalkan.';

    /** Catatan pengguna diikuti penanda, tanpa menggandakan penanda yang sudah ada. */
    private function notes(?string $notes): string
    {
        $notes = trim(str_replace(self::NOTES_MARKER, '', (string) $notes));

        return trim(($notes === '' ? '' : $notes."\n").self::NOTES_MARKER);
    }

    private function trimmed(mixed $value): ?string
    {
        return filled($value) ? trim((string) $value) : null;
    }

    /**
     * @throws ValidationException
     */
    private function reject(int $lineNumber, string $message): never
    {
        throw ValidationException::withMessages(['lines' => "Baris {$lineNumber}: {$message}"]);
    }
}
