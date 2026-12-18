<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bảng giá có cấu trúc: nhóm giá, gói (dịch vụ / gói trọn / sản phẩm), và các bậc giá theo số lượng
 * (1 trang 3.000.000đ, từ 10 trang 2.000.000đ/trang, từ 30 trang 1.800.000đ/trang…).
 * Giá lưu bằng số nguyên (đồng) để tính tổng và so sánh; chữ hiển thị do code dựng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::table('pricing_plans', function (Blueprint $table): void {
            $table->dropColumn(['price', 'price_note']);
        });

        Schema::table('pricing_plans', function (Blueprint $table): void {
            $table->foreignId('price_group_id')->nullable()->after('id')->constrained('price_groups')->nullOnDelete();
            // service: tính theo số lượng (trang, bài…); package: gói trọn; product: sản phẩm bán đứt.
            $table->string('kind', 16)->default('package')->after('name');
            // fixed: một mức giá; tiered: giá theo bậc số lượng; contact: liên hệ báo giá.
            $table->string('pricing_mode', 16)->default('fixed')->after('kind');
            // one_time: trả một lần; monthly / yearly: thu định kỳ.
            $table->string('billing', 16)->default('one_time')->after('pricing_mode');
            $table->string('unit', 32)->nullable()->after('billing');
            $table->unsignedBigInteger('unit_price')->nullable()->after('unit');
            $table->unsignedBigInteger('source_id')->nullable()->unique();
        });

        Schema::create('pricing_tiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pricing_plan_id')->constrained('pricing_plans')->cascadeOnDelete();
            $table->unsignedInteger('min_quantity');
            $table->unsignedBigInteger('unit_price');
            $table->timestamps();
            $table->unique(['pricing_plan_id', 'min_quantity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_tiers');

        Schema::table('pricing_plans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('price_group_id');
            $table->dropColumn(['kind', 'pricing_mode', 'billing', 'unit', 'unit_price', 'source_id']);
            $table->string('price')->default('');
            $table->string('price_note')->nullable();
        });

        Schema::dropIfExists('price_groups');
    }
};
