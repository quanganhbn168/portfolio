<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** Portfolio chưa cần lên Google: noindex, nofollow toàn site và Disallow: / trong robots.txt. Bật lại trong Cài đặt → SEO khi muốn công khai. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->update('crawl.robots_block_all', fn (): bool => true);
    }
};
