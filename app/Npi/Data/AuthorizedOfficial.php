<?php

namespace App\Npi\Data;

readonly class AuthorizedOfficial
{
    public function __construct(
        public string $name,
        public ?string $title = null,
        public ?string $phone = null,
    ) {}
}
