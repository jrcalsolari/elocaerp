<?php

use App\Mail\SiteContactMail;
use Illuminate\Support\Facades\Mail;

/**
 * Raiz do domínio central sem tenant (ex.: gestaohuberp.com.br) serve o site
 * institucional. O redirecionamento em hosts de empresa está em ExampleTest.
 */
const SITE_HOST = 'http://gestaohuberp.com.br';

test('central domain root renders the marketing site', function () {
    $this->get(SITE_HOST.'/')
        ->assertOk()
        ->assertViewIs('site.home')
        ->assertSee('ERP Agêntico')
        ->assertSee(route('site.contact'), false);
});

test('privacy policy page is public', function () {
    $this->get(SITE_HOST.'/privacidade')
        ->assertOk()
        ->assertViewIs('site.privacy')
        ->assertSee('Política de Privacidade')
        ->assertSee('LGPD');
});

test('contact form sends the lead to the configured inbox', function () {
    Mail::fake();
    config(['site.contact_email' => 'comercial@gestaohuberp.com.br']);

    $this->post(SITE_HOST.'/contato', [
        'name' => 'Maria Souza',
        'email' => 'maria@empresa.com.br',
        'company' => 'Locadora Exemplo',
        'segment' => 'locacao',
        'message' => 'Quero conhecer os agentes.',
    ])
        ->assertRedirect(SITE_HOST.'#contato')
        ->assertSessionHas('site_contact_sent', true);

    Mail::assertQueued(SiteContactMail::class, function (SiteContactMail $mail): bool {
        return $mail->hasTo('comercial@gestaohuberp.com.br')
            && $mail->lead['company'] === 'Locadora Exemplo'
            && ! array_key_exists('website', $mail->lead);
    });
});

test('contact form rejects invalid data and honeypot submissions', function (array $payload, string $field) {
    Mail::fake();

    $this->post(SITE_HOST.'/contato', $payload)
        ->assertRedirect(SITE_HOST.'#contato')
        ->assertSessionHasErrors($field);

    Mail::assertNothingOutgoing();
})->with([
    'missing e-mail' => [['name' => 'Maria'], 'email'],
    'unknown segment' => [['name' => 'Maria', 'email' => 'maria@empresa.com.br', 'segment' => 'nope'], 'segment'],
    'honeypot filled' => [['name' => 'Bot', 'email' => 'bot@spam.com', 'website' => 'http://spam'], 'website'],
]);
