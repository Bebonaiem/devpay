<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    protected $fillable = ['question', 'answer', 'active', 'sort'];

    protected $casts = [
        'question' => 'array',
        'answer' => 'array',
        'active' => 'boolean',
    ];

    public function question(?string $locale = null): string
    {
        return (string) (Locales::pick($this->question, $locale) ?? '');
    }

    public function answer(?string $locale = null): ?string
    {
        return Locales::pick($this->answer, $locale);
    }
}
