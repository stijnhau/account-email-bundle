<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Tests\App;

use Stijnhau\AccountEmailBundle\AccountMailerInterface;
use Stijnhau\AccountEmailBundle\EmailLink;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;

final class Outbox implements AccountMailerInterface
{
    /** @var list<array{string, string, ?EmailLink}> what, to whom, the link */
    public array $sent = [];

    /** @return array{string, string, ?EmailLink}|null */
    public function last(): ?array
    {
        return [] === $this->sent ? null : $this->sent[\count($this->sent) - 1];
    }

    public function sendConfirmation(AccountEmailUserInterface $user, EmailLink $link): void
    {
        $this->sent[] = ['confirm', (string) $user->getEmail(), $link];
    }

    public function sendChangeConfirmation(AccountEmailUserInterface $user, string $newEmail, EmailLink $link): void
    {
        $this->sent[] = ['change', $newEmail, $link];
    }

    public function sendEmailChanged(AccountEmailUserInterface $user, string $oldEmail): void
    {
        $this->sent[] = ['changed', $oldEmail, null];
    }

    public function sendPasswordReset(AccountEmailUserInterface $user, EmailLink $link): void
    {
        $this->sent[] = ['reset', (string) $user->getEmail(), $link];
    }
}
