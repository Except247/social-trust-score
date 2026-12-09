<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_posts', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('social_post_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('social_posts', fn (Blueprint $table) => $table->dropForeign(['current_version_id']));
    }
};
