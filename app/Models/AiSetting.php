<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $model
 * @property string|null $api_key
 * @property bool $is_active
 * @property int $timeout_seconds
 * @property int $max_output_tokens
 * @property int $daily_limit
 * @property string|null $input_usd_per_million
 * @property string|null $output_usd_per_million
 */
#[Fillable(['id', 'model', 'api_key', 'is_active', 'timeout_seconds', 'max_output_tokens', 'daily_limit', 'input_usd_per_million', 'output_usd_per_million'])]
#[Hidden(['api_key'])]
class AiSetting extends Model
{
    protected $attributes = ['is_active' => false, 'timeout_seconds' => 20, 'max_output_tokens' => 2048, 'daily_limit' => 30];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'is_active' => 'boolean', 'input_usd_per_million' => 'decimal:6', 'output_usd_per_million' => 'decimal:6'];
    }
}
