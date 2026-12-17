<?php

declare(strict_types=1);

namespace App\Services\Contact;

use App\Repositories\Contact\ContactMessageRepository;

class ContactService
{
    public function __construct(private readonly ContactMessageRepository $messages) {}

    /**
     * @param  array{name: string, phone: string, email?: string|null, subject?: string|null, message: string}  $message
     */
    public function store(array $message): void
    {
        $this->messages->create($message);
    }
}
