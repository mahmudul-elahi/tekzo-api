<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Seo\PageSeoService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * An article can be over 1 MB, so only its own page may carry the text.
 */
class BlogListTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSchema();
        $this->mock(PageSeoService::class)->shouldReceive('forPage')->andReturn([]);

        DB::table('blog_categories')->insert(['id' => 1, 'name' => 'Guides', 'slug' => 'guides']);
        DB::table('blog_tags')->insert(['id' => 1, 'name' => 'Audio', 'slug' => 'audio']);
        DB::table('blog_posts')->insert([
            'id' => 1, 'category_id' => 1, 'title' => 'JBL Guide', 'slug' => 'jbl-guide', 'excerpt' => 'Short', 'content' => 'THE-WHOLE-ARTICLE',
            'reading_time' => 5, 'is_published' => true, 'is_featured' => true, 'is_popular' => true, 'is_trending' => true,
        ]);
        DB::table('blog_post_tags')->insert(['post_id' => 1, 'tag_id' => 1]);
    }

    #[DataProvider('lists')]
    public function test_a_list_shows_the_post_without_its_text(string $url): void
    {
        $response = $this->getJson("/api/v1/{$url}")->assertOk();

        $response->assertSee('JBL Guide')->assertDontSee('THE-WHOLE-ARTICLE');
        $this->assertStringNotContainsString('"content"', (string) $response->getContent());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function lists(): array
    {
        return [
            'all posts' => ['blogs'],
            'featured' => ['featured-blogs'],
            'recent' => ['recent-blogs'],
            'popular' => ['popular-blogs'],
            'trending' => ['trending-blogs'],
            'by tag' => ['blog-tags/audio'],
        ];
    }

    public function test_the_list_keeps_the_details_its_cards_show(): void
    {
        $this->getJson('/api/v1/blogs')->assertOk()->assertJsonFragment(['reading_time' => 5])->assertSee('Guides')->assertSee('Audio');
    }

    public function test_the_article_page_still_has_its_text(): void
    {
        $this->getJson('/api/v1/blogs/jbl-guide')->assertOk()->assertSee('THE-WHOLE-ARTICLE');
    }

    private function buildSchema(): void
    {
        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('author_id')->nullable();
            $table->string('title');
            $table->string('slug');
            $table->string('excerpt')->nullable();
            $table->longText('content');
            $table->string('thumbnail')->nullable();
            $table->string('banner')->nullable();
            $table->integer('reading_time')->nullable();
            $table->integer('views')->default(0);
            $table->integer('shares')->default(0);

            foreach (['is_featured', 'is_trending', 'is_popular', 'is_pinned', 'is_published'] as $flag) {
                $table->boolean($flag)->default(false);
            }

            $table->integer('pinned_position')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->string('meta_keywords')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['blog_categories', 'blog_tags'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug');
                $table->timestamps();
            });
        }

        Schema::create('blog_post_tags', function (Blueprint $table): void {
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('tag_id');
        });

        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->timestamps();
            });
        }
    }
}
