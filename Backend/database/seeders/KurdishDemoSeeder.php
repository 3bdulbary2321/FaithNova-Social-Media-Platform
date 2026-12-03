<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Reaction;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo content in Kurdish, to show how the platform renders right-to-left text.
 *
 * Most of it is Sorani (Arabic script, right-to-left); one author writes in Kurmanji (Latin script)
 * so both Kurdish scripts appear. It covers profiles, posts with both references, tags, media,
 * nested comments, reactions, comment likes, bookmarks, follows, a post awaiting review and a report.
 *
 * Safe to run more than once: every record is looked up before it is created.
 *
 *   php artisan db:seed --class=KurdishDemoSeeder
 */
class KurdishDemoSeeder extends Seeder
{
    public function run(): void
    {
        $categories = Category::pluck('id', 'slug');

        if ($categories->isEmpty()) {
            $this->command?->warn('No categories found: run the DatabaseSeeder first.');

            return;
        }

        // ---------------------------------------------------------
        // 1. Kurdish members
        // ---------------------------------------------------------
        $aras = $this->member('aras@faithnova.com', [
            'name' => 'د. ئاراس محەمەد',
            'username' => 'aras_mohammed',
            'avatar' => 'https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?w=250&auto=format&fit=crop&q=80',
            'bio' => 'مامۆستای فیزیای گەردوونی لە زانکۆی سەلاحەددین، هەولێر. سەرنجم لەسەر سەرەتای گەردوون و یاساکانی سروشتە.',
            'institution' => 'زانکۆی سەلاحەددین',
        ]);

        $shilan = $this->member('shilan@faithnova.com', [
            'name' => 'د. شیلان ئەحمەد',
            'username' => 'shilan_ahmed',
            'avatar' => 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?w=250&auto=format&fit=crop&q=80',
            'bio' => 'توێژەری زیندەزانی گەردیلەیی لە زانکۆی سلێمانی. خولیام پەیوەندیی نێوان زانست و باوەڕە.',
            'institution' => 'زانکۆی سلێمانی',
        ]);

        $hemin = $this->member('hemin@faithnova.com', [
            'name' => 'هێمن عەزیز',
            'username' => 'hemin_aziz',
            'avatar' => 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?w=250&auto=format&fit=crop&q=80',
            'bio' => 'مێژوونووس و نووسەر؛ کار لەسەر مێژووی زانا موسڵمانەکان و کەلەپووری زانستیی کوردستان دەکەم.',
            'institution' => 'زانکۆی کۆیە',
        ]);

        $rojda = $this->member('rojda@faithnova.com', [
            'name' => 'Dr. Rojda Amedî',
            'username' => 'rojda_amedi',
            'avatar' => 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?w=250&auto=format&fit=crop&q=80',
            'bio' => 'Bijîşka pispora mêjî û demaran li Duhokê. Ez li ser têkiliya zanist û baweriyê dinivîsim.',
            'institution' => 'Zanîngeha Duhokê',
        ]);

        $aras->interests()->syncWithoutDetaching($categories->only(['astronomy', 'physics'])->values());
        $shilan->interests()->syncWithoutDetaching($categories->only(['biology', 'medicine'])->values());
        $hemin->interests()->syncWithoutDetaching($categories->only(['history', 'astronomy'])->values());
        $rojda->interests()->syncWithoutDetaching($categories->only(['medicine', 'biology'])->values());

        // ---------------------------------------------------------
        // 2. Posts
        // ---------------------------------------------------------
        $expansion = $this->post($aras, $categories['astronomy'], 30, [
            'title' => 'فراوانبوونی گەردوون و ئایەتی «وَإِنَّا لَمُوسِعُونَ»',
            'content' => "چاودێرییەکانی ئێدوین هەبڵ لە ساڵی ١٩٢٩دا دەریانخست کە گەلەستێرەکان لە یەکتر دوور دەکەونەوە، و ئەمڕۆ دەزانین کە خودی بۆشایی گەردوون بە بەردەوامی فراوان دەبێت. ئەم دۆزینەوەیە وێنەی گەردوونێکی جێگیر و نەگۆڕی هەڵوەشاندەوە کە سەدان ساڵ لە بیری زانستیدا زاڵ بوو.\n\nلەم بابەتەدا هەوڵ دەدەم بە شێوەیەکی ورد و بێ زیادەڕۆیی بەراوردێک بکەم لە نێوان ئەم دۆزینەوەیە و لێکدانەوە کلاسیکییەکانی ئایەتی ٤٧ی سوورەتی الذاریات.",
            'religious_reference' => "سوورەتی الذاریات (٥١:٤٧): «وَالسَّمَاءَ بَنَيْنَاهَا بِأَيْدٍ وَإِنَّا لَمُوسِعُونَ»\nواتا: «ئاسمانمان بە توانای خۆمان بنیات نا و بێگومان ئێمە فراوانکەرین.»\n\nتێبینی: هەندێک لە ڕاڤەکارانی کلاسیک «مُوسِعُون»یان بە واتای دەوڵەمەندی و توانا لێکداوەتەوە، بۆیە پێویستە بەراوردەکە بە وریاییەوە بکرێت.",
            'scientific_reference' => "Hubble, E. (1929). A Relation between Distance and Radial Velocity among Extra-Galactic Nebulae. PNAS 15(3): 168–173 — DOI: 10.1073/pnas.15.3.168\nیەکەم بەڵگەی چاودێرییانە بۆ پەیوەندیی ڕاستەوخۆی نێوان دووری و خێرایی دوورکەوتنەوەی گەلەستێرەکان.",
        ], ['گەردوون', 'فراوانبوون', 'هەبڵ'], 'https://images.unsplash.com/photo-1462331940025-496dfbfc7564?w=1000&auto=format&fit=crop&q=80');

        $dna = $this->post($shilan, $categories['biology'], 22, [
            'title' => 'DNA: زمانی نووسراوی ژیان لە ناو هەر خانەیەکدا',
            'content' => "هەر خانەیەکی لەشی مرۆڤ نزیکەی سێ ملیار جووتە بنکەی نیوکلیۆتیدی لەخۆ دەگرێت کە بە چوار پیتی کیمیایی (A، T، G، C) نووسراون. ئەگەر DNAی تەنها یەک خانە ڕاست بکرێتەوە، درێژییەکەی دەگاتە نزیکەی دوو مەتر.\n\nئەم ڕێکخستنە وردە پرسیارێکی قووڵ دەوروژێنێت: چۆن زانیارییەکی ئەوەندە ئاڵۆز بەم شێوە ڕێکوپێکە هەڵدەگیرێت و دەگوازرێتەوە؟ بۆچوونی ئێوە چییە؟",
            'religious_reference' => "سوورەتی فوصلت (٤١:٥٣): «سَنُرِيهِمْ آيَاتِنَا فِي الْآفَاقِ وَفِي أَنفُسِهِمْ حَتَّىٰ يَتَبَيَّنَ لَهُمْ أَنَّهُ الْحَقُّ»\nواتا: «بەم زووانە نیشانەکانی خۆمان لە ئاسۆکان و لە خودی خۆیاندا پیشانیان دەدەین، تا بۆیان ڕوون ببێتەوە کە ئەو حەقە.»",
            'scientific_reference' => "International Human Genome Sequencing Consortium (2001). Initial sequencing and analysis of the human genome. Nature 409: 860–921 — DOI: 10.1038/35057062\nیەکەم نەخشەی گشتگیری جینۆمی مرۆڤ کە نزیکەی ٣.٢ ملیار جووتە بنکەی دیاری کرد.",
        ], ['جینۆم', 'زیندەزانی', 'DNA'], 'https://images.unsplash.com/photo-1532187863486-abf9dbad1b69?w=1000&auto=format&fit=crop&q=80');

        $biruni = $this->post($hemin, $categories['history'], 14, [
            'title' => 'ئەبوو ڕەیحانی بیرونی و پێوانەکردنی قەبارەی زەوی',
            'content' => "لە سەرەتای سەدەی یازدەهەمی زایینیدا، بیرونی بە بەکارهێنانی تەنها چیایەک و ئامرازێکی سادەی پێوانەکردنی گۆشە، نیوە تیرەی زەوی خەمڵاند؛ ئەنجامەکەی کەمتر لە یەک لە سەد جیاوازە لە پێوانە هاوچەرخەکان.\n\nبیرونی باوەڕی وابوو کە لێکۆڵینەوە لە سروشت بەشێکە لە تێگەیشتن لە دروستکراوەکانی خودا، و ئەم ڕوانینە پاڵنەری سەرەکیی کارە زانستییەکانی بوو.",
            'religious_reference' => "سوورەتی آل عمران (٣:١٩٠): «إِنَّ فِي خَلْقِ السَّمَاوَاتِ وَالْأَرْضِ وَاخْتِلَافِ اللَّيْلِ وَالنَّهَارِ لَآيَاتٍ لِّأُولِي الْأَلْبَابِ»\nواتا: «بێگومان لە دروستکردنی ئاسمانەکان و زەوی و جیاوازیی شەو و ڕۆژدا نیشانە هەن بۆ خاوەن ژیرییەکان.»",
            'scientific_reference' => "al-Bīrūnī, Kitāb Taḥdīd Nihāyāt al-Amākin (c. 1025 CE), trans. Jamil Ali (1967), American University of Beirut.\nوەرگێڕانی ئینگلیزیی کتێبەکەی بیرونی کە ڕێگای پێوانەکردنی نیوە تیرەی زەوی لە ڕێگەی گۆشەی نزمبوونەوەی ئاسۆوە ڕوون دەکاتەوە.",
        ], ['مێژوو', 'بیرونی', 'زەوی']);

        $brain = $this->post($rojda, $categories['medicine'], 6, [
            'title' => 'Mêjiyê mirov: 86 milyar neuron û pirsa hişmendiyê',
            'content' => "Mêjiyê mirov bi qasî 86 milyar neuronan e û her neuronek dikare bi hezaran neuronên din re têkiliyê deyne. Lêkolînên nû nîşan didin ku xewa kûr ji bo paqijkirina mêjî ji bermahiyên metabolîk pir girîng e.\n\nEv sîstema ecêb pirsên kûr ên felsefî û olî jî derdixe holê: hişmendî ji ku tê?",
            'religious_reference' => "Sûreya Ez-Zariyat (51:21): «وَفِي أَنفُسِكُمْ ۚ أَفَلَا تُبْصِرُونَ»\nWate: «Û di nefsên we de jî [nîşan hene]; ma hûn nabînin?»",
            'scientific_reference' => "Azevedo, F. A. C. et al. (2009). Equal numbers of neuronal and nonneuronal cells make the human brain an isometrically scaled-up primate brain. Journal of Comparative Neurology 513(5): 532–541 — DOI: 10.1002/cne.21974\nXie, L. et al. (2013). Sleep drives metabolite clearance from the adult brain. Science 342(6156): 373–377 — DOI: 10.1126/science.1241224",
        ], ['Mêjî', 'Neurozanist', 'Hişmendî']);

        $light = $this->post($aras, $categories['physics'], 2, [
            'title' => 'ڕووناکی: هەم شەپۆل و هەم تەنۆلکە',
            'content' => 'ئەزموونی دوو کەلێنەکە (Double-slit) پیشانی دەدات کە ڕووناکی و تەنانەت ئەلیکترۆنەکانیش هەندێک جار وەک شەپۆل و هەندێک جار وەک تەنۆلکە ڕەفتار دەکەن. ئەم دووانەییە یەکێکە لە سەرسوڕهێنەرترین ئەنجامەکانی میکانیکی چەندایەتی و هێشتا گفتوگۆی فەلسەفیی زۆری لەسەرە.',
            'religious_reference' => "سوورەتی النور (٢٤:٣٥): «اللَّهُ نُورُ السَّمَاوَاتِ وَالْأَرْضِ»\nواتا: «خودا ڕووناکیی ئاسمانەکان و زەوییە.»",
            'scientific_reference' => 'Tonomura, A. et al. (1989). Demonstration of single-electron buildup of an interference pattern. American Journal of Physics 57(2): 117–120 — DOI: 10.1119/1.16104',
            'status' => 'pending',
        ], ['فیزیای چەندایەتی', 'ڕووناکی']);

        // ---------------------------------------------------------
        // 3. Comments and replies
        // ---------------------------------------------------------
        $darkEnergy = $this->comment($expansion, $shilan, 'بابەتێکی زۆر بەسوودە مامۆستا ئاراس. پرسیارێکم هەیە: ئایا وزەی تاریک (Dark Energy) کە خێرایی فراوانبوونەکە زیاد دەکات، تا چەند تێگەیشتراوە؟');
        $this->comment($expansion, $aras, 'سوپاس دکتۆرە شیلان. ڕاستییەکەی هێشتا سروشتی وزەی تاریک نەزانراوە؛ تەنها دەزانین نزیکەی ٦٨٪ی وزەی گەردوون پێکدەهێنێت. ئەمە یەکێکە لە گەورەترین پرسیارە کراوەکانی فیزیای هاوچەرخ.', $darkEnergy);
        $carefulReading = $this->comment($expansion, $hemin, 'زۆر جوانە کە جیاوازیت کردووە لە نێوان دەقی ئایەتەکە و لێکدانەوەکانی. ئەم وریاییە زانستییە ئەوەیە کە گفتوگۆکانمان پێویستیانە.');

        $twoMetres = $this->comment($dna, $hemin, 'ئەوەی کە دوو مەتر DNA لە ناو ناوکێکی بچووکدا جێ دەبێتەوە بەڕاستی سەرسوڕهێنەرە! سوپاس بۆ ئەم ڕوونکردنەوە سادەیە.');
        $this->comment($dna, $shilan, 'سوپاس کاک هێمن. نهێنییەکەی لە پرۆتینەکانی هیستۆندایە کە DNA بە دەوریاندا دەپێچرێتەوە، وەک دەزوو بە دەوری قەرقەرەدا.', $twoMetres);
        $this->comment($dna, $rojda, 'Gotareke pir xweş e! Ez jî di karê xwe de her roj dibînim ku laşê mirov çiqas bi hûrgilî hatiye avakirin.');

        $this->comment($biruni, $aras, 'بیرونی نموونەیەکی بێوێنەیە بۆ ئەوەی چۆن کەرەستەی سادە و بیرکردنەوەی ورد دەتوانن ئەنجامی گەورە بدەن.');

        $sleep = $this->comment($brain, $shilan, 'بابەتێکی نایابە دکتۆرە ڕۆژدا. ئەو لێکۆڵینەوەیەی ساڵی ٢٠١٣ دەربارەی خەو و پاککردنەوەی مێشک زۆر گرنگە.');
        $this->comment($brain, $rojda, 'Spas Dr. Şîlan! Belê, ew lêkolîn têgihiştina me ya derbarê xewê de bi temamî guherand.', $sleep);

        // A Kurdish comment on an English post, to show mixed-language threads.
        $englishPost = Post::where('title', 'like', 'Cosmic Singularity%')->first();
        if ($englishPost) {
            $this->comment($englishPost, $aras, 'شیکردنەوەیەکی زۆر ورد و جوانە. خۆشحاڵم کە ئەم جۆرە گفتوگۆیانە بە زمانی کوردیش دەگەنە خوێنەران.');
        }

        // ---------------------------------------------------------
        // 4. Reactions, comment likes and bookmarks
        // ---------------------------------------------------------
        $this->react($expansion, $shilan, 'insightful');
        $this->react($expansion, $hemin, 'like');
        $this->react($expansion, $rojda, 'insightful');
        $this->react($dna, $aras, 'insightful');
        $this->react($dna, $hemin, 'like');
        $this->react($dna, $rojda, 'like');
        $this->react($biruni, $aras, 'like');
        $this->react($biruni, $shilan, 'insightful');
        $this->react($brain, $shilan, 'insightful');
        $this->react($brain, $aras, 'like');

        $darkEnergy->likers()->syncWithoutDetaching([$aras->id, $hemin->id]);
        $carefulReading->likers()->syncWithoutDetaching([$aras->id, $shilan->id, $rojda->id]);
        $twoMetres->likers()->syncWithoutDetaching([$shilan->id]);
        $sleep->likers()->syncWithoutDetaching([$rojda->id, $aras->id]);

        $shilan->bookmarkedPosts()->syncWithoutDetaching([$expansion->id, $brain->id]);
        $hemin->bookmarkedPosts()->syncWithoutDetaching([$dna->id]);
        $rojda->bookmarkedPosts()->syncWithoutDetaching([$dna->id, $biruni->id]);

        // ---------------------------------------------------------
        // 5. Follows
        // ---------------------------------------------------------
        $aras->followers()->syncWithoutDetaching([$shilan->id, $hemin->id, $rojda->id]);
        $shilan->followers()->syncWithoutDetaching([$aras->id, $rojda->id]);
        $hemin->followers()->syncWithoutDetaching([$aras->id]);
        $rojda->followers()->syncWithoutDetaching([$shilan->id]);

        // ---------------------------------------------------------
        // 6. A report in Kurdish, for the moderation dashboard
        // ---------------------------------------------------------
        Report::firstOrCreate(
            ['reporter_id' => $hemin->id, 'reportable_type' => Post::class, 'reportable_id' => $light->id],
            [
                'reason' => 'پێویستی بە سەرچاوەی زیاتر هەیە',
                'notes' => 'تکایە پێش بڵاوکردنەوە ڕوونکردنەوەیەکی زیاتر دەربارەی پەیوەندیی نێوان ئایەتەکە و ئەزموونەکە زیاد بکە.',
                'status' => 'pending',
            ]
        );
    }

    /**
     * @param  array<string, string>  $profile
     */
    private function member(string $email, array $profile): User
    {
        $user = User::firstOrCreate(
            ['email' => $email],
            $profile + ['password' => Hash::make('password123'), 'role' => 'user']
        );

        if ($user->onboarded_at === null) {
            $user->forceFill(['onboarded_at' => now()])->saveQuietly();
        }

        return $user;
    }

    /**
     * @param  array<string, string>  $attributes
     * @param  list<string>  $tags
     */
    private function post(User $author, int $categoryId, int $hoursAgo, array $attributes, array $tags = [], ?string $image = null): Post
    {
        $post = Post::firstOrCreate(
            ['user_id' => $author->id, 'title' => $attributes['title']],
            $attributes + ['category_id' => $categoryId, 'status' => 'published']
        );

        if ($post->wasRecentlyCreated) {
            // Spread the posts over the last few days so the feed shows realistic times.
            $post->forceFill(['created_at' => now()->subHours($hoursAgo), 'updated_at' => now()->subHours($hoursAgo)])->saveQuietly();
            $post->syncTagNames($tags);

            if ($image) {
                PostMedia::create(['post_id' => $post->id, 'file_path' => $image, 'media_type' => 'image']);
            }
        }

        return $post;
    }

    private function comment(Post $post, User $author, string $content, ?Comment $parent = null): Comment
    {
        return Comment::firstOrCreate([
            'post_id' => $post->id,
            'user_id' => $author->id,
            'parent_id' => $parent?->id,
            'content' => $content,
        ]);
    }

    private function react(Post $post, User $user, string $type): void
    {
        Reaction::firstOrCreate(['post_id' => $post->id, 'user_id' => $user->id], ['type' => $type]);
    }
}
