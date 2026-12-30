<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle;

use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;

/**
 * The emails: DefaultAccountMailer, or a service in the app that implements
 * this, with #[AsAlias(AccountMailerInterface::class)] so that the bundle finds it.
 */
interface AccountMailerInterface
{
    /** To the user's address, which they still have to confirm. */
    public function sendConfirmation(AccountEmailUserInterface $user, EmailLink $link): void;

    /** To $newEmail - not to the user's address, which stays the old one until they open the link. */
    public function sendChangeConfirmation(AccountEmailUserInterface $user, string $newEmail, EmailLink $link): void;

    /** To $oldEmail, so the owner notices a change they didn't make. The user has the new address by now. */
    public function sendEmailChanged(AccountEmailUserInterface $user, string $oldEmail): void;

    public function sendPasswordReset(AccountEmailUserInterface $user, EmailLink $link): void;
}
