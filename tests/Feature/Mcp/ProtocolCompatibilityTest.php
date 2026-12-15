<?php

declare(strict_types=1);

use App\Models\OAuthUser;
use App\Models\User;
use Laravel\Passport\Passport;

/**
 * laravel/mcp 1.x speaks MCP 2026-07-28 (server/discover, per-request _meta and
 * mirrored MCP-* headers) while still serving clients that open with the
 * legacy initialize handshake. Both kinds of client must reach the server.
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->team = $this->owner->createTeam(['name' => 'Test Team']);
    $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

    Passport::actingAs(OAuthUser::findOrFail($this->owner->id), ['mcp:use']);
});

/**
 * @return array<string, mixed>
 */
function modernMeta(): array
{
    return [
        'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
        'io.modelcontextprotocol/clientCapabilities' => (object) [],
    ];
}

test('a legacy client can still initialize and call a tool', function () {
    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'legacy-client', 'version' => '1.0.0'],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('result.protocolVersion', '2025-06-18')
        ->assertJsonPath('result.serverInfo.name', 'Workumi Project Management');

    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'get-context-tool', 'arguments' => (object) []],
    ])
        ->assertOk()
        ->assertJsonMissingPath('error')
        ->assertJsonPath('result.isError', false);
});

test('a 2026-07-28 client can discover the server and call a tool', function () {
    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'server/discover',
        'params' => ['_meta' => modernMeta()],
    ], [
        'MCP-Protocol-Version' => '2026-07-28',
        'Mcp-Method' => 'server/discover',
    ])
        ->assertOk()
        ->assertJsonMissingPath('error')
        ->assertJsonPath('result.supportedVersions', ['2026-07-28']);

    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'get-context-tool', 'arguments' => (object) [], '_meta' => modernMeta()],
    ], [
        'MCP-Protocol-Version' => '2026-07-28',
        'Mcp-Method' => 'tools/call',
        'Mcp-Name' => 'get-context-tool',
    ])
        ->assertOk()
        ->assertJsonMissingPath('error')
        ->assertJsonPath('result.isError', false);
});

test('a 2026-07-28 request whose headers disagree with its body is rejected', function () {
    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'get-context-tool', 'arguments' => (object) [], '_meta' => modernMeta()],
    ], [
        'MCP-Protocol-Version' => '2026-07-28',
        'Mcp-Method' => 'tools/call',
        'Mcp-Name' => 'create-project-tool',
    ])
        ->assertStatus(400)
        ->assertJsonPath('error.code', -32020);
});
