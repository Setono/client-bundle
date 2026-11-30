<?php

declare(strict_types=1);

namespace Setono\ClientBundle;

use Symfony\Component\HttpKernel\Bundle\Bundle;

final class SetonoClientBundle extends Bundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
