<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/** The column pending_email, for a user entity that couldn't change its address before. */
trait PendingEmailTrait
{
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $pendingEmail = null;

    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    public function setPendingEmail(?string $pendingEmail): void
    {
        $this->pendingEmail = $pendingEmail;
    }
}
