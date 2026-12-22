<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Internal;

use Stijnhau\AccountEmailBundle\Exception\AccountEmailError;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailException;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * How many emails an account may ask for, so nobody can flood an inbox - their own or someone else's.
 *
 * @internal
 */
final readonly class EmailAllowance
{
    public function __construct(
        private ?RateLimiterFactoryInterface $limiter = null,
    ) {
    }

    public function consume(AccountEmailUserInterface $user): void
    {
        if (false === $this->limiter?->create((string) $user->getId())->consume()->isAccepted()) {
            throw new AccountEmailException(AccountEmailError::TooManyEmails);
        }
    }
}
