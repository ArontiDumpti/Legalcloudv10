<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCategoryRequest;
use App\Http\Requests\Api\V1\UpdateCategoryRequest;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Category::class);

        return CategoryResource::collection($this->categories->list($request->user()));
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($request, $request->validated());

        return (new CategoryResource($category))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $categoryId): CategoryResource
    {
        $category = $this->categories->find($request->user(), $categoryId);
        $this->authorize('view', $category);

        return new CategoryResource($category);
    }

    public function update(UpdateCategoryRequest $request, string $categoryId): CategoryResource
    {
        $category = $this->categories->find($request->user(), $categoryId);
        $this->authorize('update', $category);

        return new CategoryResource($this->categories->update($request, $category, $request->validated()));
    }

    public function deactivate(Request $request, string $categoryId): CategoryResource
    {
        $category = $this->categories->find($request->user(), $categoryId);
        $this->authorize('deactivate', $category);

        return new CategoryResource($this->categories->deactivate($request, $category));
    }
}
