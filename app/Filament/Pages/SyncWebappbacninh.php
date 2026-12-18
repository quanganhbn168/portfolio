<?php

namespace App\Filament\Pages;

use App\Models\SyncRun;
use App\Support\Sync\WebappbacninhSync;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Throwable;
use UnitEnum;

/** Nút kéo dự án, bài viết nổi bật, dịch vụ và bảng giá từ webappbacninh về; kèm lịch sử các lần bấm. */
class SyncWebappbacninh extends Page
{
    protected static ?string $slug = 'sync-webappbacninh';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?string $navigationLabel = 'Đồng bộ webappbacninh';

    protected static ?string $title = 'Đồng bộ từ webappbacninh';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.sync-webappbacninh';

    /** @return Collection<int, SyncRun> */
    public function runs(): Collection
    {
        return SyncRun::query()->latest('id')->limit(10)->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Đồng bộ ngay')
                ->icon(Heroicon::ArrowPath)
                ->requiresConfirmation()
                ->modalHeading('Đồng bộ từ webappbacninh?')
                ->modalDescription('Dự án và bài viết nổi bật sẽ được cập nhật theo webappbacninh, bản nào không còn nổi bật sẽ bị gỡ. Dịch vụ và gói giá chỉ nhập mục mới, không ghi đè phần anh đã chỉnh.')
                ->modalSubmitActionLabel('Đồng bộ')
                ->action(function (WebappbacninhSync $sync): void {
                    try {
                        $result = $sync->runLogged();
                    } catch (Throwable $exception) {
                        Notification::make()->danger()->title('Đồng bộ thất bại, dữ liệu được giữ nguyên')->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Đã đồng bộ')
                        ->body("{$result['projects']} dự án, {$result['posts']} bài viết, nhập mới {$result['services']} dịch vụ và {$result['plans']} gói giá.")
                        ->send();
                }),
        ];
    }
}
