<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationTemplate extends Model
{
    protected $fillable = ['event', 'name', 'subject', 'body', 'mail_enabled', 'channels_enabled', 'active'];

    protected $casts = [
        'mail_enabled' => 'boolean',
        'channels_enabled' => 'boolean',
        'active' => 'boolean',
    ];

    /**
     * Render :placeholders in subject/body with context values.
     */
    public function render(?string $text, array $context): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }

        return (string) preg_replace_callback('/:([a-zA-Z_]+)/', function ($m) use ($context) {
            return array_key_exists($m[1], $context) ? (string) $context[$m[1]] : $m[0];
        }, $text);
    }
}
