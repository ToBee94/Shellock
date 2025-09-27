<?php

namespace Shellock\DTO;

use Shellock\Entity\Unit;
use JsonSerializable;

class UnitSummary implements JsonSerializable
{
    public function __construct(
        private string $id,
        private string $name,
        private ?string $description = null
    ) {}

    public static function fromUnit(Unit $unit): self
    {
        return new self(
            $unit->getId()->toString(),
            $unit->getName(),
            $unit->getDescription()
        );
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description
        ];
    }
}