<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Exception;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Something the user can't do, or a link that doesn't work. The message is
 * English and fit to show; trans() gives it in the user's language (en, nl,
 * fr), and an app with its own wording switches on $reason.
 */
final class AccountEmailException extends \RuntimeException implements TranslatableInterface
{
    public function __construct(
        public readonly AccountEmailError $reason,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($reason->value, previous: $previous);
    }

    /** The message on its own, e.g. for a flash: that goes in the session, where an exception can't. */
    public function toMessage(): TranslatableMessage
    {
        return new TranslatableMessage($this->reason->value, [], 'StijnhauAccountEmailBundle');
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->toMessage()->trans($translator, $locale);
    }
}
