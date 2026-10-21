<?php

use App\Models\User;

test('the public registration screen is not available', function () {
    $response = $this->get('/register');

    $response->assertNotFound();
});

test('public registration is closed', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertNotFound();

    $this->assertGuest();
    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
});
