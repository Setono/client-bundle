<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Unit\DependencyInjection;

use Matthias\SymfonyConfigTest\PhpUnit\ConfigurationTestCaseTrait;
use PHPUnit\Framework\TestCase;
use Setono\ClientBundle\DependencyInjection\Configuration;

final class ConfigurationTest extends TestCase
{
    use ConfigurationTestCaseTrait;

    protected function getConfiguration(): Configuration
    {
        return new Configuration();
    }

    /**
     * @test
     */
    public function it_has_default_values(): void
    {
        $this->assertProcessedConfigurationEquals([], [
            'cookie' => [
                'name' => 'setono_client_id',
                'expiration' => '+365 days',
            ],
        ]);
    }

    /**
     * @test
     */
    public function it_allows_overriding_the_values(): void
    {
        $this->assertProcessedConfigurationEquals([
            [
                'cookie' => [
                    'name' => 'client_id',
                    'expiration' => '+30 days',
                ],
            ],
        ], [
            'cookie' => [
                'name' => 'client_id',
                'expiration' => '+30 days',
            ],
        ]);
    }

    /**
     * @test
     */
    public function it_keeps_the_default_of_a_cookie_option_that_is_not_overridden(): void
    {
        $this->assertProcessedConfigurationEquals([
            ['cookie' => ['name' => 'client_id']],
        ], [
            'cookie' => [
                'name' => 'client_id',
                'expiration' => '+365 days',
            ],
        ]);
    }
}
