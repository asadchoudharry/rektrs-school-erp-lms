<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('authenticates fresh tokens and rejects expired ones on regionally configured recovery servers', function (): void {
    expect(DB::selectOne("SELECT current_setting('TimeZone') AS timezone")->timezone)->toBe('UTC');
    $user = User::query()->create([
        'name' => 'Synthetic Recovery Clock', 'email' => 'clock@example.com',
        'password' => 'not-used-in-test', 'status' => 'active', 'email_verified_at' => now(),
    ]);
    $token = $user->createToken('synthetic-recovery-clock', [], now()->addMinutes(10));
    $time = DB::selectOne(<<<'SQL'
        SELECT expires_at > now() AS valid,
               expires_at < now() + interval '11 minutes' AS bounded
        FROM personal_access_tokens WHERE id = ?
        SQL, [$token->accessToken->getKey()]);
    expect($time->valid)->toBeTrue()->and($time->bounded)->toBeTrue();
    Auth::forgetGuards();
    $this->withToken($token->plainTextToken)->getJson('/api/v1/auth/me')->assertOk();
    $this->travel(11)->minutes();
    Auth::forgetGuards();
    $this->withToken($token->plainTextToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->travelBack();
});
