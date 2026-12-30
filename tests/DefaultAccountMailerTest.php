<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Stijnhau\AccountEmailBundle\AccountMailerInterface;
use Stijnhau\AccountEmailBundle\DefaultAccountMailer;
use Stijnhau\AccountEmailBundle\EmailLink;
use Stijnhau\AccountEmailBundle\Tests\App\Outbox;
use Stijnhau\AccountEmailBundle\Tests\App\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\Email;

final class DefaultAccountMailerTest extends KernelTestCase
{
    private const string URL = 'https://app.test/confirm/1?expires=1&signature=a';

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en', ['Confirm your email address', 'Confirm your new email address', 'Your email address was changed', 'Reset your password', 'Hi Max &lt;3,', '1 hour']];
        yield 'Dutch' => ['nl', ['Bevestig je e-mailadres', 'Bevestig je nieuwe e-mailadres', 'Je e-mailadres is gewijzigd', 'Stel je wachtwoord opnieuw in', 'Hallo Max &lt;3,', '1 uur']];
        yield 'French' => ['fr', ['Confirmez votre adresse e-mail', 'Confirmez votre nouvelle adresse e-mail', 'Votre adresse e-mail a été modifiée', 'Réinitialisez votre mot de passe', 'Bonjour Max &lt;3,', '1 heure']];
    }

    /**
     * @param list<string> $texts
     */
    #[DataProvider('languages')]
    public function testEveryEmailIsInTheUsersLanguage(string $locale, array $texts): void
    {
        $user = $this->user($locale);
        self::bootKernel(['environment' => 'default_mailer']);
        // The page is in another language than the user's.
        self::getContainer()->get('translation.locale_switcher')->setLocale('nl' === $locale ? 'fr' : 'nl');

        [$confirm, $change, $changed, $reset] = $emails = $this->sendAll($user);

        self::assertSame(\array_slice($texts, 0, 4), array_map(static fn (Email $email): ?string => $email->getSubject(), $emails));
        self::assertSame(['max@app.test', 'new@app.test', 'old@app.test', 'max@app.test'], array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $emails));
        foreach ($emails as $email) {
            $html = (string) $email->getHtmlBody();
            self::assertSame('default@app.test', $email->getFrom()[0]->getAddress());
            self::assertStringContainsString('<html lang="'.$locale.'">', $html);
            self::assertStringContainsString($texts[4], $html);
            self::assertStringContainsString('Pit &amp; Wall', $html);
            self::assertStringNotContainsString('%', $html = str_replace('width="100%"', '', $html), 'Every placeholder is filled in.');
            // No English left in the others.
            self::assertSame('en' === $locale, str_contains($html, 'you') && !str_contains($html, 'vous'));
        }
        foreach ([$confirm, $change, $reset] as $email) {
            self::assertSame(3, substr_count((string) $email->getHtmlBody(), htmlspecialchars(self::URL)), 'In the button, and twice as plain link.');
            self::assertStringContainsString($texts[5], (string) $email->getHtmlBody());
        }
        self::assertStringContainsString('new@app.test', (string) $change->getHtmlBody());
        self::assertStringContainsString('max@app.test', (string) $changed->getHtmlBody());
    }

    public function testThePagesLanguageWithoutAKnownOne(): void
    {
        self::bootKernel(['environment' => 'default_mailer']);
        self::getContainer()->get('translation.locale_switcher')->setLocale('nl');

        foreach ([null, 'de'] as $locale) {
            $user = $this->user($locale);
            $user->name = null;
            $email = $this->sendAll($user)[0];
            self::assertSame('Bevestig je e-mailadres', $email->getSubject());
            self::assertStringContainsString('<p>Hallo,</p>', (string) $email->getHtmlBody());
        }
    }

    public function testAnAppsOwnDesignAndSender(): void
    {
        self::bootKernel(['environment' => 'own_design']);

        $emails = $this->sendAll($this->user('nl'));

        self::assertCount(3, $emails, 'The old address is not told.');
        self::assertStringStartsWith('<main lang="nl" data-app="Pit &amp; Wall">', (string) $emails[0]->getHtmlBody());
        self::assertSame('"Pit Wall" <pit@app.test>', $emails[0]->getFrom()[0]->toString());
    }

    public function testNothingToSomeoneWhoAcceptsNone(): void
    {
        self::bootKernel(['environment' => 'default_mailer']);
        $user = $this->user('en');
        $user->deleted = true;

        self::assertSame([], $this->sendAll($user));
    }

    public function testAnEmailCanWaitInAQueue(): void
    {
        self::bootKernel(['environment' => 'default_mailer']);
        $this->sendAll($this->user('nl'));
        $email = self::sent()[0];
        self::assertInstanceOf(TemplatedEmail::class, $email);

        $context = $email->getContext();
        self::assertSame([], array_filter($context, static fn (mixed $value): bool => $value instanceof User));
        self::assertEquals($context, unserialize(serialize($context)));
    }

    public function testAnAppsOwnMailerWins(): void
    {
        self::bootKernel();

        self::assertInstanceOf(DefaultAccountMailer::class, self::getContainer()->get('test.default_mailer'));
        self::assertInstanceOf(Outbox::class, self::getContainer()->get(AccountMailerInterface::class));
    }

    /**
     * @return list<Email>
     */
    private static function sent(): array
    {
        return self::getContainer()->get(MessageLoggerListener::class)->getEvents()->getMessages();
    }

    private function user(?string $locale): User
    {
        $user = new User('max@app.test');
        $user->name = 'Max <3';
        $user->locale = $locale;

        return $user;
    }

    /**
     * @return list<Email> the ones sent just now
     */
    private function sendAll(User $user): array
    {
        $before = \count(self::sent());
        $mailer = self::getContainer()->get(AccountMailerInterface::class);
        self::assertInstanceOf(DefaultAccountMailer::class, $mailer);
        $link = new EmailLink(self::URL, 3600);
        $mailer->sendConfirmation($user, $link);
        $mailer->sendChangeConfirmation($user, 'new@app.test', $link);
        $mailer->sendEmailChanged($user, 'old@app.test');
        $mailer->sendPasswordReset($user, $link);

        return array_values(\array_slice(self::sent(), $before));
    }
}
