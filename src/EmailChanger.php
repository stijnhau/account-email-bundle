<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailError;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailException;
use Stijnhau\AccountEmailBundle\Internal\EmailAllowance;
use Stijnhau\AccountEmailBundle\Internal\LinkSigner;
use Stijnhau\AccountEmailBundle\Internal\UserFinder;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;
use Symfony\Component\HttpFoundation\Request;
use SymfonyCasts\Bundle\ResetPassword\Persistence\ResetPasswordRequestRepositoryInterface;

/**
 * Moves an account to another address. The current one stays in use until the
 * user opens the link sent to the new one, so a typo locks nobody out.
 */
final readonly class EmailChanger
{
    public function __construct(
        private LinkSigner $signer,
        private AccountMailerInterface $mailer,
        private EmailAllowance $allowance,
        private UserFinder $users,
        private EntityManagerInterface $entityManager,
        private string $route,
        private ResetPasswordRequestRepositoryInterface $resetRequests,
    ) {
    }

    /**
     * Ask for the user's password first: this is how a stolen session becomes a stolen account.
     *
     * @throws AccountEmailException SameEmail, EmailInUse or TooManyEmails
     */
    public function request(AccountEmailUserInterface $user, string $newEmail): void
    {
        if (0 === strcasecmp($newEmail, (string) $user->getEmail())) {
            throw new AccountEmailException(AccountEmailError::SameEmail);
        }
        $this->assertAvailable($user, $newEmail);
        $this->allowance->consume($user);

        $user->setPendingEmail($newEmail);
        $this->entityManager->flush();

        $this->send($user, $newEmail);
    }

    /**
     * @throws AccountEmailException NothingPending or TooManyEmails
     */
    public function resend(AccountEmailUserInterface $user): void
    {
        $pending = $user->getPendingEmail() ?? throw new AccountEmailException(AccountEmailError::NothingPending);

        $this->allowance->consume($user);
        $this->send($user, $pending);
    }

    /**
     * The user opened the link: $request is that request, $user the one its
     * id names. An app that signs in by address renews the session afterwards.
     *
     * @throws AccountEmailException NothingPending, LinkExpired, LinkInvalid,
     *                               or EmailInUse when someone else took the address meanwhile
     */
    public function confirm(Request $request, AccountEmailUserInterface $user): void
    {
        $pending = $user->getPendingEmail() ?? throw new AccountEmailException(AccountEmailError::NothingPending);
        $this->signer->check($request, $user, $pending);

        try {
            $this->assertAvailable($user, $pending);
        } catch (AccountEmailException $e) {
            // It won't come free by waiting.
            $this->cancel($user);

            throw $e;
        }

        $oldEmail = (string) $user->getEmail();
        $wasVerified = $user->isVerified();
        $user->setEmail($pending);
        $user->setPendingEmail(null);
        $user->setVerified(true);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Taken between the check and the save.
            $user->setEmail($oldEmail);
            $user->setPendingEmail($pending);
            $user->setVerified($wasVerified);

            throw new AccountEmailException(AccountEmailError::EmailInUse, $e);
        }

        // A reset link still lying in the old inbox would open the account.
        if (method_exists($this->resetRequests, 'removeRequests')) {
            $this->resetRequests->removeRequests($user);
        }

        $this->mailer->sendEmailChanged($user, $oldEmail);
    }

    /** Forgets the new address; its link stops working. */
    public function cancel(AccountEmailUserInterface $user): void
    {
        $user->setPendingEmail(null);
        $this->entityManager->flush();
    }

    private function send(AccountEmailUserInterface $user, string $newEmail): void
    {
        $this->mailer->sendChangeConfirmation($user, $newEmail, $this->signer->sign($this->route, $user, $newEmail));
    }

    private function assertAvailable(AccountEmailUserInterface $user, string $email): void
    {
        if ($this->users->isTaken($email, $user)) {
            throw new AccountEmailException(AccountEmailError::EmailInUse);
        }
    }
}
