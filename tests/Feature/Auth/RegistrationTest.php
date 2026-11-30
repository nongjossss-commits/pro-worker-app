<?php

// Security audit 2026-12-01: self sign-up is closed — accounts are made by an Admin.

test('registration screen is not available', function () {
    $this->get('/register')->assertNotFound();
});

test('nobody can register by posting the form', function () {
    $this->post('/register', [
        'name' => 'Stranger',
        'email' => 'stranger@example.net',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ]);

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'stranger@example.net']);
});
