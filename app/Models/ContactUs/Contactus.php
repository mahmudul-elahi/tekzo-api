<?php

declare(strict_types=1);

namespace App\Models\ContactUs;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('contact_us')]
#[Fillable([
    'name', 'phone', 'email', 'subject', 'message',
])]
class Contactus extends Model {}
