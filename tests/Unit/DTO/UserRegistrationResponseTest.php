<?php

namespace Shellock\Tests\Unit\DTO;

use Shellock\DTO\UserRegistrationResponse;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UserRegistrationResponse::class)]
class UserRegistrationResponseTest extends TestCase
{
    public function testJsonSerialize(): void
    {
        $response = new UserRegistrationResponse(
            'User registered successfully',
            'user-123',
            'unit-456'
        );

        $expected = [
            'message' => 'User registered successfully',
            'userId' => 'user-123',
            'unitId' => 'unit-456'
        ];

        $this->assertEquals($expected, $response->jsonSerialize());
    }

    public function testGetters(): void
    {
        $response = new UserRegistrationResponse(
            'Test message',
            'user-id',
            'unit-id'
        );

        $this->assertEquals('Test message', $response->getMessage());
        $this->assertEquals('user-id', $response->getUserId());
        $this->assertEquals('unit-id', $response->getUnitId());
    }
}