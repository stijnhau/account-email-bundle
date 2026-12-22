<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Internal;

use Stijnhau\AccountEmailBundle\EmailLink;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailError;
use Stijnhau\AccountEmailBundle\Exception\AccountEmailException;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;
use Symfony\Component\HttpFoundation\Request;
use SymfonyCasts\Bundle\VerifyEmail\Exception\ExpiredSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Links that carry the user's id, so they work on a device where the user
 * isn't signed in. The signature covers the address: a link stops working
 * once that is no longer the one being confirmed.
 *
 * @internal
 */
final readonly class LinkSigner
{
    public function __construct(
        private VerifyEmailHelperInterface $helper,
    ) {
    }

    public function sign(string $route, AccountEmailUserInterface $user, string $email): EmailLink
    {
        $signature = $this->helper->generateSignature($route, (string) $user->getId(), $email, ['id' => (string) $user->getId()]);

        // The interval counts back from the expiry, so it comes out negative.
        $lifetime = abs(new \DateTimeImmutable('@0')->add($signature->getExpiresAtIntervalInstance())->getTimestamp());

        return new EmailLink($signature->getSignedUrl(), $lifetime);
    }

    public function check(Request $request, AccountEmailUserInterface $user, string $email): void
    {
        try {
            $this->helper->validateEmailConfirmationFromRequest($request, (string) $user->getId(), $email);
        } catch (VerifyEmailExceptionInterface $e) {
            throw new AccountEmailException($e instanceof ExpiredSignatureException ? AccountEmailError::LinkExpired : AccountEmailError::LinkInvalid, $e);
        }
    }
}
