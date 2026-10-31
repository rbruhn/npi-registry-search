<?php

namespace App\Npi\Data;

readonly class Taxonomy
{
    public function __construct(
        public ?string $code,
        public ?string $description,
        public ?string $state = null,
        public ?string $license = null,
        public bool $primary = false,
    ) {}
}
