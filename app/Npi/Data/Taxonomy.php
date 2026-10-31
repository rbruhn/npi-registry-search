<?php

namespace App\Npi\Data;

readonly class Taxonomy
{
    public function __construct(
        public ?string $code,
        public ?string $description,
        public ?string $state,
        public ?string $license,
        public bool $primary,
    ) {}
}
