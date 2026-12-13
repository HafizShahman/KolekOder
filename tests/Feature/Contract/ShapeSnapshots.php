<?php

namespace Tests\Feature\Contract;

use Illuminate\Testing\TestResponse;

/**
 * Records the JSON *shape* (keys + value types, not values) of API responses
 * and fails when a later change alters it. Keeps the live frontend safe while
 * the backend is restructured.
 *
 * Snapshots live in tests/Feature/Contract/__snapshots__. A missing snapshot
 * is written on first run; delete a file (or set UPDATE_SNAPSHOTS=1) to
 * re-record it after an intentional API change.
 */
trait ShapeSnapshots
{
    protected function assertShapeSnapshot(string $name, TestResponse $response): void
    {
        $actual = [
            'status' => $response->getStatusCode(),
            'shape' => $this->shapeOf($response->json()),
        ];

        $path = __DIR__ . '/__snapshots__/' . $name . '.json';
        $encoded = json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

        if (! file_exists($path) || getenv('UPDATE_SNAPSHOTS')) {
            @mkdir(dirname($path), 0777, true);
            file_put_contents($path, $encoded);
        }

        $this->assertSame(
            json_decode(file_get_contents($path), true),
            json_decode($encoded, true),
            "API response shape for [{$name}] changed. If intentional, delete the snapshot and re-run."
        );
    }

    private function shapeOf(mixed $value): mixed
    {
        if (is_array($value)) {
            if ($value === []) {
                return [];
            }
            if (array_is_list($value)) {
                return [$this->shapeOf($value[0])];
            }
            $shape = [];
            foreach ($value as $key => $item) {
                $shape[$key] = $this->shapeOf($item);
            }
            ksort($shape); // key order is not part of the contract


            return $shape;
        }

        return get_debug_type($value);
    }
}
