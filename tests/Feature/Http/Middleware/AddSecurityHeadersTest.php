<?php

it('allows the same origin to use the microphone', function () {
    $this->get('/login')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(self), geolocation=(self)');
});
