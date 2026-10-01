<?php

declare(strict_types=1);

namespace App\Services;

/**
 * RouteOptimizerInterface
 *
 * Decouples the core route-ordering logic from any specific algorithm.
 * A future OSRM or GraphHopper adapter only needs to implement this interface.
 */
interface RouteOptimizerInterface
{
    /**
     * Optimize the order of stops.
     *
     * @param  list<array{id:int, lat:float|null, lng:float|null}>  $stops   Stop rows with coordinates
     * @param  array|null  $vehicle  Vehicle row (may contain capacity_kg, capacity_m3)
     * @return list<array>  Same stop rows in optimized order
     */
    public function optimize(array $stops, ?array $vehicle = null): array;

    /**
     * Total estimated route distance in kilometres after the last optimize() call.
     */
    public function totalDistanceKm(): float;
}
