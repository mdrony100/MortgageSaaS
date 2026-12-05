<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FileAssistantMessage extends Model
{
    protected $table = 'file_assistant_messages';

    protected $guarded = [];

    protected $hidden = ['usage'];

    protected function casts(): array
    {
        return ['citations' => 'array', 'usage' => 'array', 'in_scope' => 'boolean'];
    }
}
