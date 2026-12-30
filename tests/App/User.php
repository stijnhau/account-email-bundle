<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Tests\App;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\AccountEmailBundle\Model\AccountEmailRecipientInterface;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;
use Stijnhau\AccountEmailBundle\Model\PendingEmailTrait;

#[ORM\Entity]
class User implements AccountEmailUserInterface, AccountEmailRecipientInterface
{
    use PendingEmailTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public ?string $name = null;
    public ?string $locale = null;
    public bool $deleted = false;

    #[ORM\Column]
    private bool $verified = false;

    #[ORM\Column]
    private string $password = 'old';

    public function __construct(
        #[ORM\Column(unique: true)]
        private string $email,
    ) {
    }

    public function getAccountEmailName(): ?string
    {
        return $this->name;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function acceptsAccountEmails(): bool
    {
        return !$this->deleted;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }

    public function setVerified(bool $verified): void
    {
        $this->verified = $verified;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
    }
}
