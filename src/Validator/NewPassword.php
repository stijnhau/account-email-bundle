<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Validator;

use Symfony\Component\Validator\Constraints\Compound;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Constraints\PasswordStrength;
use Symfony\Component\Validator\Constraints\Sequentially;

/**
 * What every new password has to meet: when signing up, changing it and
 * resetting it. Passwords chosen before keep working. No options on purpose,
 * so that no form is easier than another.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class NewPassword extends Compound
{
    public const int MIN_LENGTH = 12;

    protected function getConstraints(array $options): array
    {
        // One message at a time, and only a password that passes the rest is looked up.
        return [new Sequentially([
            new NotBlank(message: 'Please enter a password.'),
            // 4096 is the most Symfony's password hashers accept.
            new Length(min: self::MIN_LENGTH, max: 4096, minMessage: 'Your password should be at least {{ limit }} characters.'),
            new PasswordStrength(),
            // Have I Been Pwned: only 5 characters of the hash leave the server.
            // An outage there must not stop anyone from signing up.
            new NotCompromisedPassword(skipOnError: true),
        ])];
    }
}
