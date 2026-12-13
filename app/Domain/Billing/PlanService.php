<?php

namespace App\Domain\Billing;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The SaaS tiers the platform admin sells: create, edit, reorder and delete.
 */
class PlanService
{
    /** Every plan in display order, with how many shops are on it. */
    public function all(): Collection
    {
        return Plan::withCount('shops')->orderBy('sort_order')->orderBy('id')->get();
    }

    public function create(array $data): Plan
    {
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? $data['name']);
        $data['limits'] = $this->limits($data['limits'] ?? []);
        $data['sort_order'] ??= (int) Plan::max('sort_order') + 1;

        return Plan::create($data)->loadCount('shops');
    }

    public function update(Plan $plan, array $data): Plan
    {
        if (array_key_exists('slug', $data)) {
            $data['slug'] = $this->uniqueSlug($data['slug'], $plan->id);
        }
        if (array_key_exists('limits', $data)) {
            $data['limits'] = $this->limits(array_merge($plan->limits ?? [], $data['limits'] ?? []));
        }

        $plan->update($data);

        return $plan->loadCount('shops');
    }

    /** A plan with shops on it cannot be deleted; hide it from sale instead. */
    public function delete(Plan $plan): void
    {
        if ($plan->shops()->exists()) {
            throw ValidationException::withMessages([
                'plan' => 'Shops are on this plan. Move them to another plan, or turn the plan off so it is no longer offered.',
            ]);
        }

        $plan->delete();
    }

    /** @param  list<int>  $ids */
    public function reorder(array $ids): void
    {
        foreach (array_values($ids) as $position => $id) {
            Plan::whereKey($id)->update(['sort_order' => $position]);
        }
    }

    /** Known limit keys only, defaults filled in. */
    private function limits(array $limits): array
    {
        return array_merge(Plan::LIMITS, Arr::only($limits, array_keys(Plan::LIMITS)));
    }

    private function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value) ?: 'plan';
        $slug = $base;
        $n = 2;
        while (Plan::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
