<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Một lần đồng bộ từ webappbacninh: kết quả, hoặc lý do thất bại. */
class SyncRun extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['succeeded' => 'boolean', 'summary' => 'array'];
    }
}
