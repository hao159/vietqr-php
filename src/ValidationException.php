<?php

declare(strict_types=1);

namespace Hao159\VietQR;

final class ValidationException extends \InvalidArgumentException
{
    private string $field;

    public function __construct(string $field, string $reason)
    {
        // No raw bank/card/account data in exception messages.
        parent::__construct($field . ': ' . $reason);
        $this->field = $field;
    }

    public function field(): string
    {
        return $this->field;
    }
}
