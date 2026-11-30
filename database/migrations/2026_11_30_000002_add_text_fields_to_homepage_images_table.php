<?php

use App\Models\HomepageImage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('homepage_images', function (Blueprint $table) {
            $table->string('eyebrow', 120)->nullable()->after('alt_text');
            $table->string('title', 255)->nullable()->after('eyebrow');
            $table->text('subtitle')->nullable()->after('title');
            $table->string('primary_cta_label', 100)->nullable()->after('subtitle');
            $table->string('secondary_cta_label', 100)->nullable()->after('primary_cta_label');
        });

        foreach (HomepageImage::DEFAULT_SLOTS as $slot) {
            DB::table('homepage_images')
                ->where('key', $slot['key'])
                ->update([
                    'eyebrow' => $slot['eyebrow'],
                    'title' => $slot['title'],
                    'subtitle' => $slot['subtitle'],
                    'primary_cta_label' => $slot['primary_cta_label'],
                    'secondary_cta_label' => $slot['secondary_cta_label'],
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('homepage_images', function (Blueprint $table) {
            $table->dropColumn([
                'eyebrow',
                'title',
                'subtitle',
                'primary_cta_label',
                'secondary_cta_label',
            ]);
        });
    }
};

