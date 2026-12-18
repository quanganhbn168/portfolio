<x-filament-panels::page>
    <x-filament::section heading="Nguồn" description="Dự án và bài viết đánh dấu nổi bật ở webappbacninh sẽ hiện ở portfolio. Muốn xem nhiều hơn, khách được dẫn sang webappbacninh.">
        <p class="text-sm">
            {{ filled(config('services.webappbacninh.url')) ? config('services.webappbacninh.url') : 'Chưa cấu hình WEBAPPBACNINH_URL trong .env.' }}
        </p>
    </x-filament::section>

    <x-filament::section heading="Các lần đồng bộ gần đây">
        @forelse ($this->runs() as $run)
            <div class="flex flex-wrap items-baseline gap-x-3 py-2 text-sm" wire:key="run-{{ $run->id }}">
                <span class="font-medium {{ $run->succeeded ? 'text-success-600' : 'text-danger-600' }}">{{ $run->succeeded ? 'Thành công' : 'Thất bại' }}</span>
                <span class="text-gray-500">{{ $run->created_at->format('d/m/Y H:i') }}</span>
                @if ($run->succeeded && $run->summary)
                    <span>{{ $run->summary['projects'] }} dự án · {{ $run->summary['posts'] }} bài viết · mới {{ $run->summary['services'] }} dịch vụ, {{ $run->summary['plans'] }} gói giá · gỡ {{ $run->summary['removed'] }}</span>
                @else
                    <span class="text-gray-600">{{ $run->message }}</span>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">Chưa đồng bộ lần nào. Bấm "Đồng bộ ngay" ở góc trên.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
