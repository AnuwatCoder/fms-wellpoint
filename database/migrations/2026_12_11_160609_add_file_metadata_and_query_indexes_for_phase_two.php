<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('step_evidences', function (Blueprint $table) {
            $table->string('original_name')->nullable()->after('file_path');
            $table->string('mime_type', 100)->nullable()->after('original_name');
            $table->unsignedBigInteger('file_size')->nullable()->after('mime_type');
            $table->unsignedInteger('image_width')->nullable()->after('file_size');
            $table->unsignedInteger('image_height')->nullable()->after('image_width');

            $table->index(['evidence_date', 'status'], 'step_evidences_date_status_index');
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('step_evidences', function (Blueprint $table) {
            $table->dropIndex('step_evidences_date_status_index');
            $table->dropColumn([
                'original_name',
                'mime_type',
                'file_size',
                'image_width',
                'image_height',
            ]);
        });
    }
};
