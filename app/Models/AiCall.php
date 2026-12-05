<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['project_id', 'purpose', 'model', 'status', 'http_status', 'duration_ms', 'input_tokens', 'output_tokens', 'error'])]
class AiCall extends Model
{
    //
}
