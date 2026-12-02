<?php

use App\Models\HomepageVideo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_videos', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('label', 120);
            $table->string('title', 255);
            $table->text('description');
            $table->string('video_path', 255)->nullable();
            $table->string('thumbnail_path', 255)->nullable();
            $table->string('default_thumbnail_path', 255);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        $rows = array_map(fn (array $slot) => [
            ...$slot,
            'video_path' => null,
            'thumbnail_path' => $slot['default_thumbnail_path'],
            'created_at' => $now,
            'updated_at' => $now,
        ], HomepageVideo::DEFAULT_SLOTS);

        DB::table('homepage_videos')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_videos');
    }
};
