<?php

namespace App\Console\Commands;

use App\Support\Sync\WebappbacninhSync;
use Illuminate\Console\Command;
use Throwable;

class SyncWebappbacninhCommand extends Command
{
    protected $signature = 'sync:webappbacninh';

    protected $description = 'Kéo dự án, bài viết nổi bật, dịch vụ và bảng giá từ webappbacninh về portfolio (cũng bấm được trong admin)';

    public function handle(WebappbacninhSync $sync): int
    {
        try {
            $result = $sync->runLogged();
        } catch (Throwable $exception) {
            $this->error('Đồng bộ thất bại, dữ liệu portfolio được giữ nguyên: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Đã đồng bộ {$result['projects']} dự án, {$result['posts']} bài viết; nhập mới {$result['services']} dịch vụ, {$result['plans']} gói giá; gỡ {$result['removed']} bản không còn nổi bật.");

        return self::SUCCESS;
    }
}
