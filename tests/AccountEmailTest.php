<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\AccountEmailBundle\EmailChanger;
use Stijnhau\AccountEmailBundle\EmailConfirmer;
use Stijnhau\AccountEmailBundle\EmailLink;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailError;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailException;
use Stijnhau\AccountEmailBundle\PasswordReset;
use Stijnhau\AccountEmailBundle\Tests\App\Outbox;
use Stijnhau\AccountEmailBundle\Tests\App\User;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

final class AccountEmailTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private EmailConfirmer $confirmer;
    private EmailChanger $changer;
    private PasswordReset $reset;
    private Outbox $outbox;

    protected function setUp(): void
    {
        self::bootKernel();
        $c = self::getContainer();
        $this->em = $c->get(EntityManagerInterface::class);
        $this->confirmer = $c->get('test.confirmer');
        $this->changer = $c->get('test.changer');
        $this->reset = $c->get('test.reset');
        $this->outbox = $c->get(Outbox::class);
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    public function testConfirmingAnAddress(): void
    {
        $user = $this->user('max@example.com');

        $this->confirmer->sendLink($user);

        $link = $this->lastLink('confirm', 'max@example.com');
        self::assertStringStartsWith('https://app.test/confirm/'.$user->getId().'?', $link->url);
        self::assertSame(3600, $link->lifetime);
        self::assertTrue($this->confirmer->confirm(Request::create($link->url), $user));
        self::assertTrue($this->saved($user)->isVerified());
    }

    /** What an app logs the user in on: only a link that was checked. */
    public function testOnceConfirmedNoRequestCountsAsProof(): void
    {
        $user = $this->user('max@example.com', verified: true);

        self::assertFalse($this->confirmer->confirm(Request::create('https://app.test/confirm/'.$user->getId()), $user));

        $this->assertRefused(AccountEmailError::AlreadyConfirmed, fn () => $this->confirmer->resend($user));
        self::assertSame([], $this->outbox->sent);
    }

    public function testALinkOnlyWorksUnchangedForItsOwnAccountAndAddress(): void
    {
        $user = $this->user('max@example.com');
        $other = $this->user('lewis@example.com');
        $this->confirmer->sendLink($user);
        $url = $this->lastLink('confirm', 'max@example.com')->url;

        foreach ([
            'no signature' => 'https://app.test/confirm/'.$other->getId(),
            'forged' => 'https://app.test/confirm/'.$other->getId().'?expires=9999999999&signature=forged&token=forged',
            'another account' => str_replace('/confirm/'.$user->getId(), '/confirm/'.$other->getId(), $url),
            'someone else\'s link as it is' => $url,
        ] as $url2) {
            $this->assertRefused(AccountEmailError::LinkInvalid, fn () => $this->confirmer->confirm(Request::create($url2), $other));
        }
        self::assertFalse($this->saved($other)->isVerified());

        $user->setEmail('max.new@example.com');
        $this->assertRefused(AccountEmailError::LinkInvalid, fn () => $this->confirmer->confirm(Request::create($url), $user));
    }

    public function testAnExpiredLink(): void
    {
        $user = $this->user('max@example.com');
        $helper = new \SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelper(
            self::getContainer()->get('router'),
            self::getContainer()->get('symfonycasts.verify_email.uri_signer'),
            self::getContainer()->get('symfonycasts.verify_email.query_utility'),
            self::getContainer()->get('symfonycasts.verify_email.token_generator'),
            -10,
        );
        $url = $helper->generateSignature('app_verify_email', (string) $user->getId(), 'max@example.com', ['id' => (string) $user->getId()])->getSignedUrl();

        $this->assertRefused(AccountEmailError::LinkExpired, fn () => $this->confirmer->confirm(Request::create($url), $user));
    }

    public function testChangingTheAddress(): void
    {
        $user = $this->user('max@example.com', verified: true);

        $this->changer->request($user, 'new@example.com');

        self::assertSame('max@example.com', $this->saved($user)->getEmail(), 'Not until it is confirmed.');
        $user = $this->saved($user);
        self::assertSame('new@example.com', $user->getPendingEmail());
        $link = $this->lastLink('change', 'new@example.com');

        $this->changer->confirm(Request::create($link->url), $user);

        $user = $this->saved($user);
        self::assertSame('new@example.com', $user->getEmail());
        self::assertNull($user->getPendingEmail());
        self::assertTrue($user->isVerified());
        self::assertSame(['changed', 'max@example.com', null], $this->outbox->last());
        $this->assertRefused(AccountEmailError::NothingPending, fn () => $this->changer->confirm(Request::create($link->url), $user));
    }

    public function testAConfirmationLinkDoesNotConfirmAChange(): void
    {
        $user = $this->user('max@example.com');
        $this->confirmer->sendLink($user);
        $signUpLink = $this->lastLink('confirm', 'max@example.com');
        $this->changer->request($user, 'new@example.com');

        $this->assertRefused(AccountEmailError::LinkInvalid, fn () => $this->changer->confirm(Request::create($signUpLink->url), $user));
        self::assertSame('max@example.com', $user->getEmail());
    }

    public function testOnlyTheLatestChangeCanBeConfirmedAndNoneAfterCancelling(): void
    {
        $user = $this->user('max@example.com');
        $this->changer->request($user, 'first@example.com');
        $first = $this->lastLink('change', 'first@example.com');
        $this->changer->request($user, 'second@example.com');
        $second = $this->lastLink('change', 'second@example.com');

        $this->assertRefused(AccountEmailError::LinkInvalid, fn () => $this->changer->confirm(Request::create($first->url), $user));

        $this->changer->cancel($user);
        $this->assertRefused(AccountEmailError::NothingPending, fn () => $this->changer->confirm(Request::create($second->url), $user));
        $this->assertRefused(AccountEmailError::NothingPending, fn () => $this->changer->resend($user));
    }

    public function testAnAddressInUseIsRefused(): void
    {
        $user = $this->user('max@example.com');
        $this->user('Lewis@example.com');

        $this->assertRefused(AccountEmailError::EmailInUse, fn () => $this->changer->request($user, 'lewis@EXAMPLE.com'));
        $this->assertRefused(AccountEmailError::SameEmail, fn () => $this->changer->request($user, 'MAX@example.com'));
        self::assertNull($user->getPendingEmail());
        self::assertSame([], $this->outbox->sent);
    }

    public function testAnAddressTakenMeanwhileIsNotTakenOver(): void
    {
        $user = $this->user('max@example.com');
        $this->changer->request($user, 'new@example.com');
        $link = $this->lastLink('change', 'new@example.com');
        $this->user('new@example.com');

        $this->assertRefused(AccountEmailError::EmailInUse, fn () => $this->changer->confirm(Request::create($link->url), $user));

        self::assertSame('max@example.com', $this->saved($user)->getEmail());
        self::assertNull($this->saved($user)->getPendingEmail());
    }

    public function testEmailsAskedForAreLimitedPerAccount(): void
    {
        $user = $this->user('max@example.com');
        $this->confirmer->sendLink($user);
        $this->confirmer->resend($user);
        $this->changer->request($user, 'new@example.com');

        $this->assertRefused(AccountEmailError::TooManyEmails, fn () => $this->confirmer->resend($user));
        $this->assertRefused(AccountEmailError::TooManyEmails, fn () => $this->changer->resend($user));
        $this->assertRefused(AccountEmailError::TooManyEmails, fn () => $this->changer->request($user, 'other@example.com'));
        self::assertSame('new@example.com', $user->getPendingEmail());
        self::assertCount(3, $this->outbox->sent);

        $this->confirmer->resend($this->user('lewis@example.com'));
    }

    public function testResettingAPassword(): void
    {
        $user = $this->user('Max@example.com');
        $user->setPendingEmail('hijacker@example.com');
        $this->em->flush();

        $this->reset->sendLink('max@example.com', '192.0.2.1');

        $link = $this->lastLink('reset', 'Max@example.com');
        self::assertSame(3600, $link->lifetime);
        $token = basename($link->url);
        self::assertSame('https://app.test/reset/'.$token, $link->url);
        self::assertSame($user, $this->reset->userFor($token));

        self::assertSame($user, $this->reset->reset($token, 'brand new'));

        $user = $this->saved($user);
        self::assertSame('brand new', $user->getPassword());
        self::assertTrue($user->isVerified(), 'They read that inbox.');
        self::assertNull($user->getPendingEmail());
        $this->assertRefused(AccountEmailError::ResetLinkInvalid, fn () => $this->reset->reset($token, 'again'));
        $this->assertRefused(AccountEmailError::ResetLinkInvalid, fn () => $this->reset->userFor('nonsense'));
    }

    public function testAskingForAResetGivesNothingAway(): void
    {
        $this->user('max@example.com');

        $this->reset->sendLink('nobody@example.com', '192.0.2.1');
        self::assertSame([], $this->outbox->sent);

        $this->reset->sendLink('max@example.com', '192.0.2.1');
        $this->reset->sendLink('max@example.com', '192.0.2.1');
        self::assertCount(1, $this->outbox->sent, 'The second came too soon.');
    }

    public function testResetsAreLimitedPerIpAddress(): void
    {
        $this->user('max@example.com');
        for ($i = 0; $i < 5; ++$i) {
            $this->reset->sendLink('nobody@example.com', '192.0.2.1');
        }

        $this->assertRefused(AccountEmailError::TooManyResets, fn () => $this->reset->sendLink('max@example.com', '192.0.2.1'));
        $this->assertRefused(AccountEmailError::TooManyResets, fn () => $this->reset->sendLink('nobody@example.com', '192.0.2.1'));
        self::assertSame([], $this->outbox->sent);

        $this->reset->sendLink('max@example.com', '192.0.2.2');
        self::assertCount(1, $this->outbox->sent);
    }

    public function testAnotherResetLinkCanBeAskedForAfterFifteenMinutes(): void
    {
        $user = $this->user('max@example.com');
        $this->reset->sendLink('max@example.com', '192.0.2.1');
        $age = fn (string $by) => $this->em->getConnection()->executeStatement('UPDATE ResetRequest SET requestedAt = ?', [(new \DateTimeImmutable($by))->format('Y-m-d H:i:s')]);

        $age('-14 minutes');
        $this->em->clear();
        $this->reset->sendLink('max@example.com', '192.0.2.1');
        self::assertCount(1, $this->outbox->sent);

        $age('-16 minutes');
        $this->em->clear();
        $this->reset->sendLink('max@example.com', '192.0.2.1');
        self::assertCount(2, $this->outbox->sent);
    }

    public function testAResetNeverPicksBetweenAddressesThatDifferInCase(): void
    {
        $this->user('max@example.com');
        $this->user('Max@example.com');

        $this->reset->sendLink('MAX@example.com', '192.0.2.1');
        self::assertSame([], $this->outbox->sent);

        $this->reset->sendLink('Max@example.com', '192.0.2.1');
        $this->lastLink('reset', 'Max@example.com');
    }

    public function testAResetLinkInTheOldInboxDiesWithTheChange(): void
    {
        $user = $this->user('old@example.com');
        $this->reset->sendLink('old@example.com', '192.0.2.1');
        $token = basename($this->lastLink('reset', 'old@example.com')->url);
        $this->changer->request($user, 'new@example.com');

        $this->changer->confirm(Request::create($this->lastLink('change', 'new@example.com')->url), $user);

        $this->assertRefused(AccountEmailError::ResetLinkInvalid, fn () => $this->reset->reset($token, 'stolen'));
    }

    public function testTheTextsAreTranslated(): void
    {
        $translator = self::getContainer()->get('translator');

        foreach (AccountEmailError::cases() as $error) {
            $e = new AccountEmailException($error);
            self::assertTrue($translator->getCatalogue('en')->has($error->value, 'StijnhauAccountEmailBundle'));
            self::assertSame($error->value, $e->trans($translator, 'en'));
            foreach (['nl', 'fr'] as $locale) {
                self::assertNotSame($error->value, unserialize(serialize($e->toMessage()))->trans($translator, $locale));
            }
        }

        $says = static fn (int $seconds, string $locale): string => (new EmailLink('', $seconds))->expiresIn()->trans($translator, $locale);
        self::assertSame(['1 hour', '2 hours', '1 minute', '90 minutes'], [$says(3600, 'en'), $says(7200, 'en'), $says(20, 'en'), $says(5400, 'en')]);
        self::assertSame(['1 uur', '30 minuten', '2 heures'], [$says(3600, 'nl'), $says(1800, 'nl'), $says(7200, 'fr')]);
        self::assertSame('1 hour', $this->reset->expiresIn()->trans($translator, 'en'));
    }

    private function user(string $email, bool $verified = false): User
    {
        $user = new User($email);
        $user->setVerified($verified);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function saved(User $user): User
    {
        $this->em->clear();

        return $this->em->find(User::class, $user->getId()) ?? self::fail('Gone.');
    }

    private function lastLink(string $what, string $to): EmailLink
    {
        $last = $this->outbox->last() ?? self::fail('No email.');
        self::assertSame([$what, $to], [$last[0], $last[1]]);

        return $last[2] ?? self::fail('No link.');
    }

    private function assertRefused(AccountEmailError $reason, \Closure $action): void
    {
        try {
            $action();
        } catch (AccountEmailException $e) {
            self::assertSame($reason, $e->reason);

            return;
        }
        self::fail('Not refused: '.$reason->name);
    }
}
