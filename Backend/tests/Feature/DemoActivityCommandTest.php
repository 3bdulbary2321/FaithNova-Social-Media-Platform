<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoActivityCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fills_a_members_account_with_activity_and_moderator_messages(): void
    {
        $this->seed(DatabaseSeeder::class);
        $member = User::factory()->create(['username' => 'demo_member', 'email' => 'demo@example.com']);

        $this->artisan('demo:activity', ['account' => 'demo@example.com'])->assertSuccessful();

        $notifications = $member->notifications()->get();
        $this->assertSame(
            ['announcement', 'comment', 'comment', 'comment_like', 'follow', 'follow', 'message', 'reaction', 'reaction', 'reaction', 'reply', 'report_outcome'],
            $notifications->pluck('data.kind')->sort()->values()->all(),
        );
        $this->assertTrue($notifications->contains(fn ($n) => $n->data['title'] === 'Prof. Amina El-Khatib found your post insightful'));
        $this->assertGreaterThan(0, $member->notifications()->whereNotNull('read_at')->count());
        $this->assertGreaterThan(0, $member->unreadNotifications()->count());
        $this->assertSame(1, $member->posts()->where('status', 'published')->count());
        $this->assertTrue($notifications->max('created_at')->isAfter(now()->subMinutes(5)));
        $this->assertTrue($notifications->min('created_at')->isBefore(now()->subHour()));
    }

    public function test_it_fails_clearly_for_an_unknown_member(): void
    {
        $this->artisan('demo:activity', ['account' => 'nobody'])->assertFailed();
    }
}
