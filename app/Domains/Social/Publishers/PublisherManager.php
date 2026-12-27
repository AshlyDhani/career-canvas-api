<?php

namespace App\Domains\Social\Publishers;

use InvalidArgumentException;

/** The platforms we can post to, by key. */
class PublisherManager
{
    /** @var array<string, Publisher> */
    private array $publishers = [];

    /** @param  iterable<Publisher>  $publishers */
    public function __construct(iterable $publishers)
    {
        foreach ($publishers as $publisher) {
            $this->publishers[$publisher->platform()] = $publisher;
        }
    }

    public function for(string $platform): Publisher
    {
        return $this->publishers[$platform] ?? throw new InvalidArgumentException("Unknown social platform [{$platform}].");
    }

    /** @return list<string> */
    public function platforms(): array
    {
        return array_keys($this->publishers);
    }

    /** @return array<string, Publisher> */
    public function all(): array
    {
        return $this->publishers;
    }
}
