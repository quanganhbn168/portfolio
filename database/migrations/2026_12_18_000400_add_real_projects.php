<?php

use App\Models\Project;
use App\Models\ProjectCategory;
use Awcodes\Curator\Models\Media;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Thêm các dự án thật (dữ liệu nằm trong database/data/projects) và ảnh của chúng.
 * Chỉ thêm, không sửa hay xoá: dự án đã có cùng tiêu đề thì bỏ qua.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Các test dựng DB trống rồi tự tạo dữ liệu; test riêng gọi import() để kiểm bước này.
        if (app()->environment('testing')) {
            return;
        }

        $this->import();
    }

    public function import(): void
    {
        $dir = database_path('data/projects');
        $rows = json_decode(file_get_contents($dir.'/projects.json'), true, 512, JSON_THROW_ON_ERROR);
        $order = (int) Project::query()->max('sort_order');

        foreach ($rows as $i => $row) {
            if (Project::query()->where('title', $row['title'])->exists()) {
                continue;
            }

            $mediaId = null;
            if ($row['image'] && is_file($file = $dir.'/images/'.$row['image'])) {
                $path = 'projects/'.$row['image'];
                Storage::disk('public')->put($path, file_get_contents($file));
                [$width, $height] = getimagesize($file);
                $mediaId = Media::query()->updateOrCreate(['disk' => 'public', 'path' => $path], [
                    'directory' => 'projects', 'visibility' => 'public', 'name' => pathinfo($path, PATHINFO_FILENAME), 'ext' => 'webp',
                    'size' => filesize($file), 'type' => 'image/webp', 'width' => $width, 'height' => $height,
                    'alt' => $row['title'], 'title' => $row['title'],
                ])->getKey();
            }

            $category = ProjectCategory::query()->firstOrCreate(['name' => $row['category']], ['is_active' => true, 'sort_order' => 100]);

            Project::query()->create([
                'project_category_id' => $category->getKey(),
                'curator_media_id' => $mediaId,
                'title' => $row['title'],
                'client_name' => $row['client_name'],
                'industry' => $row['industry'],
                'excerpt' => $row['excerpt'],
                'body' => $row['body'],
                'website_url' => $row['website_url'],
                'technologies' => $row['technologies'],
                'project_status' => $row['project_status'],
                'status' => 'published',
                'is_featured' => $row['is_featured'],
                'sort_order' => $order + ($i + 1) * 10,
                'published_at' => now(),
                'details' => $row['details'],
            ]);
        }
    }

    public function down(): void
    {
        // Dự án có thể đã được sửa trong trang quản trị nên không gỡ ngược.
    }
};
