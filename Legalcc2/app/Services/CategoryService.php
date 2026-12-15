<?php

namespace App\Services;

use App\Domain\Audit\AuditLogger;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CategoryService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, Category> */
    public function list(User $actor): Collection
    {
        return Category::query()->where('organization_id', $actor->organization_id)->orderBy('name')->get();
    }

    public function find(User $actor, string $categoryId): Category
    {
        return Category::query()->where('organization_id', $actor->organization_id)->whereKey($categoryId)->firstOrFail();
    }

    /** @param  array<string, mixed>  $data */
    public function create(Request $request, array $data): Category
    {
        $category = Category::query()->create([...$data, 'organization_id' => $request->user()->organization_id]);
        $this->audit->record($request, $request->user(), 'category.created', 'category', $category->id);

        return $category;
    }

    /** @param  array<string, mixed>  $data */
    public function update(Request $request, Category $category, array $data): Category
    {
        $category->fill($data)->save();
        $this->audit->record($request, $request->user(), 'category.updated', 'category', $category->id);

        return $category;
    }

    public function deactivate(Request $request, Category $category): Category
    {
        $category->forceFill(['active' => false])->save();
        $this->audit->record($request, $request->user(), 'category.deactivated', 'category', $category->id);

        return $category;
    }
}
