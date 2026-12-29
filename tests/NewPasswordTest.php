<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Stijnhau\AccountEmailBundle\Tests\App\BreachedPasswords;
use Stijnhau\AccountEmailBundle\Validator\NewPassword;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class NewPasswordTest extends KernelTestCase
{
    #[DataProvider('refused')]
    public function testAWeakPasswordIsRefusedWithOneMessage(?string $password, string $message): void
    {
        self::assertSame([$message], $this->messages($password));
        self::assertSame(0, self::getContainer()->get(BreachedPasswords::class)->lookups);
    }

    public static function refused(): iterable
    {
        yield 'none' => [null, 'Please enter a password.'];
        yield 'empty' => ['', 'Please enter a password.'];
        yield '11 characters' => ['aB3$xY7!qW9', 'Your password should be at least 12 characters.'];
        yield 'long but simple' => ['supersecret123', 'The password strength is too low. Please use a stronger password.'];
    }

    public function testABreachedPasswordIsRefusedUnlessTheServiceIsDown(): void
    {
        self::assertCount(1, $this->messages(BreachedPasswords::BREACHED));

        self::getContainer()->get(BreachedPasswords::class)->down = true;
        self::assertSame([], $this->messages(BreachedPasswords::BREACHED));
    }

    public function testAGoodPassword(): void
    {
        self::assertSame([], $this->messages('aB3$xY7!qW9zK'));
        self::assertSame([], $this->messages('a-new-secure-password'));
    }

    public function testItWorksAsAnAttribute(): void
    {
        $dto = new class {
            #[NewPassword]
            public string $password = 'short';
        };

        self::assertCount(1, self::getContainer()->get(ValidatorInterface::class)->validate($dto));
    }

    public function testTheMessagesAreTranslated(): void
    {
        $translator = self::getContainer()->get('translator');

        $translator->setLocale('nl');
        self::assertSame(['Je wachtwoord moet minstens 12 tekens lang zijn.'], $this->messages('short'));
        $translator->setLocale('fr');
        self::assertSame(['Veuillez saisir un mot de passe.'], $this->messages(''));
    }

    /** @return list<string> */
    private function messages(?string $password): array
    {
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($password, new NewPassword());

        return array_map(static fn ($v): string => (string) $v->getMessage(), iterator_to_array($violations, false));
    }
}
