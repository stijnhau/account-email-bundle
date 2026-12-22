<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Internal;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;

/**
 * Looks accounts up by address, upper and lower case alike.
 *
 * @internal
 */
final readonly class UserFinder
{
    /**
     * @param class-string<AccountEmailUserInterface> $userClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $userClass,
    ) {
    }

    /** Of accounts that differ only in case, the one spelled exactly like $email; null when none is. */
    public function byEmail(string $email): ?AccountEmailUserInterface
    {
        $users = $this->matching($email);
        foreach ($users as $user) {
            if ($user->getEmail() === $email) {
                return $user;
            }
        }

        return 1 === \count($users) ? $users[0] : null;
    }

    public function isTaken(string $email, AccountEmailUserInterface $except): bool
    {
        return array_any($this->matching($email), static fn (AccountEmailUserInterface $user): bool => $user !== $except);
    }

    /**
     * @return list<AccountEmailUserInterface>
     */
    private function matching(string $email): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from($this->userClass, 'u')
            ->where('LOWER(u.email) = LOWER(:email)')
            ->setParameter('email', $email)
            ->getQuery()
            ->getResult();
    }
}
