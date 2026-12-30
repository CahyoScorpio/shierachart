<?php

namespace Tests;

use App\Scrapers\HostResolver;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDns();
    }

    /**
     * Tes tidak menyentuh DNS sungguhan: host yang tidak disebut dianggap beralamat publik.
     *
     * @param  array<string, array<int, string>>  $hosts
     */
    protected function fakeDns(array $hosts = []): void
    {
        $this->app->instance(HostResolver::class, new class($hosts) extends HostResolver
        {
            public function __construct(private array $hosts) {}

            public function resolve(string $host): array
            {
                return $this->hosts[$host] ?? ['93.184.215.14'];
            }
        });
    }
}
