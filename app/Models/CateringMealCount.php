<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Servings of one meal on a catering report, per group fed. */
#[Fillable(['meal', 'paid_staff', 'unpaid_staff', 'other_participants'])]
class CateringMealCount extends Model {}
