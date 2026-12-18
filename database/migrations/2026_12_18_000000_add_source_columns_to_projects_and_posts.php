<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dự án và bài viết được kéo từ webappbacninh mang theo id gốc, để cập nhật đúng bản ghi ở lần đồng bộ sau. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['projects', 'posts'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unsignedBigInteger('source_id')->nullable()->unique();
                $table->string('source_url', 1024)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['projects', 'posts'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn(['source_id', 'source_url']);
            });
        }
    }
};
