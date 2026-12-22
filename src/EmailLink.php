<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle;

use Symfony\Component\Translation\TranslatableMessage;

/** A link to put in an email, and how long it works. */
final readonly class EmailLink
{
    /**
     * @param int $lifetime in seconds
     */
    public function __construct(
        public string $url,
        public int $lifetime,
    ) {
    }

    /** "1 hour", "30 minutes": {{ expires_in|trans }}. */
    public function expiresIn(): TranslatableMessage
    {
        return self::duration($this->lifetime);
    }

    /**
     * @internal
     */
    public static function duration(int $seconds): TranslatableMessage
    {
        if ($seconds >= 3600 && 0 === $seconds % 3600) {
            return new TranslatableMessage('%count% hour|%count% hours', ['%count%' => intdiv($seconds, 3600)], 'StijnhauAccountEmailBundle');
        }

        return new TranslatableMessage('%count% minute|%count% minutes', ['%count%' => max(1, intdiv($seconds, 60))], 'StijnhauAccountEmailBundle');
    }
}
