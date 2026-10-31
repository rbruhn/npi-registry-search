<?php

namespace App\Npi\Data;

readonly class OtherName
{
    public function __construct(
        public ?string $type,
        public string $name,
    ) {}
}
