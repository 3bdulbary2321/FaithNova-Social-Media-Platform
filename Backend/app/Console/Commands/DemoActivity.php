<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\User;
use App\Notifications\ModerationNotice;
use App\Support\CommunityNotifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Fill one member's account with realistic demo activity: a published post that other seeded members
 * comment on, reply to, like and follow, plus messages from the moderation team. Everything goes through
 * the normal models, so notifications are produced by the same code that handles real activity.
 */
#[Signature('demo:activity {account : Username or email of the member who receives the activity}')]
#[Description('Create a demo post with comments, likes, follows and moderator messages for one member')]
class DemoActivity extends Command
{
    /** Seeded accounts (from DatabaseSeeder) that act in the demo. */
    protected const ACTORS = ['marcus_vance', 'amina_elkhatib', 'jsterling', 'talmansoor', 'admin'];

    public function handle(): int
    {
        $account = strtolower($this->argument('account'));
        $member = User::where('username', $account)->orWhere('email', $account)->first();
        if (! $member) {
            $this->components->error("No member found with username or email '{$account}'.");

            return self::FAILURE;
        }

        $actors = User::whereIn('username', self::ACTORS)->get()->keyBy('username');
        $missing = array_diff(self::ACTORS, $actors->keys()->all());
        $category = Category::where('slug', 'astronomy')->first() ?? Category::first();
        if ($missing || ! $category) {
            $this->components->error('Demo accounts or categories are missing ('.implode(', ', $missing ?: ['categories']).'). Run `php artisan db:seed` first.');

            return self::FAILURE;
        }

        try {
            $post = $this->play($member, $actors->all(), $category);
        } finally {
            Carbon::setTestNow();
        }

        $this->components->info("Demo activity created for {$member->name} (@{$member->username}).");
        $this->components->twoColumnDetail('Post', "#{$post->id} {$post->title}");
        $this->components->twoColumnDetail('Notifications', $member->notifications()->count().' total, '.$member->unreadNotifications()->count().' unread');

        return self::SUCCESS;
    }

    /**
     * Run the scripted activity, spacing each step out over the last three hours.
     *
     * @param  array<string, User>  $actors
     */
    protected function play(User $member, array $actors, Category $category): Post
    {
        ['marcus_vance' => $marcus, 'amina_elkhatib' => $amina, 'jsterling' => $julian, 'talmansoor' => $tariq, 'admin' => $admin] = $actors;
        $start = now();
        $at = fn (int $minutesAgo) => Carbon::setTestNow($start->copy()->subMinutes($minutesAgo));

        $at(180);
        $post = Post::create([
            'user_id' => $member->id,
            'category_id' => $category->id,
            'title' => 'Can the fine-tuning of physical constants point beyond chance?',
            'content' => "If the cosmological constant or the strength of gravity differed by a tiny fraction, stars and chemistry as we know them could not exist.\n\nPhysicists explain this with multiverse models, anthropic reasoning, or deeper laws we have not found yet. Many believers read the same numbers as a sign of purpose.\n\nWhich explanation do you find most convincing, and what evidence would change your mind?",
            'religious_reference' => 'Qur’an 54:49 — “Indeed, all things We created with predetermined measure.”',
            'scientific_reference' => 'Barnes, L. A. (2012). The Fine-Tuning of the Universe for Intelligent Life. Publications of the Astronomical Society of Australia, 29(4).',
            'status' => 'published',
        ]);
        $post->syncTagNames(['Cosmology', 'Fine-tuning', 'Philosophy']);

        $at(150);
        $marcusComment = Comment::create(['post_id' => $post->id, 'user_id' => $marcus->id, 'content' => 'Barnes’ review is a great starting point. The hard part is that we only have one universe to measure, so probabilities over “possible universes” are difficult to define.']);

        $at(140);
        Reaction::create(['post_id' => $post->id, 'user_id' => $amina->id, 'type' => 'insightful']);

        $at(120);
        Reaction::create(['post_id' => $post->id, 'user_id' => $marcus->id, 'type' => 'like']);

        $at(100);
        $memberReply = Comment::create(['post_id' => $post->id, 'user_id' => $member->id, 'parent_id' => $marcusComment->id, 'content' => 'Fair point. Do you think the multiverse avoids that problem, or just moves it one level up?']);

        $at(90);
        Comment::create(['post_id' => $post->id, 'user_id' => $julian->id, 'parent_id' => $memberReply->id, 'content' => 'Historically, this is the same debate Leibniz and Newton had about why the world is ordered the way it is. Worth reading their letters.']);

        $at(80);
        $memberReply->likers()->syncWithoutDetaching([$marcus->id]);
        CommunityNotifier::commentLiked($memberReply, $marcus);

        foreach ([70 => $amina, 60 => $julian] as $minutesAgo => $follower) {
            $at($minutesAgo);
            if ($follower->following()->syncWithoutDetaching([$member->id])['attached']) {
                CommunityNotifier::followed($follower, $member);
            }
        }

        $at(45);
        $member->notify(new ModerationNotice(
            title: 'Welcome to FaithNova',
            body: 'Thanks for starting a thoughtful discussion. Posts with clear sources, like yours, help everyone learn. Keep citing them!',
            sender: $tariq,
        ));

        $at(30);
        $member->notify(new ModerationNotice(
            title: 'Update on your report',
            body: 'Thanks for your report. Our moderators reviewed it and the content you flagged has been removed.',
            sender: $tariq,
            kind: 'report_outcome',
            context: ['outcome' => 'removed'],
        ));

        $at(15);
        $member->notify(new ModerationNotice(
            title: 'New: tags and comment likes',
            body: 'You can now add up to 5 tags to your posts and like comments you find helpful. Search also matches tags.',
            sender: $admin,
            kind: 'announcement',
        ));

        $at(5);
        Comment::create(['post_id' => $post->id, 'user_id' => $julian->id, 'content' => 'Great question. I would add that “chance” and “design” are not the only options; some argue the constants follow from a deeper necessity.']);

        $at(2);
        Reaction::create(['post_id' => $post->id, 'user_id' => $tariq->id, 'type' => 'insightful']);

        // The oldest few look already seen, so the panel shows both read and unread items.
        Carbon::setTestNow();
        $member->unreadNotifications()->where('created_at', '<=', $start->copy()->subMinutes(100))->update(['read_at' => now()]);

        return $post;
    }
}
