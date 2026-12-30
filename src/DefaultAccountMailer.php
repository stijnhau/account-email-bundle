<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle;

use Stijnhau\AccountEmailBundle\Model\AccountEmailRecipientInterface;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The emails, ready to use: on when stijnhau_account_email.emails.app_name is
 * set and the app has no AccountMailerInterface of its own.
 *
 * Templates only get plain values, never the user, so that an email can wait in a queue.
 */
final readonly class DefaultAccountMailer implements AccountMailerInterface
{
    /**
     * @param list<string> $enabledLocales empty: any
     */
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private string $appName,
        private ?string $from,
        private string $layout,
        private bool $notifyOldAddress,
        private array $enabledLocales,
    ) {
    }

    public function sendConfirmation(AccountEmailUserInterface $user, EmailLink $link): void
    {
        $this->send($user, (string) $user->getEmail(), 'Confirm your email address', 'confirm', $this->linkContext($link));
    }

    public function sendChangeConfirmation(AccountEmailUserInterface $user, string $newEmail, EmailLink $link): void
    {
        $this->send($user, $newEmail, 'Confirm your new email address', 'confirm_change', ['newEmail' => $newEmail] + $this->linkContext($link));
    }

    public function sendEmailChanged(AccountEmailUserInterface $user, string $oldEmail): void
    {
        if ($this->notifyOldAddress) {
            $this->send($user, $oldEmail, 'Your email address was changed', 'changed', ['newEmail' => $user->getEmail()]);
        }
    }

    public function sendPasswordReset(AccountEmailUserInterface $user, EmailLink $link): void
    {
        $this->send($user, (string) $user->getEmail(), 'Reset your password', 'reset_password', $this->linkContext($link));
    }

    /**
     * @return array<string, mixed>
     */
    private function linkContext(EmailLink $link): array
    {
        return ['url' => $link->url, 'expiresIn' => $link->expiresIn()];
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(AccountEmailUserInterface $user, string $to, string $subject, string $template, array $context): void
    {
        $recipient = $user instanceof AccountEmailRecipientInterface ? $user : null;
        if (false === $recipient?->acceptsAccountEmails()) {
            return;
        }

        $name = $recipient?->getAccountEmailName();
        $locale = $recipient?->getLocale();
        if (null === $locale || ([] !== $this->enabledLocales && !\in_array($locale, $this->enabledLocales, true))) {
            $locale = $this->translator->getLocale();
        }

        $email = (new TemplatedEmail())
            ->to(new Address($to, (string) $name))
            ->subject($this->translator->trans($subject, [], 'StijnhauAccountEmailBundle', $locale))
            ->htmlTemplate('@StijnhauAccountEmail/'.$template.'.html.twig')
            ->context($context + ['layout' => $this->layout, 'appName' => $this->appName, 'name' => $name])
            // A worker renders it later, without a request to take the language from.
            ->locale($locale);
        if (null !== $this->from) {
            $email->from(Address::create($this->from));
        }

        $this->mailer->send($email);
    }
}
