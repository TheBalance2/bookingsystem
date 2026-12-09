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
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('legacy_doc_id', 100)->nullable()->unique();
            $table->string('reference_id', 60)->unique();
            $table->enum('user_type', ['Internal', 'External']);

            $table->foreignId('facility_id')->nullable()->constrained('facilities')->nullOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('assigned_driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('middle_initial', 20)->default('N/A');
            $table->string('name', 255)->nullable();
            $table->string('contact_person', 255)->nullable();

            $table->string('department', 200)->nullable();
            $table->string('parent_department', 150)->nullable();
            $table->string('college_school', 200)->nullable();
            $table->string('office_head', 200)->nullable();
            $table->string('position', 150)->nullable();
            $table->string('employee_id', 100)->nullable();

            $table->string('agency_type', 150)->nullable();
            $table->string('agency_name', 200)->nullable();
            $table->string('office_name', 200)->nullable();
            $table->string('organization', 255)->nullable();

            $table->string('contact_number', 30);
            $table->string('email', 191)->index();
            $table->text('address')->nullable();
            $table->string('short_address', 500)->nullable();
            $table->json('address_details')->nullable();

            $table->string('facility_name', 150)->nullable();
            $table->string('classroom_name', 150)->nullable();
            $table->text('destination')->nullable();
            $table->string('assigned_driver_name', 150)->nullable();
            $table->string('assigned_driver_phone', 30)->nullable();

            $table->date('start_date')->index();
            $table->date('end_date')->index();
            $table->string('start_time', 10);
            $table->string('end_time', 10);
            $table->unsignedInteger('num_persons')->default(1);
            $table->text('purpose');
            $table->text('other_equipment')->nullable();
            $table->text('considerations')->nullable();
            $table->string('date_submitted', 50)->nullable();

            $table->enum('status', [
                'Pending',
                'Pending Payment',
                'Payment Under Review',
                'Approved',
                'Rejected',
            ])->default('Pending')->index();
            $table->text('denial_reason')->nullable();
            $table->timestamp('denied_at')->nullable()->index();

            $table->boolean('archived')->default(false)->index();
            $table->timestamp('archived_at')->nullable();
            $table->string('archived_by', 200)->nullable();
            $table->unsignedSmallInteger('archive_year')->nullable();

            $table->boolean('has_letter_of_intent')->default(false);
            $table->string('letter_of_intent_file_name', 255)->nullable();
            $table->string('letter_of_intent_path', 500)->nullable();

            $table->boolean('has_receipt')->default(false);
            $table->string('receipt_path', 500)->nullable();
            $table->timestamp('receipt_uploaded_at')->nullable();

            $table->boolean('is_special_booking')->default(false);
            $table->string('created_by_admin', 200)->nullable();
            $table->longText('pdf_form_token')->nullable();

            $table->timestamps();

            $table->index(['reference_id', 'email']);
        });

        Schema::create('booking_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->string('vehicle_name', 150);
        });

        Schema::create('booking_equipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('equipment_id')->nullable()->constrained('equipments')->nullOnDelete();
            $table->string('item_name', 150);
            $table->unsignedInteger('quantity')->default(1);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('booking_equipments');
        Schema::dropIfExists('booking_vehicles');
        Schema::dropIfExists('bookings');
    }
};
