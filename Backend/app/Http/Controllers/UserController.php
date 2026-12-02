<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\CompleteOnboardingRequest;
use App\Http\Requests\User\UpdateProfileRequest;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Models\Reaction;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UserController extends Controller
{
    /**
     * Display the specified user's public profile, stats, and published posts.
     */
    public function show(Request $request, string $username): JsonResponse
    {
        $user = User::where('username', strtolower($username))
            ->withCount(['posts', 'comments', 'reactions', 'followers', 'following'])
            ->first();

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => "Scholar or user '{$username}' not found.",
            ], 404);
        }

        // Fetch published posts with relations and counts
        $posts = $user->posts()
            ->where('status', 'published')
            ->with(['user', 'category:id,name,slug', 'media', 'tags'])
            ->withCount(['comments', 'reactions', 'likes', 'insightfuls'])
            ->latest()
            ->get();

        // Calculate reputation / reaction stats received on this user's posts
        $userPostIds = $user->posts()->pluck('id');
        $reactionsReceived = Reaction::whereIn('post_id', $userPostIds)->get();

        $stats = [
            'published_posts_count' => $posts->count(),
            'total_comments_count' => $user->comments_count,
            'reactions_received_count' => $reactionsReceived->count(),
            'likes_received_count' => $reactionsReceived->where('type', 'like')->count(),
            'insightfuls_received_count' => $reactionsReceived->where('type', 'insightful')->count(),
            'followers_count' => $user->followers_count,
            'following_count' => $user->following_count,
        ];

        $viewer = $request->user('sanctum');

        return response()->json([
            'status' => 'success',
            'user' => new UserResource($user),
            'stats' => $stats,
            'is_following' => $viewer ? $viewer->following()->whereKey($user->id)->exists() : false,
            'posts' => PostResource::collection($posts),
        ]);
    }

    /**
     * Update the authenticated user's profile details and avatar.
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if ($request->hasFile('avatar')) {
            $this->replaceAvatar($user, $request->file('avatar'));
        }

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }

        if (isset($validated['username'])) {
            $user->username = $validated['username'];
        }

        if (array_key_exists('institution', $validated)) {
            $user->institution = $validated['institution'];
        }

        if (array_key_exists('bio', $validated)) {
            $user->bio = $validated['bio'];
        }

        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully.',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Save the answers a new member gives on the welcome slides and mark onboarding as done.
     */
    public function completeOnboarding(CompleteOnboardingRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        DB::transaction(function () use ($request, $user, $validated) {
            if ($request->hasFile('avatar')) {
                $this->replaceAvatar($user, $request->file('avatar'));
            }

            $user->fill([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'institution' => $validated['institution'] ?? null,
                'referral_source' => $validated['referral_source'] ?? null,
                'bio' => $validated['bio'] ?? $user->bio,
            ]);
            $user->onboarded_at ??= now();
            $user->save();

            $user->interests()->sync($validated['interests']);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Welcome to FaithNova!',
            'user' => new UserResource($user->load('interests')->loadCount(['posts', 'comments', 'reactions'])),
        ]);
    }

    /**
     * Store a newly uploaded avatar on the public disk, removing the previous local file.
     */
    protected function replaceAvatar(User $user, UploadedFile $file): void
    {
        if ($user->avatar && ! str_starts_with($user->avatar, 'http://') && ! str_starts_with($user->avatar, 'https://')) {
            Storage::disk('public')->delete($user->avatar);
        }

        $filename = 'avatar_'.$user->id.'_'.time().'.'.$file->getClientOriginalExtension();
        $user->avatar = $file->storeAs('avatars', $filename, 'public');
    }
}
