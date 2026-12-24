<?php

declare(strict_types=1);

namespace App\Mail\Customer;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent when a guest's first order creates their account: the login email and a generated
 * password, with a prompt to change it after signing in.
 */
class GuestAccountCreatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Spread over about four hours, so a mail server or DNS outage doesn't lose the password. */
    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600, 10800];

    public function __construct(
        public readonly string $customerName,
        public readonly string $loginEmail,
        public readonly string $password,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your '.config('app.name').' account is ready',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.customer.guest-account-created',
            with: [
                'customerName' => $this->customerName,
                'loginEmail' => $this->loginEmail,
                'password' => $this->password,
                'loginUrl' => config('services.front_base_url').'/login',
            ],
        );
    }
}
