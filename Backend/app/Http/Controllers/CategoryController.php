<?php

namespace App\Http\Controllers;

use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\PostResource;
use App\Models\Category;
use App\Models\Post;
use App\Models\Report;
use App\Notifications\ModerationNotice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
     * Remove the specified category and every post in it, whatever its status (Admin & Moderator).
     * Each post is deleted one by one so its media files are removed and readers' feeds drop it live;
     * open reports against those posts are settled and each affected author is told once.
     */
    public function destroy(Request $request, Category $category): JsonResponse
    {
        $staff = $request->user();
        $posts = $category->posts()->with(['media', 'user'])->get();

        DB::transaction(function () use ($category, $posts) {
            Report::where('reportable_type', Post::class)
                ->whereIn('reportable_id', $posts->modelKeys())
                ->where('status', 'pending')
                ->update(['status' => 'reviewed']);

            $posts->each(fn (Post $post) => $post->deleteWithMedia());

            $category->delete();
        });

        $posts->where('user_id', '!=', $staff->id)
            ->groupBy('user_id')
            ->each(function ($authorPosts) use ($category, $staff) {
                $author = $authorPosts->first()->user;
                $count = $authorPosts->count();

                $author?->notify(new ModerationNotice(
                    title: $count === 1 ? 'Your post was removed' : 'Your posts were removed',
                    body: "A moderator removed the topic “{$category->name}”, so your {$count} ".Str::plural('post', $count).' in it '.($count === 1 ? 'was' : 'were').' removed too.',
                    sender: $staff,
                    kind: 'content_removed',
                    context: ['category_name' => $category->name, 'posts_count' => $count],
                ));
            });

        return response()->json([
            'status' => 'success',
            'message' => "Category deleted together with {$posts->count()} ".Str::plural('post', $posts->count()).'.',
            'deleted_posts_count' => $posts->count(),
        ]);
    }
}
