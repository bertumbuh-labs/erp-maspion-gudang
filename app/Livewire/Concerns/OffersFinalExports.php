<?php

namespace App\Livewire\Concerns;

/**
 * Tombol PDF dan Excel pada form dokumen yang sudah final, supaya yang diunduh sama dengan yang tercatat.
 * Rute unduhan memakai awalan rute form, misalnya `trx.issues.pdf` dan `trx.issues.excel`.
 */
trait OffersFinalExports
{
    /** @return list<array{label: string, url: string, icon: string}> */
    protected function exportLinks(): array
    {
        if ($this->documentId === null || $this->status !== 'posted') {
            return [];
        }

        return [
            ['label' => 'PDF', 'url' => route($this->routePrefix().'.pdf', $this->documentId), 'icon' => 'file-text'],
            ['label' => 'Excel', 'url' => route($this->routePrefix().'.excel', $this->documentId), 'icon' => 'file-spreadsheet'],
        ];
    }
}
