<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'operation', 'model', 'status', 'latency_ms', 'input_tokens', 'output_tokens'])]
class AiUsage extends Model {}
