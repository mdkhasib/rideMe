<?php

namespace App\Models;

use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ContactMessage extends BaseModel
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    public const TOPICS = ['general', 'passenger', 'driver', 'fleet', 'rental', 'partnership'];
}
