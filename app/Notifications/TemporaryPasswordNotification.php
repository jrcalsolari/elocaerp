<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TemporaryPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $plainPassword) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tenantName = tenancy()->initialized ? (tenant('trade_name') ?? tenant('name')) : config('app.name');

        return (new MailMessage)
            ->subject("Acesso ao {$tenantName}")
            ->greeting('Olá!')
            ->line("Você foi convidado para acessar {$tenantName}.")
            ->line('Use a senha provisória abaixo no primeiro acesso. Você precisará definir uma nova senha ao entrar.')
            ->line("Senha provisória: **{$this->plainPassword}**")
            ->line('Por segurança, não compartilhe esta senha.');
    }
}
