<?php

it('logs in with username and password and gets a read token', function () {
    owner();
    $token = $this->postJson('/api/v1/login', ['username' => 'owner', 'password' => 'secret-password', 'device_name' => 'Pixel'])
        ->assertOk()
        ->json('token');

    $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJson(['username' => 'owner']);
    $this->withToken($token)->getJson('/api/v1/devices')->assertOk();
});

it('rejects a wrong password', function () {
    owner();
    $this->postJson('/api/v1/login', ['username' => 'owner', 'password' => 'nope'])->assertUnprocessable();
});

it('limits login attempts', function () {
    owner();
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/login', ['username' => 'owner', 'password' => 'nope'])->assertUnprocessable();
    }
    $this->postJson('/api/v1/login', ['username' => 'owner', 'password' => 'nope'])->assertTooManyRequests();
});

it('logs out by revoking the token', function () {
    owner();
    $token = $this->postJson('/api/v1/login', ['username' => 'owner', 'password' => 'secret-password'])->json('token');
    $this->withToken($token)->postJson('/api/v1/logout')->assertOk();

    expect(owner()->tokens()->count())->toBe(0);
});

it('does not let a logger token read data', function () {
    $this->withToken(deviceToken())->getJson('/api/v1/devices')->assertForbidden();
});
