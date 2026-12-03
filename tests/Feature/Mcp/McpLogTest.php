<?php

use App\Enums\Role;
use App\Models\McpLog;
use App\Models\Warehouse;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

/**
 * Setiap panggilan tool dicatat ke trx_mcp_logs lewat middleware (docs 06 bagian 7).
 */
function mcpToolCall(string $tool, array $arguments = []): TestResponse
{
    return test()->postJson('/mcp/gudang', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments],
    ], ['Accept' => 'application/json, text/event-stream']);
}

beforeEach(function () {
    $this->admin = administrator();
    Warehouse::factory()->create(['code' => 'AA']);
    Passport::actingAs($this->admin, ['mcp:use']);
});

it('mencatat panggilan tool yang berhasil lengkap dengan argumen, jumlah baris, dan durasi', function () {
    mcpToolCall('warehouse_summary', ['warehouse' => 'AA'])->assertOk();

    $log = McpLog::sole();

    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->tool)->toBe('warehouse_summary')
        ->and($log->arguments)->toBe(['warehouse' => 'AA'])
        ->and($log->status)->toBe('ok')
        ->and($log->result_rows)->toBe(1)
        ->and($log->duration_ms)->toBeGreaterThanOrEqual(0)
        ->and($log->created_at)->not->toBeNull();
});

it('mencatat panggilan yang gagal validasi sebagai error', function () {
    mcpToolCall('check_stock', ['material' => '0,5 x 460', 'warehouse' => 'A4'])->assertOk();

    expect(McpLog::sole())
        ->status->toBe('error')
        ->tool->toBe('check_stock')
        ->arguments->toBe(['material' => '0,5 x 460', 'warehouse' => 'A4']);
});

it('mencatat penolakan akses sebagai denied', function () {
    $user = userWithRole(Role::User);
    Passport::actingAs($user, ['mcp:use']);

    mcpToolCall('warehouse_summary')->assertForbidden();

    expect(McpLog::sole())
        ->user_id->toBe($user->id)
        ->status->toBe('denied')
        ->arguments->toBeNull();
});

it('tidak mencatat permintaan selain panggilan tool dan permintaan tanpa login', function () {
    test()->postJson('/mcp/gudang', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []], ['Accept' => 'application/json, text/event-stream'])->assertOk();
    test()->postJson('/mcp/gudang', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'ping', 'params' => []], ['Accept' => 'application/json, text/event-stream'])->assertOk();

    expect(McpLog::count())->toBe(0);
});

it('mencatat satu baris untuk setiap panggilan', function () {
    mcpToolCall('warehouse_summary')->assertOk();
    mcpToolCall('find_material', ['alloy' => '1100'])->assertOk();
    mcpToolCall('bom')->assertOk();

    expect(McpLog::orderBy('id')->pluck('tool')->all())->toBe(['warehouse_summary', 'find_material', 'bom'])
        ->and(McpLog::orderBy('id')->pluck('status')->all())->toBe(['ok', 'ok', 'error']);
});

it('memiliki factory untuk log', function () {
    expect(McpLog::factory()->denied()->create()->status)->toBe('denied');
});
