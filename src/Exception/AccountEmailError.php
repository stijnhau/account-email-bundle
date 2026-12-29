<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Exception;

enum AccountEmailError: string
{
    case AlreadyConfirmed = 'Your email address is already confirmed.';
    case EmailInUse = 'There is already an account with this email.';
    case LinkExpired = 'That confirmation link has expired. Please ask for a new one.';
    case LinkInvalid = 'That confirmation link is not valid.';
    case NothingPending = 'There is no email change waiting to be confirmed.';
    case ResetLinkInvalid = 'That reset link is invalid or has expired. Please ask for a new one.';
    case SameEmail = 'That is already your email address.';
    case TooManyEmails = 'We have sent you several emails already. Please wait a while before asking for another one.';
    case TooManyResets = 'Too many reset requests from your network. Please try again later.';
}
