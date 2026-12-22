<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Model;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * The app's user, whose address is a mapped field called "email".
 * PendingEmailTrait has the pending address.
 */
interface AccountEmailUserInterface extends PasswordAuthenticatedUserInterface
{
    /**
     * @return int|string|\Stringable|null
     */
    public function getId();

    public function getEmail(): ?string;

    /**
     * @return void|static
     */
    public function setEmail(string $email);

    /** Whether the user proved that they own their address. */
    public function isVerified(): bool;

    /**
     * @return void|static
     */
    public function setVerified(bool $verified);

    /** The address they want to change to, until they confirm it. */
    public function getPendingEmail(): ?string;

    /**
     * @return void|static
     */
    public function setPendingEmail(?string $pendingEmail);

    /**
     * @return void|static
     */
    public function setPassword(string $password);
}
