<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Tests\App;

use Symfony\Component\HttpClient\Response\MockResponse;

/** Stands in for Have I Been Pwned. */
final class BreachedPasswords
{
    public const string BREACHED = 'Correct-Horse-Battery-1';

    public bool $down = false;
    public int $lookups = 0;

    public function __invoke(string $method, string $url): MockResponse
    {
        ++$this->lookups;
        $hash = strtoupper(sha1(self::BREACHED));

        return match (true) {
            $this->down => new MockResponse('', ['http_code' => 503]),
            str_ends_with($url, '/'.substr($hash, 0, 5)) => new MockResponse(substr($hash, 5).':12'),
            default => new MockResponse(str_repeat('0', 35).':1'),
        };
    }
}
