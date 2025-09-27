<?php

namespace Shellock\DTO;

use JsonSerializable;

class UserRegistrationResponse implements JsonSerializable
{
    public function __construct(
        private string $message,
        private string $userId,
        private string $unitId
    ) {}

    public function jsonSerialize(): array
    {
        return [
            'message' => $this->message,
            'userId' => $this->userId,
            'unitId' => $this->unitId
        ];
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    public function getUnitId(): string
    {
        return $this->unitId;
    }
}