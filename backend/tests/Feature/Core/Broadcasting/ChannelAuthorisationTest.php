<?php

use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/*
 * POST /api/broadcasting/auth signs a private channel only for who may listen on it.
 * Tests use the null broadcaster, which signs everything, so these switch to Reverb
 * with made-up keys and register the channels on it again.
 */
beforeEach(function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    require base_path('routes/channels.php');
});

function authorise(string $channel): TestResponse
{
    return test()->postJson('api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-{$channel}"]);
}

describe('an outlet\'s channel', function (): void {
    it('lets an active terminal of that outlet listen', function (): void {
        $terminal = Terminal::factory()->create();
        Sanctum::actingAs($terminal);

        authorise("outlet.{$terminal->outlet_id}")->assertOk()->assertJsonStructure(['auth']);
    });

    it('refuses a terminal of another outlet', function (): void {
        Sanctum::actingAs(Terminal::factory()->create());

        authorise('outlet.'.Outlet::factory()->create()->id)->assertForbidden();
    });

    it('refuses a terminal that was switched off', function (): void {
        $terminal = Terminal::factory()->inactive()->create();
        Sanctum::actingAs($terminal);

        authorise("outlet.{$terminal->outlet_id}")->assertForbidden();
    });

    it('refuses a staff user token, which is not a terminal', function (): void {
        Sanctum::actingAs(User::factory()->create());

        authorise('outlet.'.Outlet::factory()->create()->id)->assertForbidden();
    });
});

describe('a user\'s own channel', function (): void {
    it('lets the user listen on their own channel only', function (): void {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        authorise("App.Models.User.{$user->id}")->assertOk();
        authorise('App.Models.User.'.User::factory()->create()->id)->assertForbidden();
    });

    it('refuses a terminal, even one whose id matches', function (): void {
        $terminal = Terminal::factory()->create();
        Sanctum::actingAs($terminal);

        authorise("App.Models.User.{$terminal->id}")->assertForbidden();
    });

    it('refuses a request without a token', function (): void {
        authorise('App.Models.User.01ANYUSER0000000000000000')->assertUnauthorized();
    });
});
