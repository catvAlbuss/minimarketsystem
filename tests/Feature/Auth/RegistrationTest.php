<?php

use App\Models\User;

// El registro público está desactivado hasta las cuentas Hyper (docs/12-fase-0-seguridad.md, S-H8).

test('registration screen is not available', function () {
    $this->get('/register')->assertNotFound();
});

test('nobody can self-register', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
});
