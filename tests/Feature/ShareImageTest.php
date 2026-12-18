<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Settings\WebsiteSettings;
use Awcodes\Curator\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShareImageTest extends TestCase
{
    use RefreshDatabase;

    private function image(string $path): Media
    {
        return Media::query()->create([
            'disk' => 'public',
            'directory' => 'media',
            'visibility' => 'public',
            'name' => basename($path),
            'path' => $path,
            'type' => 'image/png',
            'ext' => 'png',
        ]);
    }

    public function test_home_uses_the_default_share_image_from_settings(): void
    {
        $default = $this->image('media/share-default.png');

        $website = app(WebsiteSettings::class);
        $website->seo_image_media_id = $default->getKey();
        $website->save();

        $this->get(route('home'))->assertOk()
            ->assertSee('<meta property="og:image" content="'.$default->url.'">', false)
            ->assertSee('<meta name="twitter:image" content="'.$default->url.'">', false)
            ->assertDontSee('no-image.png');
    }

    public function test_a_page_with_its_own_share_image_keeps_it(): void
    {
        $default = $this->image('media/share-default.png');
        $own = $this->image('media/share-own.png');

        $website = app(WebsiteSettings::class);
        $website->seo_image_media_id = $default->getKey();
        $website->save();

        Page::query()->system()->where('system_key', 'home')->update(['seo_image_media_id' => $own->getKey()]);

        $this->get(route('home'))->assertOk()
            ->assertSee('<meta property="og:image" content="'.$own->url, false)
            ->assertDontSee('<meta property="og:image" content="'.$default->url, false);
    }
}
