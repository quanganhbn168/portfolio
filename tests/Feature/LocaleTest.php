<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Website viết bằng tiếng Việt; các ngôn ngữ khác do GTranslate dịch ở trình duyệt, không giữ file dịch riêng. */
class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_site_is_vietnamese_and_offers_gtranslate(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('<html lang="vi"', false)
            ->assertSee('Khám phá các dự án đã triển khai')
            ->assertDontSee('Explore our delivered projects')
            ->assertSee('class="gtranslate_wrapper', false)
            ->assertSee('cdn.gtranslate.net/widgets/latest/dropdown.js', false)
            ->assertSee("default_language: 'vi'", false)
            ->assertDontSee('translate.google.com', false);
    }

    public function test_the_old_language_switch_is_gone(): void
    {
        $this->assertFalse(Route::has('language.switch'));
        $this->post('/language/en')->assertNotFound();
    }

    public function test_every_page_is_noindex_while_search_engines_are_blocked(): void
    {
        foreach ([route('home'), route('posts.index'), route('services.index')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('<meta name="robots" content="noindex, nofollow, noarchive">', false);
        }
    }
}
