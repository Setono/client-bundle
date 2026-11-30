<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Setono\ClientBundle\SetonoClientBundle;

final class SetonoClientBundleTest extends TestCase
{
    /**
     * @test
     */
    public function its_path_points_to_the_package_root(): void
    {
        self::assertSame(\dirname(__DIR__, 2), (new SetonoClientBundle())->getPath());
    }
}
