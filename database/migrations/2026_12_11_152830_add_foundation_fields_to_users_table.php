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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('employee_no', 50)->nullable()->unique()->after('department_id');
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active')->after('password');
            $table->unsignedInteger('daily_step_goal')->default(7000)->after('status');
            $table->timestamp('joined_project_at')->nullable()->after('daily_step_goal');
            $table->timestamp('last_login_at')->nullable()->after('joined_project_at');

            $table->index(['department_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['department_id', 'status']);
            $table->dropConstrainedForeignId('department_id');
            $table->dropUnique(['employee_no']);
            $table->dropColumn([
                'employee_no',
                'status',
                'daily_step_goal',
                'joined_project_at',
                'last_login_at',
            ]);
        });
    }
};
