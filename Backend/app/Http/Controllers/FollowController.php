<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CommunityNotifier;
use App\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    /**
     * Follow or unfollow another member.
     */
    public function toggle(Request $request, User $user): JsonResponse
    {
        $follower = $request->user();

        if ($user->is($follower)) {
            return response()->json([
                'status' => 'error',
                'message' => 'You cannot follow yourself.',
            ], 422);
        }

        $result = $follower->following()->toggle($user->id);
        $isFollowing = ! empty($result['attached']);
        $followersCount = $user->followers()->count();

        if ($isFollowing) {
            CommunityNotifier::followed($follower, $user);
        }

        Realtime::feed('user.follows', [
            'user_id' => $user->id,
            'followers_count' => $followersCount,
            'follower_id' => $follower->id,
            'following_count' => $follower->following()->count(),
        ]);
        Realtime::moderation('follows.changed', ['user_id' => $user->id]);

        return response()->json([
            'status' => 'success',
            'following' => $isFollowing,
            'followers_count' => $followersCount,
        ]);
    }
}
