<?php

namespace App\Services\Orders;

use App\Support\StockException;
use Illuminate\Database\Eloquent\Model;

/**
 * Syarat mengubah atau menghapus dokumen lewat tool MCP: masih draft, dibuat lewat Claude, dan belum pernah
 * disimpan manusia di ERP (penanda `mcp_draft` dilepas oleh form saat manusia menyimpan).
 */
trait GuardsMcpDrafts
{
    /**
     * Alasan dokumen tidak boleh diubah Claude, atau null bila boleh.
     */
    public function editabilityProblem(Model $document): ?string
    {
        if (! $document->isDraft()) {
            return "Dokumen {$document->doc_no} sudah {$document->status->label()}. Claude hanya bisa mengubah draft; dokumen final diubah atau dibatalkan manusia di ERP.";
        }

        if ($document->mcp_draft !== true) {
            return "Draft {$document->doc_no} bukan buatan Claude atau sudah disimpan manusia di ERP, jadi tidak diubah lewat Claude supaya koreksi manual tidak tertimpa. Ubah langsung di ERP, atau hapus draft lalu buat ulang.";
        }

        return null;
    }

    /**
     * @throws StockException
     */
    private function assertEditableByClaude(Model $document): void
    {
        $problem = $this->editabilityProblem($document);

        if ($problem !== null) {
            throw new StockException($problem);
        }
    }
}
