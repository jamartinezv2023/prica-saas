<?php

declare(strict_types=1);

namespace App\Shared\Application\Hateoas;

final class HalResource
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, array<string, string>> $links
     * @param array<string, mixed> $embedded
     */
    public function __construct(
        private readonly array $data,
        private readonly array $links,
        private readonly array $embedded = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $resource = $this->data;
        $resource['_links'] = $this->links;

        if ($this->embedded !== []) {
            $resource['_embedded'] = $this->embedded;
        }

        return $resource;
    }
}
