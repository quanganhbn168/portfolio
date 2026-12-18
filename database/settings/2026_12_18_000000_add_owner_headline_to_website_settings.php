<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Một câu nói rõ khách được lợi gì khi làm việc với chủ site, hiện ngay dưới tên trên trang chủ.
        $this->migrator->add('website.owner_headline', '');
    }
};
