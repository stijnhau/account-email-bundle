<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailError;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailException;
use Stijnhau\AccountEmailBundle\Internal\UserFinder;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/** A new password for someone who forgot theirs. */
final readonly class PasswordReset
{
    public function __construct(
        private ResetPasswordHelperInterface $helper,
        private AccountMailerInterface $mailer,
        private UserFinder $users,
        private UserPasswordHasherInterface $passwordHasher,
        private EntityManagerInterface $entityManager,
        private UrlGeneratorInterface $urlGenerator,
        private string $route,
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    /**
     * Mails a link if $email has an account. Doesn't say whether it did (nor
     * that the last one was too recent): show the same page either way, or the
     * form tells anyone who has an account.
     *
     * @param string|null $clientIp Request::getClientIp(): one address can only ask so often
     *
     * @throws AccountEmailException TooManyResets, whether or not $email has an account
     */
    public function sendLink(string $email, ?string $clientIp): void
    {
        if (!$this->limiter->create($clientIp)->consume()->isAccepted()) {
            throw new AccountEmailException(AccountEmailError::TooManyResets);
        }

        $user = $this->users->byEmail($email);
        if (null === $user) {
            return;
        }

        try {
            $token = $this->helper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface) {
            return;
        }

        $url = $this->urlGenerator->generate($this->route, ['token' => $token->getToken()], UrlGeneratorInterface::ABSOLUTE_URL);
        $this->mailer->sendPasswordReset($user, new EmailLink($url, $this->helper->getTokenLifetime()));
    }

    /** How long a link works, for the page shown after asking for one. */
    public function expiresIn(): TranslatableMessage
    {
        return EmailLink::duration($this->helper->getTokenLifetime());
    }

    /**
     * Whose link this is, before showing the form.
     *
     * @throws AccountEmailException ResetLinkInvalid
     */
    public function userFor(#[\SensitiveParameter] string $token): AccountEmailUserInterface
    {
        try {
            $user = $this->helper->validateTokenAndFetchUser($token);
        } catch (ResetPasswordExceptionInterface $e) {
            throw new AccountEmailException(AccountEmailError::ResetLinkInvalid, $e);
        }
        \assert($user instanceof AccountEmailUserInterface);

        return $user;
    }

    /**
     * Sets the new password and uses up the link. The app has validated the
     * password, with the NewPassword constraint. Other sessions of the user end, as their password changed.
     *
     * @throws AccountEmailException ResetLinkInvalid
     */
    public function reset(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $plainPassword): AccountEmailUserInterface
    {
        $user = $this->userFor($token);
        $this->helper->removeResetRequest($token);

        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        // The link proved that they read this inbox.
        $user->setVerified(true);
        // Whoever asked for it may be the reason they reset their password.
        $user->setPendingEmail(null);
        $this->entityManager->flush();

        return $user;
    }
}
