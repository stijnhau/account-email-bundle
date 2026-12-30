<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Model;

/** Optional, for the bundle's own emails: how to write to this user. */
interface AccountEmailRecipientInterface
{
    /** "Hi ...,"; null for just "Hi,". */
    public function getAccountEmailName(): ?string;

    /** The language they picked; null for the language of the page that sends the email. */
    public function getLocale(): ?string;

    /** False sends them nothing at all, for a deleted account for example. */
    public function acceptsAccountEmails(): bool;
}
