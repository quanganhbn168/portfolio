<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PriceGroup;
use App\Models\PricingPlan;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebappbacninhSyncTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://nguon.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.webappbacninh.url' => self::BASE]);
        Storage::fake('public');
    }

    /** @param list<array<string, mixed>> $projects */
    private function fakeFeed(array $projects, array $posts = [], array $services = [], array $pricing = []): void
    {
        $this->freshHttp()->fake([
            self::BASE.'/api/portfolio/v1/projects' => Http::response(['site' => [], 'projects' => $projects]),
            self::BASE.'/api/portfolio/v1/posts' => Http::response(['site' => [], 'posts' => $posts]),
            self::BASE.'/api/portfolio/v1/services' => Http::response(['site' => [], 'services' => $services]),
            self::BASE.'/api/portfolio/v1/pricing' => Http::response(['site' => [], 'pricing' => $pricing]),
            self::BASE.'/img/*' => Http::response('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>', 200, ['Content-Type' => 'image/svg+xml']),
        ]);
    }

    /** Http::fake() gọi lần hai không đè lần một (stub khớp đầu tiên thắng), nên mỗi lần dựng client mới. */
    private function freshHttp(): Factory
    {
        $http = new Factory;
        Http::swap($http);

        return $http;
    }

    private function item(int $id, string $title, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'slug' => 'nguon-'.$id, 'title' => $title, 'excerpt' => 'Tóm tắt '.$title, 'category' => 'Website doanh nghiệp',
            'client' => 'Khách QA', 'cost' => '10 triệu', 'link' => 'https://khach.test', 'technologies' => ['Laravel', 'MySQL'],
            'challenge_html' => '<p>Bài toán QA</p>', 'solution_html' => '<p>Giải pháp QA</p>', 'results' => ['Kết quả QA một'],
            'deliverables' => [], 'image' => self::BASE.'/img/a.svg', 'gallery' => [], 'url' => self::BASE.'/du-an/nguon-'.$id,
        ];
    }

    public function test_sync_creates_projects_and_is_idempotent(): void
    {
        $this->fakeFeed([$this->item(7, 'Dự án nguồn QA')]);

        $this->artisan('sync:webappbacninh')->assertSuccessful();
        $this->artisan('sync:webappbacninh')->assertSuccessful();

        $project = Project::query()->where('source_id', 7)->sole();
        $this->assertSame('Dự án nguồn QA', $project->title);
        $this->assertSame('Khách QA', $project->client_name);
        $this->assertSame('Laravel, MySQL', $project->technologies);
        $this->assertStringContainsString('Kết quả QA một', $project->body);
        $this->assertNotNull($project->curator_media_id);
        $this->assertSame(1, Project::query()->count());
        $this->get(route('home'))->assertOk()->assertSee('Dự án nguồn QA');
    }

    public function test_sync_removes_only_synced_items_that_left_the_feed(): void
    {
        $own = Project::create(['title' => 'Dự án tự nhập QA', 'status' => 'published']);

        $this->fakeFeed([$this->item(1, 'Giữ lại QA'), $this->item(2, 'Sẽ bị gỡ QA')]);
        $this->artisan('sync:webappbacninh')->assertSuccessful();

        $this->fakeFeed([$this->item(1, 'Giữ lại QA')]);
        $this->artisan('sync:webappbacninh')->assertSuccessful();

        $this->assertTrue(Project::query()->where('source_id', 1)->exists());
        $this->assertFalse(Project::query()->where('source_id', 2)->exists());
        $this->assertTrue($own->fresh()->exists);
    }

    public function test_failed_fetch_keeps_existing_data(): void
    {
        $this->fakeFeed([$this->item(1, 'Còn nguyên QA')]);
        $this->artisan('sync:webappbacninh')->assertSuccessful();

        $this->freshHttp()->fake([self::BASE.'/*' => Factory::response('lỗi', 500)]);
        $this->artisan('sync:webappbacninh')->assertFailed();

        $this->freshHttp()->fake([self::BASE.'/*' => Factory::response(['message' => 'khong co danh sach'])]);
        $this->artisan('sync:webappbacninh')->assertFailed();

        $this->assertTrue(Project::query()->where('source_id', 1)->exists());
    }

    public function test_sync_pulls_featured_posts(): void
    {
        $this->fakeFeed([], [[
            'id' => 5, 'slug' => 'bai-nguon', 'title' => 'Bài nguồn QA', 'summary' => 'Tóm tắt bài QA', 'body_html' => '<p>Nội dung bài QA</p>',
            'image' => null, 'published_at' => now()->subDay()->toIso8601String(), 'url' => self::BASE.'/bai-nguon',
        ]]);

        $this->artisan('sync:webappbacninh')->assertSuccessful();

        $post = Post::query()->where('source_id', 5)->sole();
        $this->assertSame('Bài nguồn QA', $post->title);
        $this->get(route('posts.index'))->assertOk()->assertSee('Bài nguồn QA');
    }

    public function test_services_and_pricing_are_imported_once_and_never_overwritten(): void
    {
        $pricing = [
            ['id' => 1, 'group' => 'Thiết kế QA', 'group_order' => 1, 'name' => 'Landing QA', 'summary' => 'Một trang', 'price_prefix' => 'Từ', 'price' => '3.000.000đ', 'price_suffix' => '/trang', 'features' => ['Responsive'], 'is_featured' => false, 'cta_label' => null],
            ['id' => 2, 'group' => 'Vận hành QA', 'group_order' => 2, 'name' => 'Bảo trì QA', 'summary' => null, 'price_prefix' => null, 'price' => '600.000đ', 'price_suffix' => '/tháng', 'features' => [], 'is_featured' => true, 'cta_label' => null],
            ['id' => 3, 'group' => 'Vận hành QA', 'group_order' => 2, 'name' => 'Phần mềm QA', 'summary' => null, 'price_prefix' => null, 'price' => 'Liên hệ', 'price_suffix' => null, 'features' => [], 'is_featured' => false, 'cta_label' => null],
        ];
        $services = [['id' => 9, 'slug' => 'dv', 'title' => 'Dịch vụ nguồn QA', 'description' => 'Mô tả QA', 'url' => self::BASE.'/dich-vu/dv']];

        $this->fakeFeed([], [], $services, $pricing);
        $this->artisan('sync:webappbacninh')->assertSuccessful();

        $landing = PricingPlan::query()->where('source_id', 1)->sole();
        $this->assertSame(['service', 'fixed', 'one_time', 'trang', 3_000_000], [$landing->kind, $landing->pricing_mode, $landing->billing, $landing->unit, $landing->unit_price]);
        $this->assertSame('monthly', PricingPlan::query()->where('source_id', 2)->value('billing'));
        $this->assertSame('contact', PricingPlan::query()->where('source_id', 3)->value('pricing_mode'));
        $this->assertSame(2, PriceGroup::query()->count());

        // Anh chỉnh gói Landing thành giá bậc thang và đổi tên dịch vụ; lần đồng bộ sau không được đè lên.
        $landing->update(['pricing_mode' => 'tiered', 'unit_price' => null]);
        $landing->tiers()->create(['min_quantity' => 1, 'unit_price' => 3_000_000]);
        $landing->tiers()->create(['min_quantity' => 10, 'unit_price' => 2_000_000]);
        Service::query()->where('source_id', 9)->update(['title' => 'Tên đã chỉnh QA']);

        $this->fakeFeed([], [], $services, $pricing);
        $this->artisan('sync:webappbacninh')->assertSuccessful();

        $this->assertSame('tiered', $landing->fresh()->pricing_mode);
        $this->assertSame(2, $landing->tiers()->count());
        $this->assertSame('Tên đã chỉnh QA', Service::query()->where('source_id', 9)->value('title'));
        $this->assertSame(3, PricingPlan::query()->count());
    }

    public function test_home_and_services_pages_show_tiered_pricing(): void
    {
        $group = PriceGroup::create(['name' => 'Nhóm QA']);
        $plan = PricingPlan::create(['price_group_id' => $group->id, 'name' => 'Landing bậc QA', 'kind' => 'service', 'pricing_mode' => 'tiered', 'unit' => 'trang', 'is_active' => true]);
        foreach ([1 => 3_000_000, 10 => 2_000_000, 30 => 1_800_000] as $min => $price) {
            $plan->tiers()->create(['min_quantity' => $min, 'unit_price' => $price]);
        }

        foreach ([route('home'), route('services.index')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Landing bậc QA')
                ->assertSee('1.800.000đ')
                ->assertSee('data-price-calc', false)
                ->assertSee('-40%', false);
        }

        $group->update(['is_active' => false]);
        $this->get(route('services.index'))->assertDontSee('Landing bậc QA');
    }

    public function test_home_links_to_more_projects_on_the_source_site(): void
    {
        config(['services.webappbacninh.url' => self::BASE]);
        $this->get(route('home'))->assertOk()->assertDontSee(self::BASE.'/du-an', false);

        Project::create(['title' => 'Có dự án QA', 'status' => 'published']);
        $this->get(route('home'))->assertSee(self::BASE.'/du-an', false);
    }
}
