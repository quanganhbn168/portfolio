<?php

namespace Tests\Feature;

use App\Filament\Pages\SyncWebappbacninh;
use App\Filament\Resources\PricingPlans\Pages\CreatePricingPlan;
use App\Filament\Resources\PricingPlans\Pages\EditPricingPlan;
use App\Models\PricingPlan;
use App\Models\SyncRun;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPricingAndSyncTest extends TestCase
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

    public function test_pricing_form_saves_tiers_and_previews_them(): void
    {
        Livewire::test(CreatePricingPlan::class)
            ->fillForm([
                'name' => 'Landing QA', 'kind' => 'service', 'pricing_mode' => 'tiered', 'billing' => 'one_time', 'unit' => 'trang',
                'tiers' => [
                    ['min_quantity' => 1, 'unit_price' => 3_000_000],
                    ['min_quantity' => 10, 'unit_price' => 2_000_000],
                    ['min_quantity' => 30, 'unit_price' => 1_800_000],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $plan = PricingPlan::query()->where('name', 'Landing QA')->sole();
        $this->assertSame([3_000_000, 2_000_000, 1_800_000], $plan->tiers->pluck('unit_price')->all());

        Livewire::test(EditPricingPlan::class, ['record' => $plan->getKey()])
            ->assertSee('Từ 1.800.000đ')
            ->assertSee('Thử số lượng');
    }

    public function test_sync_page_runs_the_sync_and_logs_it(): void
    {
        config(['services.webappbacninh.url' => 'https://nguon.test']);
        $http = new Factory;
        Http::swap($http);
        $http->fake([
            'https://nguon.test/api/portfolio/v1/projects' => Factory::response(['projects' => []]),
            'https://nguon.test/api/portfolio/v1/posts' => Factory::response(['posts' => []]),
            'https://nguon.test/api/portfolio/v1/services' => Factory::response(['services' => []]),
            'https://nguon.test/api/portfolio/v1/pricing' => Factory::response(['pricing' => []]),
        ]);

        Livewire::test(SyncWebappbacninh::class)
            ->assertSee('Chưa đồng bộ lần nào')
            ->callAction('sync')
            ->assertNotified('Đã đồng bộ');

        $this->assertTrue(SyncRun::query()->sole()->succeeded);
    }
}
