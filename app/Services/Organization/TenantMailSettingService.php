<?php

namespace App\Services\Organization;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

class TenantMailSettingService
{
    public const HOST = 'mail.smtp.host';

    public const PORT = 'mail.smtp.port';

    public const USERNAME = 'mail.smtp.username';

    public const PASSWORD = 'mail.smtp.password';

    public const ENCRYPTION = 'mail.smtp.encryption';

    public const FROM_ADDRESS = 'mail.from.address';

    public const FROM_NAME = 'mail.from.name';

    public function __construct(
        private readonly TenantSettingService $tenantSettings,
    ) {}

    /**
     * @return array{
     *     smtp_host: string,
     *     smtp_port: string,
     *     smtp_username: string,
     *     smtp_password_set: bool,
     *     smtp_encryption: string,
     *     smtp_from_address: string,
     *     smtp_from_name: string
     * }
     */
    public function all(): array
    {
        return [
            'smtp_host' => (string) ($this->tenantSettings->get(self::HOST) ?? ''),
            'smtp_port' => (string) ($this->tenantSettings->get(self::PORT) ?? '587'),
            'smtp_username' => (string) ($this->tenantSettings->get(self::USERNAME) ?? ''),
            'smtp_password_set' => filled($this->tenantSettings->get(self::PASSWORD)),
            'smtp_encryption' => $this->normalizeEncryption($this->tenantSettings->get(self::ENCRYPTION)),
            'smtp_from_address' => (string) ($this->tenantSettings->get(self::FROM_ADDRESS) ?? ''),
            'smtp_from_name' => (string) ($this->tenantSettings->get(self::FROM_NAME) ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function sync(array $data): void
    {
        $this->tenantSettings->set(self::HOST, trim((string) ($data['smtp_host'] ?? '')));
        $this->tenantSettings->set(self::PORT, (string) ($data['smtp_port'] ?? '587'));
        $this->tenantSettings->set(self::USERNAME, trim((string) ($data['smtp_username'] ?? $data['smtp_user'] ?? '')));
        $this->tenantSettings->set(self::ENCRYPTION, $this->normalizeEncryption($data['smtp_encryption'] ?? 'tls'));
        $this->tenantSettings->set(self::FROM_ADDRESS, trim((string) ($data['smtp_from_address'] ?? '')));
        $this->tenantSettings->set(self::FROM_NAME, trim((string) ($data['smtp_from_name'] ?? '')));

        $password = $data['smtp_password'] ?? null;

        if (is_string($password) && $password !== '') {
            $this->tenantSettings->set(self::PASSWORD, Crypt::encryptString($password));
        }
    }

    public function apply(): void
    {
        $config = $this->mailerConfig();

        if ($config === null) {
            return;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => $config['host'],
            'mail.mailers.smtp.port' => $config['port'],
            'mail.mailers.smtp.username' => $config['username'],
            'mail.mailers.smtp.password' => $config['password'],
            'mail.mailers.smtp.scheme' => $config['scheme'],
            'mail.from.address' => $config['from']['address'] ?: config('mail.from.address'),
            'mail.from.name' => $config['from']['name'] ?: config('mail.from.name'),
        ]);

        Mail::purge('smtp');
    }

    /**
     * Mailer sob demanda (Laravel Mail::build) com o SMTP do tenant.
     */
    public function mailer(): ?Mailer
    {
        $config = $this->mailerConfig();

        if ($config === null) {
            return null;
        }

        return Mail::build([
            'transport' => 'smtp',
            'host' => $config['host'],
            'port' => $config['port'],
            'username' => $config['username'],
            'password' => $config['password'],
            'scheme' => $config['scheme'],
            'from' => $config['from'],
        ]);
    }

    /**
     * @return array{host: string, port: int, username: ?string, password: ?string, scheme: ?string, from: array{address: string, name: string}}|null
     */
    public function mailerConfig(): ?array
    {
        $host = trim((string) ($this->tenantSettings->get(self::HOST) ?? ''));

        if ($host === '') {
            return null;
        }

        $encryption = $this->normalizeEncryption($this->tenantSettings->get(self::ENCRYPTION));
        $port = (int) ($this->tenantSettings->get(self::PORT) ?? ($encryption === 'ssl' ? 465 : 587));

        return [
            'host' => $host,
            'port' => $port > 0 ? $port : 587,
            'username' => $this->nullableString($this->tenantSettings->get(self::USERNAME)),
            'password' => $this->decryptedPassword(),
            'scheme' => $encryption === 'ssl' || $port === 465 ? 'smtps' : null,
            'from' => [
                'address' => (string) ($this->tenantSettings->get(self::FROM_ADDRESS) ?? ''),
                'name' => (string) ($this->tenantSettings->get(self::FROM_NAME) ?? ''),
            ],
        ];
    }

    private function decryptedPassword(): ?string
    {
        $stored = $this->tenantSettings->get(self::PASSWORD);

        if (! is_string($stored) || $stored === '') {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    private function normalizeEncryption(mixed $value): string
    {
        $encryption = strtolower(trim((string) ($value ?? 'tls')));

        return in_array($encryption, ['tls', 'ssl', 'none'], true) ? $encryption : 'tls';
    }

    private function nullableString(mixed $value): ?string
    {
        $string = trim((string) ($value ?? ''));

        return $string !== '' ? $string : null;
    }
}
