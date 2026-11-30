<?php

use App\Models\HomepageImage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_images', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('section', 32)->index();
            $table->string('label', 120);
            $table->string('description', 255)->nullable();
            $table->string('image_path', 255)->nullable();
            $table->string('default_image_path', 255);
            $table->string('alt_text', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        $rows = array_map(fn (array $slot) => [
            ...Arr::only($slot, [
                'key',
                'section',
                'label',
                'description',
                'default_image_path',
                'alt_text',
                'sort_order',
            ]),
            'image_path' => $slot['default_image_path'],
            'created_at' => $now,
            'updated_at' => $now,
        ], HomepageImage::DEFAULT_SLOTS);

        DB::table('homepage_images')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_images');
    }
};
