<?php

namespace App\Http\Controllers;

use App\Services\EditLocks;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Dipanggil browser (sendBeacon) saat tab ditutup atau halaman ditinggalkan, supaya kunci edit
 * langsung bebas tanpa menunggu kedaluwarsa. Hanya melepas kunci milik token dan user yang sama.
 */
class EditLockReleaseController extends Controller
{
    public function __invoke(Request $request, EditLocks $locks): Response
    {
        $locks->releaseAllForToken((string) $request->input('token'), $request->user());

        return response()->noContent();
    }
}
