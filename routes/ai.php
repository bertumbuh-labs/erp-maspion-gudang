<?php

use App\Mcp\Servers\GudangServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Route::middleware('throttle:10,1')->group(function () {
    Mcp::oauthRoutes();
});

Mcp::web('/mcp/gudang', GudangServer::class)
    ->middleware(['auth:api', 'mcp.log', 'mcp.allowed', 'throttle:mcp']);
