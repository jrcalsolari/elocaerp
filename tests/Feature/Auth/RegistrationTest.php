<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class RegistrationTest extends TestCase
{
    public function test_registration_routes_are_disabled(): void
    {
        $this->get('/register')
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('Auth/Register'));

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();
    }

    public function test_unknown_route_renders_branded_not_found(): void
    {
        $this->get('/pagina-inexistente-auth')
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('Errors/NotFound'));
    }
}
