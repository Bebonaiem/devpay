<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;

class Testimonial extends Model
{
    protected $fillable = ['name', 'avatar', 'text', 'rating', 'active', 'sort'];

    protected $casts = [
        'text' => 'array',
        'active' => 'boolean',
    ];

    public function text(?string $locale = null): string
    {
        return (string) (Locales::pick($this->text, $locale) ?? '');
    }

    /**
     * Public avatar URL or null. Accepts absolute URLs and site-local
     * paths (e.g. /images/testimonials/men-32.jpg).
     */
    public function avatarUrl(): ?string
    {
        $avatar = trim((string) ($this->avatar ?? ''));

        if ($avatar === '') {
            return null;
        }

        if (
            str_starts_with($avatar, 'https://')
            || str_starts_with($avatar, 'http://')
            || str_starts_with($avatar, '//')
        ) {
            return $avatar;
        }

        return asset(ltrim($avatar, '/'));
    }
}
