<?php

namespace App\Console\Commands;

use App\Services\Chat\ChatMessages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('chat:prune {--days= : Masa simpan dalam hari (bawaan dari config erp.chat.retention_days)}')]
#[Description('Hapus pesan chat yang melewati masa simpan, kecuali yang disimpan user.')]
class PruneChatMessages extends Command
{
    public function handle(ChatMessages $chat): int
    {
        $days = $this->option('days') !== null ? (int) $this->option('days') : null;

        $deleted = $chat->prune($days);

        $this->info("{$deleted} pesan chat dihapus.");

        return self::SUCCESS;
    }
}
