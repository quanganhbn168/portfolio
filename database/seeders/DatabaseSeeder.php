<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\LaravelSettings\Support\SettingsCacheFactory;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach (app(SettingsCacheFactory::class)->all() as $settingsCache) {
            $settingsCache->clear();
        }

        $this->call([
            WebsiteSettingsSeeder::class,
            SystemPageSeeder::class,
            ProjectCategorySeeder::class,
        ]);

        // Dự án, bài viết, dịch vụ và bảng giá không seed mẫu nữa: kéo từ webappbacninh bằng nút trong
        // admin → Đồng bộ webappbacninh (hoặc php artisan sync:webappbacninh).

        // Tạo robots.txt và sitemap.xml tĩnh trong public từ dữ liệu vừa seed.
        $this->command?->call('seo:files:generate');
    }
}
