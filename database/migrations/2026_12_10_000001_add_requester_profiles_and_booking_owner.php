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
        Schema::create('requester_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->enum('requester_type', ['Internal', 'External'])->default('Internal');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();

            $table->string('department', 200)->nullable();
            $table->string('parent_department', 150)->nullable();
            $table->string('college_school', 200)->nullable();
            $table->string('office_head', 200)->nullable();
            $table->string('employee_id', 100)->nullable();

            $table->string('agency_type', 150)->nullable();
            $table->string('agency_name', 200)->nullable();
            $table->string('office_name', 200)->nullable();
            $table->string('organization', 255)->nullable();

            $table->text('address')->nullable();
            $table->string('short_address', 500)->nullable();
            $table->json('address_details')->nullable();

            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('requester_user_id')
                ->nullable()
                ->after('assigned_driver_id')
                ->index()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['requester_user_id']);
            $table->dropIndex(['requester_user_id']);
            $table->dropColumn('requester_user_id');
        });

        Schema::dropIfExists('requester_profiles');
    }
};
