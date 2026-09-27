<?php

namespace Tests\Unit\Domain;

use App\Domain\Directory\FactoryDirectory;
use PHPUnit\Framework\TestCase;

class FactoryDirectoryDistanceTest extends TestCase
{
    public function test_known_distances(): void
    {
        $this->assertSame(0.0, FactoryDirectory::distanceKm(41.3, 69.2, 41.3, 69.2));
        // One degree of latitude ≈ 111.2 km on the mean-radius sphere.
        $this->assertEqualsWithDelta(111.195, FactoryDirectory::distanceKm(41.0, 69.0, 42.0, 69.0), 0.01);
        // Tashkent → Samarkand ≈ 267 km great-circle.
        $this->assertEqualsWithDelta(267.5, FactoryDirectory::distanceKm(41.311081, 69.279737, 39.654167, 66.959722), 3);
    }

    public function test_symmetric_and_antimeridian_safe(): void
    {
        $this->assertEqualsWithDelta(
            FactoryDirectory::distanceKm(41.3, 69.2, 39.6, 66.9),
            FactoryDirectory::distanceKm(39.6, 66.9, 41.3, 69.2),
            1e-9,
        );
        $this->assertEqualsWithDelta(22.24, FactoryDirectory::distanceKm(0, 179.9, 0, -179.9), 0.01);
    }
}
