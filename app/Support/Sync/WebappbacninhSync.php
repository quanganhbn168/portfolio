<?php

namespace App\Support\Sync;

use App\Models\Post;
use App\Models\PriceGroup;
use App\Models\PricingPlan;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\Service;
use App\Models\SyncRun;
use Awcodes\Curator\Models\Media;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Kéo từ webappbacninh về portfolio: dự án và bài viết nổi bật (ghi đè mỗi lần đồng bộ),
 * dịch vụ và bảng giá (chỉ nhập một lần để có khung, sau đó chỉnh ở portfolio).
 * webappbacninh là nơi nhập dự án và bài viết; portfolio chỉ hiển thị.
 */
class WebappbacninhSync
{
    private const MAX_GALLERY = 6;

    /**
     * Chạy đồng bộ và ghi lại kết quả (hoặc lỗi) để trang quản trị hiện lần chạy gần nhất.
     *
     * @return array{projects: int, posts: int, services: int, plans: int, removed: int}
     */
    public function runLogged(): array
    {
        try {
            $result = $this->run();
        } catch (Throwable $exception) {
            SyncRun::query()->create(['succeeded' => false, 'message' => $exception->getMessage()]);

            throw $exception;
        }

        SyncRun::query()->create(['succeeded' => true, 'summary' => $result]);

        return $result;
    }

    /** @return array{projects: int, posts: int, services: int, plans: int, removed: int} */
    public function run(): array
    {
        $base = rtrim((string) config('services.webappbacninh.url'), '/');

        if ($base === '') {
            throw new RuntimeException('Chưa cấu hình WEBAPPBACNINH_URL trong .env.');
        }

        // Lấy đủ bốn danh sách trước khi ghi gì: một nguồn lỗi thì không đổi dữ liệu nào.
        $projects = $this->fetch($base.'/api/portfolio/v1/projects', 'projects');
        $posts = $this->fetch($base.'/api/portfolio/v1/posts', 'posts');
        $services = $this->fetch($base.'/api/portfolio/v1/services', 'services');
        $pricing = $this->fetch($base.'/api/portfolio/v1/pricing', 'pricing');

        $removed = 0;
        $projectIds = [];
        foreach ($projects as $index => $item) {
            $projectIds[] = $this->syncProject($item, $index);
        }
        $removed += $this->removeStale(Project::class, $projectIds);

        $postIds = [];
        foreach ($posts as $item) {
            $postIds[] = $this->syncPost($item);
        }
        $removed += $this->removeStale(Post::class, $postIds);

        // Dịch vụ và bảng giá chỉ nhập một lần để có sẵn khung: sau đó chỉnh ở portfolio (có bậc giá theo số lượng),
        // nên mục đã nhập rồi thì không bị ghi đè nữa.
        $newServices = collect($services)->filter(fn (array $item, int $index): bool => $this->importService($item, $index))->count();
        $newPlans = collect($pricing)->filter(fn (array $item, int $index): bool => $this->importPlan($item, $index))->count();

        return [
            'projects' => count($projectIds), 'posts' => count($postIds),
            'services' => $newServices, 'plans' => $newPlans, 'removed' => $removed,
        ];
    }

    /** @param array<string, mixed> $item */
    private function importService(array $item, int $index): bool
    {
        if (Service::query()->where('source_id', $item['id'])->exists()) {
            return false;
        }

        Service::query()->create([
            'source_id' => $item['id'],
            'title' => $item['title'],
            'description' => $item['description'] ?? null,
            'icon' => 'fa-code',
            'sort_order' => ($index + 1) * 10,
            'is_active' => true,
        ]);

        return true;
    }

    /** @param array<string, mixed> $item */
    private function importPlan(array $item, int $index): bool
    {
        if (PricingPlan::query()->where('source_id', $item['id'])->exists()) {
            return false;
        }

        $group = filled($item['group'] ?? null)
            ? PriceGroup::query()->firstOrCreate(['name' => $item['group']], ['sort_order' => ((int) ($item['group_order'] ?? 0)) * 10])
            : null;
        $amount = preg_replace('/\D+/', '', (string) ($item['price'] ?? ''));
        $suffix = trim((string) ($item['price_suffix'] ?? ''), " /");
        $billing = ['tháng' => 'monthly', 'năm' => 'yearly'][$suffix] ?? 'one_time';
        $unit = $billing === 'one_time' && $suffix !== '' ? $suffix : null;

        PricingPlan::query()->create([
            'source_id' => $item['id'],
            'price_group_id' => $group?->id,
            'name' => $item['name'],
            'description' => $item['summary'] ?? null,
            'kind' => $unit === 'trang' ? 'service' : 'package',
            'pricing_mode' => $amount === '' ? 'contact' : 'fixed',
            'billing' => $billing,
            'unit' => $unit,
            'unit_price' => $amount === '' ? null : (int) $amount,
            'features' => $item['features'] ?? [],
            'is_featured' => (bool) ($item['is_featured'] ?? false),
            'button_label' => $item['cta_label'] ?? null,
            'sort_order' => ($index + 1) * 10,
            'is_active' => true,
        ]);

        return true;
    }

    /** @return list<array<string, mixed>> */
    private function fetch(string $url, string $key): array
    {
        $response = Http::timeout(20)
            ->acceptJson()
            ->withOptions(['verify' => (bool) config('services.webappbacninh.verify_ssl', true)])
            ->get($url)
            ->throw()
            ->json();

        // Thiếu khoá dữ liệu nghĩa là phản hồi lỗi: dừng lại, không xoá gì ở portfolio.
        if (! is_array($response) || ! is_array($response[$key] ?? null)) {
            throw new RuntimeException("Phản hồi từ {$url} không có danh sách '{$key}'.");
        }

        return array_values($response[$key]);
    }

    /** @param array<string, mixed> $item */
    private function syncProject(array $item, int $index): int
    {
        $category = filled($item['category'] ?? null)
            ? ProjectCategory::query()->firstOrCreate(['name' => $item['category']], ['is_active' => true, 'sort_order' => 100])
            : null;

        $gallery = collect($item['gallery'] ?? [])->take(self::MAX_GALLERY)
            ->map(fn (string $url): ?int => $this->importImage($url))->filter()->values()->all();
        $coverId = $this->importImage($item['image'] ?? null) ?? ($gallery[0] ?? null);

        $project = Project::query()->firstOrNew(['source_id' => $item['id']]);
        $project->fill([
            'title' => $item['title'],
            'excerpt' => $item['excerpt'] ?? null,
            'project_category_id' => $category?->id,
            'industry' => $item['category'] ?? null,
            'client_name' => $item['client'] ?? null,
            'price' => $item['cost'] ?? null,
            'website_url' => $item['link'] ?? null,
            'technologies' => implode(', ', $item['technologies'] ?? []),
            'body' => $this->projectBody($item),
            'curator_media_id' => $coverId,
            'seo_image_media_id' => $coverId,
            'gallery' => $gallery,
            'project_status' => 'completed',
            'status' => 'published',
            'is_featured' => true,
            'sort_order' => ($index + 1) * 10,
            'source_url' => $item['url'] ?? null,
        ]);
        $project->published_at ??= now();
        $project->seo_title ??= $item['title'];
        $project->seo_description ??= $item['excerpt'] ?? null;
        $project->save();

        return $project->id;
    }

    /** @param array<string, mixed> $item */
    private function syncPost(array $item): int
    {
        $post = Post::query()->firstOrNew(['source_id' => $item['id']]);
        $post->fill([
            'title' => $item['title'],
            'excerpt' => $item['summary'] ?? null,
            'body' => $item['body_html'] ?? '',
            'status' => 'published',
            'curator_media_id' => $this->importImage($item['image'] ?? null),
            'published_at' => $item['published_at'] ?? now(),
            'source_url' => $item['url'] ?? null,
        ]);
        $post->seo_title ??= $item['title'];
        $post->seo_description ??= $item['summary'] ?? null;
        $post->save();

        return $post->id;
    }

    /** Ghép bài toán, giải pháp, kết quả và sản phẩm bàn giao thành phần nội dung của trang chi tiết. */
    private function projectBody(array $item): string
    {
        $html = '';

        if (filled($item['challenge_html'] ?? null)) {
            $html .= '<h2>Bài toán của khách hàng</h2>'.$item['challenge_html'];
        }
        if (filled($item['solution_html'] ?? null)) {
            $html .= '<h2>Giải pháp</h2>'.$item['solution_html'];
        }
        foreach (['results' => 'Kết quả', 'deliverables' => 'Sản phẩm bàn giao'] as $key => $heading) {
            if (filled($item[$key] ?? null)) {
                $html .= "<h2>{$heading}</h2><ul>".collect($item[$key])->map(fn (string $line): string => '<li>'.e($line).'</li>')->implode('').'</ul>';
            }
        }

        return $html;
    }

    /** Tải ảnh về disk public một lần cho mỗi địa chỉ; trả về id trong thư viện media. */
    private function importImage(?string $url): ?int
    {
        if (blank($url)) {
            return null;
        }

        $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)) ?: 'jpg';
        $path = 'synced/'.sha1($url).'.'.$ext;

        $existing = Media::query()->where('disk', 'public')->where('path', $path)->value('id');
        if ($existing) {
            return $existing;
        }

        $response = Http::timeout(30)
            ->withOptions(['verify' => (bool) config('services.webappbacninh.verify_ssl', true)])
            ->get($url);

        if (! $response->successful() || $response->body() === '') {
            return null;
        }

        Storage::disk('public')->put($path, $response->body());
        $size = @getimagesizefromstring($response->body()) ?: [null, null];
        $name = pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME);

        return Media::query()->create([
            'disk' => 'public', 'directory' => 'synced', 'visibility' => 'public',
            'name' => $name, 'path' => $path, 'ext' => $ext, 'size' => strlen($response->body()),
            'type' => $response->header('Content-Type') ?: 'image/'.$ext,
            'width' => $size[0], 'height' => $size[1], 'alt' => $name, 'title' => $name,
        ])->getKey();
    }

    /**
     * Xoá những bản ghi từng kéo về nhưng không còn trong danh sách nổi bật.
     * Bản ghi tự nhập ở portfolio (không có source_id) không bao giờ bị đụng tới.
     *
     * @param  class-string<Project|Post>  $model
     * @param  list<int>  $keepIds
     */
    private function removeStale(string $model, array $keepIds): int
    {
        $stale = $model::query()->whereNotNull('source_id')->whereNotIn('id', $keepIds)->get();
        $stale->each->delete();

        return $stale->count();
    }
}
