<?php

namespace App\Http\Resources;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * Base resource with an explicit field allow-list.
 *
 * Attributes go through the model's own serialisation (casts, date formats,
 * $hidden / makeHidden), so the output matches what the API returned before
 * resources existed. Fields that are not on the model (e.g. a column left out
 * of a select, or a withCount alias) are skipped, and relations are only
 * included when loaded. New database columns no longer leak into responses
 * until they are added here.
 */
abstract class ModelResource extends JsonResource
{
    /** @var list<string> attribute keys this resource may expose */
    protected array $fields = [];

    /** @var array<string, class-string<JsonResource>> relation name => resource */
    protected array $relations = [];

    public function toArray(Request $request): array
    {
        $data = Arr::only($this->resource->attributesToArray(), $this->fields);

        foreach ($this->relations as $name => $resource) {
            if (! $this->resource->relationLoaded($name)) {
                continue;
            }

            $related = $this->resource->getRelation($name);

            $data[$name] = match (true) {
                $related === null => null,
                $related instanceof Collection => $resource::collection($related),
                default => new $resource($related),
            };
        }

        return $data;
    }
}
