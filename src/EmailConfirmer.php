<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailError;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailException;
use Stijnhau\AccountEmailBundle\Internal\EmailAllowance;
use Stijnhau\AccountEmailBundle\Internal\LinkSigner;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;
use Symfony\Component\HttpFoundation\Request;

/** Proves that someone who signed up owns the address they gave. */
final readonly class EmailConfirmer
{
    public function __construct(
        private LinkSigner $signer,
        private AccountMailerInterface $mailer,
        private EmailAllowance $allowance,
        private EntityManagerInterface $entityManager,
        private string $route,
    ) {
    }

    /** The email right after signing up. Doesn't count towards the limit. */
    public function sendLink(AccountEmailUserInterface $user): void
    {
        $this->mailer->sendConfirmation($user, $this->signer->sign($this->route, $user, (string) $user->getEmail()));
    }

    /**
     * Another one, because the user asked.
     *
     * @throws AccountEmailException AlreadyConfirmed or TooManyEmails
     */
    public function resend(AccountEmailUserInterface $user): void
    {
        if ($user->isVerified()) {
            throw new AccountEmailException(AccountEmailError::AlreadyConfirmed);
        }

        $this->allowance->consume($user);
        $this->sendLink($user);
    }

    /**
     * The user opened the link: $request is that request, $user the one its id names.
     *
     * @return bool true when this link just confirmed the address. False when
     *              the address was confirmed before: then NOTHING about the
     *              request was checked and anyone may have made it, so never
     *              log the user in on false.
     *
     * @throws AccountEmailException LinkExpired or LinkInvalid
     */
    public function confirm(Request $request, AccountEmailUserInterface $user): bool
    {
        if ($user->isVerified()) {
            return false;
        }

        $this->signer->check($request, $user, (string) $user->getEmail());

        $user->setVerified(true);
        $this->entityManager->flush();

        return true;
    }
}
