<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('name')->nullable();
            $table->json('description')->nullable();
        });

        DB::table('products')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                DB::table('products')->where('id', $row->id)->update([
                    'name' => json_encode(['ar' => $row->name_ar, 'en' => $row->name_en]),
                    'description' => json_encode(['ar' => $row->description_ar, 'en' => $row->description_en]),
                ]);
            }
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['name_ar', 'name_en', 'description_ar', 'description_en']);
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->json('title')->nullable();
            $table->json('body')->nullable();
        });

        DB::table('announcements')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                DB::table('announcements')->where('id', $row->id)->update([
                    'title' => json_encode(['ar' => $row->title_ar, 'en' => $row->title_en]),
                    'body' => json_encode(['ar' => $row->body_ar, 'en' => $row->body_en]),
                ]);
            }
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn(['title_ar', 'title_en', 'body_ar', 'body_en']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('name_ar')->nullable();
            $table->string('name_en')->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
        });

        DB::table('products')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                $name = json_decode((string) $row->name, true) ?: [];
                $desc = json_decode((string) $row->description, true) ?: [];
                DB::table('products')->where('id', $row->id)->update([
                    'name_ar' => $name['ar'] ?? null,
                    'name_en' => $name['en'] ?? null,
                    'description_ar' => $desc['ar'] ?? null,
                    'description_en' => $desc['en'] ?? null,
                ]);
            }
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['name', 'description']);
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->string('title_ar')->nullable();
            $table->string('title_en')->nullable();
            $table->text('body_ar')->nullable();
            $table->text('body_en')->nullable();
        });

        DB::table('announcements')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                $title = json_decode((string) $row->title, true) ?: [];
                $body = json_decode((string) $row->body, true) ?: [];
                DB::table('announcements')->where('id', $row->id)->update([
                    'title_ar' => $title['ar'] ?? null,
                    'title_en' => $title['en'] ?? null,
                    'body_ar' => $body['ar'] ?? null,
                    'body_en' => $body['en'] ?? null,
                ]);
            }
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn(['title', 'body']);
        });
    }
};
