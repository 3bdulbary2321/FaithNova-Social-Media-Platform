<?php

namespace App\Http\Controllers;

use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\PostResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    /**
     * Display a listing of all categories with published post counts.
     */
    public function index(): JsonResponse
    {
        $categories = Category::withCount(['posts' => function ($query) {
            $query->where('status', 'published');
        }])->get();

        return response()->json([
            'status' => 'success',
            'data' => CategoryResource::collection($categories),
        ]);
    }

    /**
     * Display a paginated list of published posts under a specific category.
     */
    public function posts(string $slug, Request $request): JsonResponse
    {
        $category = Category::where('slug', $slug)
            ->orWhere('id', $slug)
            ->withCount(['posts' => function ($query) {
                $query->where('status', 'published');
            }])
            ->first();

        if (! $category) {
            return response()->json([
                'status' => 'error',
                'message' => "Category '{$slug}' not found.",
            ], 404);
        }

        $perPage = (int) $request->input('per_page', 10);
        $posts = $category->posts()
            ->where('status', 'published')
            ->with(['user', 'media', 'category', 'tags'])
            ->withCount(['comments', 'reactions', 'likes', 'insightfuls'])
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'category' => new CategoryResource($category),
            'posts' => PostResource::collection($posts)->response()->getData(true),
        ]);
    }

    /**
     * Store a newly created category in storage (Admin only).
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Category created successfully.',
            'data' => new CategoryResource($category),
        ], 201);
    }

    /**
     * Update the specified category in storage (Admin only).
     */
    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category->update($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Category updated successfully.',
            'data' => new CategoryResource($category),
        ]);
    }

    /**
     * Remove the specified category from storage (Admin only).
     * Deleting a topic would also delete every post in it, so only empty topics can be removed.
     */
    public function destroy(Category $category): JsonResponse
    {
        $postsCount = $category->posts()->count();
        if ($postsCount > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "“{$category->name}” still has {$postsCount} ".Str::plural('post', $postsCount).'. Move or remove them before deleting this topic.',
                'posts_count' => $postsCount,
            ], 422);
        }

        $category->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Category deleted successfully.',
        ]);
    }
}
