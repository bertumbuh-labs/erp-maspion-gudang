<?php

namespace App\Services\AiHelp;

/**
 * Menggabungkan aturan asisten (07) dan knowledge (01 sampai 06) dari folder knowlegde
 * menjadi satu teks tetap, supaya bisa di-cache oleh Claude (prompt caching).
 */
class KnowledgeBase
{
    private const RULES_FILE = '07_ATURAN_ASISTEN_AI.md';

    /**
     * @var list<string>
     */
    private const KNOWLEDGE_FILES = [
        '01_PANDUAN_UMUM.md',
        '02_MASTER_DATA.md',
        '03_ALUR_TRANSAKSI.md',
        '04_STOK_DAN_PERHITUNGAN.md',
        '05_PERIODE_BATAL_EDIT.md',
        '06_TANYA_JAWAB_DAN_MASALAH.md',
    ];

    public function __construct(private readonly string $path) {}

    public function systemText(): string
    {
        $knowledge = array_map(fn (string $file): string => $this->read($file), self::KNOWLEDGE_FILES);

        return "# ATURAN ASISTEN\n\n".$this->read(self::RULES_FILE)
            ."\n\n---\n\n# KNOWLEDGE\n\n".implode("\n\n---\n\n", $knowledge);
    }

    private function read(string $file): string
    {
        $path = rtrim($this->path, '/').'/'.$file;

        if (! is_file($path)) {
            throw new AiHelpException('Panduan AI Help belum lengkap. Hubungi administrator.');
        }

        return trim((string) file_get_contents($path));
    }
}
