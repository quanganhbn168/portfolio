<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RealProjectsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_18_000400_add_real_projects.php');
    }

    public function test_it_adds_every_real_project_with_its_image_and_a_working_page(): void
    {
        Storage::fake('public');
        $expected = count(json_decode(file_get_contents(database_path('data/projects/projects.json')), true));

        $this->migration()->import();

        $this->assertSame($expected, Project::query()->count());
        $this->assertSame(0, Project::query()->whereNull('curator_media_id')->count());
        $this->assertSame(0, Project::query()->whereNull('details')->count());

        $project = Project::query()->where('title', 'like', '%DVTEC%')->firstOrFail();
        $this->get('/'.$project->slug)->assertOk()->assertSee('DVTEC');
    }

    public function test_it_is_safe_to_run_again_and_keeps_projects_edited_by_hand(): void
    {
        Storage::fake('public');
        $this->migration()->import();
        $count = Project::query()->count();

        $project = Project::query()->where('title', 'like', '%DVTEC%')->firstOrFail();
        $project->update(['excerpt' => 'Đã sửa tay']);

        $this->migration()->import();

        $this->assertSame($count, Project::query()->count());
        $this->assertSame('Đã sửa tay', $project->refresh()->excerpt);
    }
}
