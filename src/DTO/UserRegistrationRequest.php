<?php

namespace Shellock\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class UserRegistrationRequest
{
    #[Assert\NotBlank]
    #[Assert\Email]
    public string $email;

    #[Assert\NotBlank]
    #[Assert\Length(min: 6)]
    public string $password;

    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 255)]
    public string $username;

    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 255)]
    public string $unitName;

    public ?string $unitDescription = null;

    public function __construct(
        string $email = '',
        string $password = '',
        string $username = '',
        string $unitName = '',
        ?string $unitDescription = null
    ) {
        $this->email = $email;
        $this->password = $password;
        $this->username = $username;
        $this->unitName = $unitName;
        $this->unitDescription = $unitDescription;
    }
}