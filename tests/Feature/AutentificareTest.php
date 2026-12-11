<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('cere autentificare pentru toate paginile aplicației', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/licitatii', '/licitatii/noua', '/profil-firma', '/sabloane', '/licitatii/1', '/licitatii/1/pachet']);

it('nu permite înregistrarea publică', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'x', 'email' => 'x@x.ro', 'password' => 'parola-lunga-123', 'password_confirmation' => 'parola-lunga-123'])->assertStatus(404);
});

it('seed-ul nu creează contul cu o parolă cunoscută', function () {
    putenv('OFERTARE_ADMIN_PASSWORD');
    $this->seed();
    $u = User::query()->where('email', 'ofertare@starsecurity.ro')->firstOrFail();
    expect(Hash::check('schimba-parola', $u->password))->toBeFalse()
        ->and(Hash::check('', $u->password))->toBeFalse();
});

it('intră în aplicație cu userul și parola corecte', function () {
    $u = User::factory()->create(['password' => Hash::make('parola-test-12345')]);
    $this->post('/login', ['email' => $u->email, 'password' => 'gresita'])->assertSessionHasErrors();
    $this->post('/login', ['email' => $u->email, 'password' => 'parola-test-12345'])->assertRedirect();
    $this->assertAuthenticatedAs($u);
});
