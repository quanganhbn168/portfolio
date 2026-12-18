<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Models\User;
use App\Settings\CrawlSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SitemapSettingsFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('app:setup-admin')->assertSuccessful();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findByName('super_admin', 'web'));
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');
    }

    public function test_old_sitemap_groups_do_not_break_the_settings_form(): void
    {
        // Giá trị mặc định của migration cũ còn các nhóm đã bỏ: capabilities, solutions, products...
        $crawl = app(CrawlSettings::class);
        $crawl->sitemap_sections = ['pages', 'site_pages', 'capabilities', 'solutions', 'projects', 'posts', 'products', 'product_categories', 'intros', 'recruitment'];
        $crawl->save();

        Livewire::test(ManageSettings::class)
            ->assertFormSet(['sitemap_sections' => ['pages', 'site_pages', 'projects', 'posts']])
            ->fillForm([
                'site_name' => 'Portfolio QA',
                'company_name' => 'Portfolio QA',
                'seo_title' => 'Portfolio QA',
                'seo_description' => 'Portfolio QA',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['pages', 'site_pages', 'projects', 'posts'], app(CrawlSettings::class)->sitemap_sections);
    }
}
