<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['requested_host', 'requested_url', 'restriction_type', 'reason', 'user_id'])]
class RestrictionActivityLog extends Model {}
