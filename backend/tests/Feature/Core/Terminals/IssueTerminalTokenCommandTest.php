<?php

use App\Core\Models\Terminal;
use Spatie\Activitylog\Models\Activity;

it('makes a working device token, revokes the old ones and logs it', function (): void {
    $terminal = Terminal::factory()->create(['code' => 'POS-01']);
    $old = $terminal->createToken('old')->plainTextToken;

    $this->artisan('pos:terminal:token', ['code' => 'POS-01'])->assertSuccessful();

    expect($terminal->refresh()->tokens()->count())->toBe(1)
        ->and($terminal->paired_at)->not->toBeNull()
        ->and(Activity::query()->where('log_name', 'terminals')->where('event', 'paired')->where('subject_id', $terminal->id)->exists())->toBeTrue();

    $this->withToken($old)->getJson('api/terminal/config')->assertUnauthorized();
});

it('says so when no terminal has the code', function (): void {
    $this->artisan('pos:terminal:token', ['code' => 'NOPE'])
        ->expectsOutputToContain('No terminal has the code NOPE.')
        ->assertFailed();
});
