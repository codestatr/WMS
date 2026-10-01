<?php

declare(strict_types=1);

namespace App\Services;

/**
 * RouteOptimizer — pure PHP, no paid API required.
 *
 * Algorithm:
 *   1. Build an N×N Haversine distance matrix for all stops.
 *   2. Nearest-neighbour greedy construction (fast, O(n²)).
 *   3. 2-opt improvement passes until no further improvement is found
 *      (or max iterations reached).
 *
 * Implements RouteOptimizerInterface so it can be swapped for an
 * OSRM/GraphHopper adapter in the future without touching any
 * controller or service code.
 *
 * Stops that have no coordinates (lat/lng = null) are appended at
 * the end of the route in their original order — they will be visited
 * after all geo-coded stops.
 */
class RouteOptimizer implements RouteOptimizerInterface
{
    private float $totalDistance = 0.0;

    // Earth radius in kilometres
    private const EARTH_RADIUS_KM = 6371.0;

    // 2-opt safety cap — prevents O(n³) blowup on large routes
    private const MAX_2OPT_PASSES = 50;

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * @param  list<array{id:int, lat:float|null, lng:float|null}>  $stops
     * @param  array|null  $vehicle  Optional; reserved for capacity-window logic
     * @return list<array>
     */
    public function optimize(array $stops, ?array $vehicle = null): array
    {
        if (count($stops) <= 2) {
            $this->totalDistance = count($stops) === 2
                ? $this->haversine($stops[0], $stops[1])
                : 0.0;
            return $stops;
        }

        // Separate stops with valid coordinates from those without
        $withCoords    = array_values(array_filter($stops, fn($s) => $s['lat'] !== null && $s['lng'] !== null));
        $withoutCoords = array_values(array_filter($stops, fn($s) => $s['lat'] === null || $s['lng'] === null));

        if (empty($withCoords)) {
            // Nothing to optimise
            $this->totalDistance = 0.0;
            return $stops;
        }

        $n      = count($withCoords);
        $matrix = $this->buildDistanceMatrix($withCoords);

        // Nearest-neighbour construction from index 0 (depot / first stop)
        $tour = $this->nearestNeighbour($n, $matrix);

        // 2-opt improvement
        $tour = $this->twoOpt($tour, $n, $matrix);

        // Compute final tour distance
        $this->totalDistance = $this->tourDistance($tour, $n, $matrix);

        // Rebuild stop array in optimized order, then append unlocated stops
        $optimized = array_map(fn($i) => $withCoords[$i], $tour);
        return array_merge($optimized, $withoutCoords);
    }

    public function totalDistanceKm(): float
    {
        return round($this->totalDistance, 2);
    }

    // ── Haversine ─────────────────────────────────────────────────────────────

    /**
     * Great-circle distance between two points in kilometres.
     *
     * @param array{lat:float, lng:float} $a
     * @param array{lat:float, lng:float} $b
     */
    public function haversine(array $a, array $b): float
    {
        $lat1 = deg2rad((float) $a['lat']);
        $lat2 = deg2rad((float) $b['lat']);
        $dLat = $lat2 - $lat1;
        $dLng = deg2rad((float) $b['lng'] - (float) $a['lng']);

        $h = sin($dLat / 2) ** 2
            + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($h)));
    }

    // ── Distance matrix ───────────────────────────────────────────────────────

    /**
     * Build an n×n symmetric distance matrix.
     *
     * @param  list<array{lat:float, lng:float}> $stops
     * @return float[][]
     */
    private function buildDistanceMatrix(array $stops): array
    {
        $n      = count($stops);
        $matrix = array_fill(0, $n, array_fill(0, $n, 0.0));

        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $d = $this->haversine($stops[$i], $stops[$j]);
                $matrix[$i][$j] = $d;
                $matrix[$j][$i] = $d;
            }
        }

        return $matrix;
    }

    // ── Nearest-neighbour construction ────────────────────────────────────────

    /** @return int[] Tour as indices into $stops */
    private function nearestNeighbour(int $n, array $matrix): array
    {
        $visited = array_fill(0, $n, false);
        $tour    = [0];
        $visited[0] = true;

        for ($step = 1; $step < $n; $step++) {
            $current = end($tour);
            $nearest = -1;
            $bestDist = PHP_FLOAT_MAX;

            for ($j = 0; $j < $n; $j++) {
                if (!$visited[$j] && $matrix[$current][$j] < $bestDist) {
                    $bestDist = $matrix[$current][$j];
                    $nearest  = $j;
                }
            }

            $tour[]         = $nearest;
            $visited[$nearest] = true;
        }

        return $tour;
    }

    // ── 2-opt improvement ─────────────────────────────────────────────────────

    /**
     * 2-opt: repeatedly swap two edges if it shortens the tour.
     * Runs until no improvement or MAX_2OPT_PASSES reached.
     *
     * @param  int[] $tour
     * @return int[]
     */
    private function twoOpt(array $tour, int $n, array $matrix): array
    {
        $improved = true;
        $passes   = 0;

        while ($improved && $passes < self::MAX_2OPT_PASSES) {
            $improved = false;
            $passes++;

            for ($i = 0; $i < $n - 1; $i++) {
                for ($j = $i + 2; $j < $n; $j++) {
                    // Skip the wrap-around edge (i=0, j=n-1) for open routes
                    if ($i === 0 && $j === $n - 1) continue;

                    $a = $tour[$i];
                    $b = $tour[$i + 1];
                    $c = $tour[$j];
                    $d = $tour[($j + 1) % $n];

                    $current = $matrix[$a][$b] + $matrix[$c][$d];
                    $swapped = $matrix[$a][$c] + $matrix[$b][$d];

                    if ($swapped < $current - 1e-10) {
                        // Reverse the segment between i+1 and j
                        $tour = array_merge(
                            array_slice($tour, 0, $i + 1),
                            array_reverse(array_slice($tour, $i + 1, $j - $i)),
                            array_slice($tour, $j)
                        );
                        $improved = true;
                    }
                }
            }
        }

        return $tour;
    }

    // ── Tour distance ─────────────────────────────────────────────────────────

    private function tourDistance(array $tour, int $n, array $matrix): float
    {
        $dist = 0.0;
        for ($i = 0; $i < $n - 1; $i++) {
            $dist += $matrix[$tour[$i]][$tour[$i + 1]];
        }
        return $dist;
    }
}
